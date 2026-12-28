<?php

namespace SureCart\Controllers\Rest;

use SureCart\Concerns\WithholdsCustomer;
use SureCart\Models\Checkout;
use SureCart\Models\Form;
use SureCart\Models\PaymentMethod;
use SureCart\Models\User;
use SureCart\Support\GuestCheckout;
use SureCart\WordPress\Users\CheckoutBuyerCookie;
use SureCart\WordPress\Users\CustomerLinkService;
use SureCart\WordPress\RecaptchaValidationService;

/**
 * Handle price requests through the REST API
 */
class CheckoutsController extends RestController {
	use WithholdsCustomer;

	/**
	 * Class to make the requests.
	 *
	 * @var string
	 */
	protected $class = Checkout::class;

	/**
	 * How long confirm remembers that it already ran for a checkout.
	 *
	 * @var int
	 */
	const CONFIRMED_TTL = MONTH_IN_SECONDS;

	/**
	 * Middleware before we make the request.
	 *
	 * @param \SureCart\Models\Model $class Model class instance.
	 * @param \WP_REST_Request       $request Request object.
	 *
	 * @return \SureCart\Models\Model|\WP_Error
	 */
	protected function middleware( $class, \WP_REST_Request $request ) {
		$invalid = $this->rejectInvalidId( $request );
		if ( is_wp_error( $invalid ) ) {
			return $invalid;
		}

		// Set the return url.
		$request->set_param( 'external_url', esc_url_raw( get_home_url( null, 'surecart/redirect' ) ) );

		// guest-writable and followed after payment, so never allow an off-site redirect.
		// runs before the open_invoice return below since `type` is request-controlled too.
		$metadata = $request->get_param( 'metadata' );
		if ( isset( $metadata['success_url'] ) ) {
			$metadata['success_url'] = is_string( $metadata['success_url'] ) ? wp_validate_redirect( $metadata['success_url'], '' ) : '';
			$request->set_param( 'metadata', $metadata );
		}

		// like success_url, must run before the open_invoice return since `type` is request-controlled.
		$this->stripCustomer( $request );
		$this->stripUnownedPaymentMethod( $request );
		$this->stripAdminMarker( $request );

		// if this is an open invoice, we don't set the user.
		if ( 'open_invoice' === $request->get_param( 'type' ) ) {
			return apply_filters( 'surecart/request/model', $class, $request );
		}

		$request->set_param(
			'metadata',
			array_merge(
				$request->get_param( 'metadata' ) ?? [],
				[
					// this must always be set to ensure the user cannot override the user role.
					'wp_user_role' => is_user_logged_in() ? wp_get_current_user()->roles : null,
				]
			)
		);

		// set the user.
		$class = $this->maybeSetUser( $class, $request );

		// return the class.
		return apply_filters( 'surecart/request/model', $class, $request );
	}

	/**
	 * Refuse a route ID that could address another platform path, before any lookup.
	 *
	 * @param \WP_REST_Request $request Request object.
	 *
	 * @return true|\WP_Error
	 */
	private function rejectInvalidId( \WP_REST_Request $request ) {
		if ( ! isset( $request['id'] ) || ( new CheckoutBuyerCookie() )->isValidId( $request['id'] ) ) {
			return true;
		}

		return new \WP_Error( 'invalid_checkout_id', esc_html__( 'Invalid checkout.', 'surecart' ), [ 'status' => 400 ] );
	}

	/**
	 * Create a checkout, and give a guest's browser the proof that it is the buyer's.
	 *
	 * @param \WP_REST_Request $request Rest Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create( \WP_REST_Request $request ) {
		$created = parent::create( $request );

		// confirm signs in the new account, with its chosen password, only for the browser holding this; a signed-in buyer already has one.
		if ( ! is_wp_error( $created ) && ! is_user_logged_in() && ! empty( $created->id ) ) {
			( new CheckoutBuyerCookie() )->issue( $created->id );
		}

		return $created;
	}

	/**
	 * Can the current user act on behalf of any customer?
	 *
	 * Stricter than WithholdsCustomer::canManageCustomers(): edit_sc_customers may
	 * read any customer, but only edit_sc_checkouts may attach one or use their saved method.
	 *
	 * @return bool
	 */
	private function canActForAnyCustomer(): bool {
		return current_user_can( 'edit_sc_checkouts' );
	}

	/**
	 * Stop callers who cannot edit checkouts from attaching another customer.
	 *
	 * @param \WP_REST_Request $request Request object.
	 *
	 * @return void
	 */
	private function stripCustomer( \WP_REST_Request $request ): void {
		if ( $this->canActForAnyCustomer() ) {
			return;
		}

		$this->stripParams( $request, [ 'customer', 'customer_id' ], '__return_false' );
	}

	/**
	 * Stop a saved payment method from being charged by anyone but its customer.
	 *
	 * Card entry is unaffected: the processor creates a fresh method and no id is sent.
	 * Ownership comes from the payment method itself, so it holds even if an id leaks.
	 *
	 * @param \WP_REST_Request $request Request object.
	 *
	 * @return void
	 */
	private function stripUnownedPaymentMethod( \WP_REST_Request $request ): void {
		if ( $this->canActForAnyCustomer() ) {
			return;
		}

		$this->stripParams(
			$request,
			[ 'payment_method', 'payment_method_id' ],
			function ( $id ) {
				return $this->ownsPaymentMethod( $id );
			}
		);
	}

	/**
	 * Stop anyone on this route from claiming the merchant placed the order.
	 *
	 * Only DraftCheckoutsController::finalize() sends `via_admin`; with it the platform
	 * lets an order go unpaid. Unconditional: the merchant's admin never uses this route.
	 *
	 * @param \WP_REST_Request $request Request object.
	 *
	 * @return void
	 */
	private function stripAdminMarker( \WP_REST_Request $request ): void {
		$this->stripParams( $request, [ 'via_admin' ], '__return_false' );
	}

	/**
	 * Refuse a manual payment that names no manual payment method.
	 *
	 * Without one the platform places an unpaid order, which only the merchant may do.
	 * The route's args have already made `manual_payment` a real boolean and refused any
	 * method id that is not a uuid, so this forwards exactly what it checks. Only the query
	 * counts: the body is wrapped under `checkout`, and the platform's finalize reads these
	 * from the top level alone.
	 *
	 * @param \WP_REST_Request $request Request object.
	 *
	 * @return true|\WP_Error
	 */
	private function requireManualPaymentMethod( \WP_REST_Request $request ) {
		$query = $request->get_query_params();

		if ( empty( $query['manual_payment'] ) ) {
			return true;
		}

		// the platform maps `manual_payment_method` to the id too.
		if ( ! empty( $query['manual_payment_method_id'] ) || ! empty( $query['manual_payment_method'] ) ) {
			return true;
		}

		return new \WP_Error(
			'manual_payment_method_required',
			__( 'Please choose a payment method.', 'surecart' ),
			[ 'status' => 400 ]
		);
	}

	/**
	 * Drop params the caller may not send, silently, wherever they were sent.
	 *
	 * Only the query needs the nested `checkout[...]` form stripped: the platform merges
	 * query params over the body, and request bodies are always wrapped under the model's
	 * object name, so a nested value in the body never reaches the platform.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @param string[]         $keys    Param names.
	 * @param callable         $allowed Whether a sent value may be kept.
	 *
	 * @return void
	 */
	private function stripParams( \WP_REST_Request $request, array $keys, callable $allowed ): void {
		$sources = [ $request->get_query_params(), $request->get_body_params(), (array) $request->get_json_params() ];

		foreach ( $keys as $key ) {
			$values = array_column( $sources, $key );

			// the query and the body are both forwarded, so one bad copy drops them all.
			if ( count( $values ) !== count( array_filter( $values, $allowed ) ) ) {
				// clears every param group, including JSON.
				unset( $request[ $key ] );
			}
		}

		// read again: the unset above changed the query.
		$query = $request->get_query_params();
		if ( ! isset( $query['checkout'] ) ) {
			return;
		}

		if ( ! is_array( $query['checkout'] ) ) {
			return;
		}

		foreach ( $keys as $key ) {
			if ( ! array_key_exists( $key, $query['checkout'] ) ) {
				continue;
			}

			if ( ! $allowed( $query['checkout'][ $key ] ) ) {
				unset( $query['checkout'][ $key ] );
			}
		}

		$request->set_query_params( $query );
	}

	/**
	 * Does this payment method belong to the current user's customer?
	 *
	 * @param mixed $id Payment method id.
	 *
	 * @return bool
	 */
	private function ownsPaymentMethod( $id ): bool {
		// a guest owns no customer, so there is nothing to look up.
		if ( ! is_user_logged_in() ) {
			return false;
		}

		if ( ! is_string( $id ) ) {
			return false;
		}

		if ( '' === $id ) {
			return false;
		}

		$payment_method = PaymentMethod::find( $id );

		// fail closed: an API error must not read as ownership.
		if ( ! $payment_method instanceof PaymentMethod ) {
			return false;
		}

		return $this->ownsCustomer( $payment_method->customer_id );
	}

	/**
	 * Edit model.
	 *
	 * @param \WP_REST_Request $request Rest Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function edit( \WP_REST_Request $request ) {
		$refused = $this->refuseFinishedCheckoutEdit( $request );
		if ( is_wp_error( $refused ) ) {
			return $refused;
		}

		// if we have a password, hash it and set it in a transient.
		// we need to do this because some processors will redirect and we will lose this form data.
		// only the buyer's browser may choose it, or anyone with the ID could set the new account's password.
		if ( ! empty( $request->get_param( 'password' ) ) && ( new CheckoutBuyerCookie() )->isPresent( $request['id'] ) ) {
			set_transient( 'sc_checkout_password_hash_' . $request['id'], wp_hash_password( $request->get_param( 'password' ) ), DAY_IN_SECONDS );
		}

		// edit the checkout.
		$response = parent::edit( $request );

		// check if the email exists and set on record.
		if ( apply_filters( 'surecart/checkout/finduser', true ) ) {
			if ( ! empty( $response->email ) ) {
				$response->email_exists = (bool) email_exists( $response->email );
			}
		}

		return $response;
	}

	/**
	 * Refuse an edit to a finished checkout from anyone but the merchant or the buyer's browser.
	 *
	 * The checkout ID is the only credential on this route. With it alone, anyone could change
	 * the name and email on a paid order, or send a canceled checkout back to a draft, which a
	 * guest reads in full. The buyer's browser skips the lookup, so the form costs no extra request.
	 *
	 * @param \WP_REST_Request $request Request object.
	 *
	 * @return true|\WP_Error
	 */
	private function refuseFinishedCheckoutEdit( \WP_REST_Request $request ) {
		if ( $this->canActForAnyCustomer() ) {
			return true;
		}

		// before the lookup, which puts the ID in a platform path.
		$invalid = $this->rejectInvalidId( $request );
		if ( is_wp_error( $invalid ) ) {
			return $invalid;
		}

		if ( ( new CheckoutBuyerCookie() )->isPresent( $request['id'] ) ) {
			return true;
		}

		// a failed checkout only counts as finished once it has an order.
		$checkout = Checkout::with( [ 'order' ] )->find( $request['id'] );
		if ( is_wp_error( $checkout ) ) {
			return $checkout;
		}

		if ( ! GuestCheckout::isFinished( $checkout ) ) {
			return true;
		}

		return new \WP_Error( 'checkout_finished', esc_html__( 'This checkout can no longer be changed.', 'surecart' ), [ 'status' => 403 ] );
	}

	/**
	 * Let's set the customer's email and name if they are already logged in.
	 *
	 * @param \SureCart\Models\Model $class Model class instance.
	 * @param \WP_REST_Request       $request Request object.
	 *
	 * @return \SureCart\Models\Model|\WP_Error
	 */
	protected function maybeSetUser( \SureCart\Models\Model $class, \WP_REST_Request $request ) {
		// get current user.
		$user = User::current();

		// must be logged in.
		if ( ! $user ) {
			return $class;
		}

		// set the email.
		$class['email'] = $user->user_email;

		// force the customer id, if it exists.
		$customer_id = $user->customerId( ! empty( $request['live_mode'] ) ? 'live' : 'test' );
		if ( ! empty( $customer_id ) ) {
			$class['customer'] = $customer_id;
		}

		// if this is a new session, populate the name and phone from the user data.
		if ( $request->get_method() === 'POST' ) {
			$class['name']       = $user->display_name;
			$class['first_name'] = $user->first_name;
			$class['last_name']  = $user->last_name;
			$class['phone']      = $user->phone;
		}

		return $class;
	}

	/**
	 * Get the form mode
	 *
	 * @param integer $id ID of the form.
	 * @return string Mode of the form.
	 */
	protected function getFormMode( $id ) {
		return Form::getMode( (int) $id );
	}

	/**
	 * Manually pay an order.
	 *
	 * @param \WP_REST_Request $request Rest Request.
	 *
	 * @return \SureCart\Models\Checkout|\WP_Error
	 */
	public function manuallyPay( \WP_REST_Request $request ) {
		$checkout = $this->middleware( new $this->class( $request['id'] ), $request );
		if ( is_wp_error( $checkout ) ) {
			return $checkout;
		}

		if ( ! empty( $this->with ) ) {
			$checkout = $checkout->with( $this->with );
		}

		$paid = $checkout->where( $request->get_query_params() )->with(
			[
				'purchases', // Important: we need to make sure we expand the purchase to provide access.
			]
		)->manuallyPay();

		// purchase created.
		if ( ! empty( $paid->purchases->data ) ) {
			foreach ( $paid->purchases->data as $purchase ) {
				if ( empty( $purchase->revoked ) ) {
					// broadcast the webhook.
					do_action( 'surecart/purchase_created', $purchase );
				}
			}
		}
		return $paid;
	}

	/**
	 * Finalize an order.
	 *
	 * @param \WP_REST_Request $request Rest Request.
	 *
	 * @return \SureCart\Models\Checkout|\WP_Error
	 */
	public function finalize( \WP_REST_Request $request ) {
		// finalize skips middleware but still forwards query params.
		$invalid = $this->rejectInvalidId( $request );
		if ( is_wp_error( $invalid ) ) {
			return $invalid;
		}
		$this->stripCustomer( $request );
		$this->stripUnownedPaymentMethod( $request );
		$this->stripAdminMarker( $request );

		$named = $this->requireManualPaymentMethod( $request );
		if ( is_wp_error( $named ) ) {
			return $named;
		}

		$args = $request->get_params();

		// validate form fields and password input.
		$errors = $this->validate( $args, $request );

		// return early if errors.
		if ( $errors->has_errors() ) {
			return $errors;
		}

		// finalize the order.
		$checkout  = new $this->class( [ 'id' => $request['id'] ] );
		$finalized = $checkout->where( $request->get_query_params() )
		->finalize( $request->get_body_params() );

		// bail if error.
		if ( is_wp_error( $finalized ) ) {
			return $finalized;
		}

		// renew the buyer's proof so it outlasts an off-site payment; only the browser that created the checkout has one.
		$cookie = new CheckoutBuyerCookie();
		if ( $cookie->isPresent( $request['id'] ) ) {
			$cookie->issue( $request['id'] );
		} else {
			// someone else is paying for it: the creator's proof and chosen password must not reach the payer's account.
			$cookie->void( $request['id'] );
			delete_transient( 'sc_checkout_password_hash_' . $request['id'] );
		}

		// return the order.
		return $finalized;
	}

	/**
	 * Confirm an order.
	 *
	 * This force-fetches the order from the API, runs any automations
	 * and creates the user account tied to the customer.
	 *
	 * @param \WP_REST_Request $request  Rest Request.
	 *
	 * @return \SureCart\Models\Checkout|\WP_Error
	 */
	public function confirm( \WP_REST_Request $request ) {
		$checkout = $this->middleware( new $this->class(), $request );
		if ( is_wp_error( $checkout ) ) {
			return $checkout;
		}

		$checkout = $checkout->where(
			array_merge(
				$request->get_query_params(),
				[ 'refresh_status' => true ] // Important: Do not remove. This will force syncing with the processor.
			)
		)->with(
			[
				'purchases', // Important: we need to make sure we expand the purchase to provide access.
				'customer', // Important: we need to use this to create the WP User with the same info.
				'manual_payment_method', // Important: we need to use this to display manual payment instructions.
			]
		)->find( $request['id'] );

		// bail if error.
		if ( is_wp_error( $checkout ) ) {
			return $checkout;
		}

		// no side effects, but no error either: the legacy form's confirming state only accepts
		// CONFIRMED, so it moves on to the thank-you page. The response is already reduced.
		if ( $this->isLateGuestReconfirm( $checkout ) ) {
			return $checkout;
		}

		// Create a user account for the customer.
		$linked = $this->linkCustomerId( $checkout );
		if ( is_wp_error( $linked ) ) {
			return $linked;
		}

		// purchase created.
		$broadcast = false;
		if ( ! empty( $checkout->purchases->data ) ) {
			foreach ( $checkout->purchases->data as $purchase ) {
				if ( empty( $purchase->revoked ) ) {
					// broadcast the webhook.
					do_action( 'surecart/purchase_created', $purchase );
					$broadcast = true;
				}
			}
		}

		// the order is confirmed.
		do_action( 'surecart/checkout_confirmed', $checkout, $request );

		// not while still settling with nothing granted: the confirm after it settles must run.
		if ( $broadcast ) {
			set_transient( 'sc_checkout_confirmed_' . $checkout->id, 1, self::CONFIRMED_TTL );
		}

		// return the order.
		return $checkout;
	}

	/**
	 * Is a guest confirming again, after the window, a checkout that was already confirmed?
	 *
	 * Confirm fires `surecart/purchase_created`, and with only the ID anyone could repeat it.
	 * Confirm leaves a marker; an order older than the marker lives falls back to the customer's
	 * WordPress user, which a confirmed order's customer normally has.
	 *
	 * @param \SureCart\Models\Checkout $checkout Checkout, with `order` and `customer` expanded.
	 *
	 * @return bool
	 */
	protected function isLateGuestReconfirm( $checkout ): bool {
		$customer_id = $this->customerRelationId( $checkout->customer ?? $checkout->customer_id ?? null );

		if ( $this->canManageCustomers() || $this->ownsCustomer( $customer_id ) ) {
			return false;
		}

		// only on a date that proves the window has passed: a wrong refusal here loses the buyer's purchases.
		$start = GuestCheckout::windowStart( $checkout );
		if ( ! GuestCheckout::isFinished( $checkout ) || empty( $start ) || time() <= $start + GuestCheckout::WINDOW ) {
			return false;
		}

		if ( get_transient( 'sc_checkout_confirmed_' . $checkout->id ) ) {
			return true;
		}

		// young enough that the marker would still be here: this is its first confirm.
		if ( time() <= $start + self::CONFIRMED_TTL ) {
			return false;
		}

		return ! empty( $customer_id ) && (bool) User::findByCustomerId( $customer_id );
	}

	/**
	 * Link the customer id to the order.
	 *
	 * @param \SureCart\Models\Checkout $checkout Checkout model.
	 * @return \WP_User|\WP_Error
	 */
	public function linkCustomerId( $checkout ) {
		$cookie = new CheckoutBuyerCookie();

		// anyone with the ID can call confirm; only the browser that created the checkout is signed in or sets the password.
		if ( ! $cookie->isPresent( $checkout->id ) ) {
			return ( new CustomerLinkService( $checkout ) )->link();
		}

		$password_hash = get_transient( 'sc_checkout_password_hash_' . $checkout->id );
		$service       = new CustomerLinkService( $checkout, $password_hash, true );
		$linked        = $service->link();

		// kept when nothing was linked, so confirm can retry while the order is still settling.
		if ( $linked && ! is_wp_error( $linked ) ) {
			delete_transient( 'sc_checkout_password_hash_' . $checkout->id );
			$cookie->clear( $checkout->id );
		}

		return $linked;
	}

	/**
	 * Validate the form.
	 *
	 * @param array  $args Arguments.
	 * @param object $request Request.
	 * @return \WP_Error Errors.
	 */
	public function validate( $args, $request ) {
		$errors = new \WP_Error();

		// Check if honeypot checkbox checked or not.
		$metadata = $request->get_param( 'metadata' );
		if ( $metadata && ! empty( $metadata['get_feedback'] ) ) {
			$errors->add( 'invalid', __( 'Spam check failed. Please try again.', 'surecart' ) );
		}

		// check recaptcha.
		$service = new RecaptchaValidationService();
		if ( $service->isEnabled() ) {
			$recaptcha = $service->validate( $request->get_param( 'grecaptcha' ) );
			if ( is_wp_error( $recaptcha ) ) {
				$errors->add( $recaptcha->get_error_code(), $recaptcha->get_error_message() );
			}
		}

		return apply_filters( 'surecart/checkout/validate', $errors, $args, $request );
	}

	/**
	 * Cancel an checkout
	 *
	 * @param \WP_REST_Request $request Rest Request.
	 *
	 * @return \SureCart\Models\Checkout|\WP_Error
	 */
	public function cancel( \WP_REST_Request $request ) {
		$order = $this->middleware( new $this->class( $request['id'] ), $request );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		return $order->where( $request->get_query_params() )->cancel();
	}

	/**
	 * Offer the bump (used for analytics).
	 *
	 * @param \WP_REST_Request $request Rest Request.
	 *
	 * @return \SureCart\Models\Checkout|\WP_Error
	 */
	public function offerBump( \WP_REST_Request $request ) {
		$order = $this->middleware( new $this->class( $request['id'] ), $request );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		return $order->where( $request->get_query_params() )->offerBump( $request['bump_id'] );
	}

	/**
	 * Offer the bump (used for analytics).
	 *
	 * @param \WP_REST_Request $request Rest Request.
	 *
	 * @return \SureCart\Models\Checkout|\WP_Error
	 */
	public function offerUpsell( \WP_REST_Request $request ) {
		$order = $this->middleware( new $this->class( $request['id'] ), $request );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		return $order->where( $request->get_query_params() )->offerUpsell( $request['upsell_id'] );
	}

	/**
	 * Offer the bump (used for analytics).
	 *
	 * @param \WP_REST_Request $request Rest Request.
	 *
	 * @return \SureCart\Models\Checkout|\WP_Error
	 */
	public function declineUpsell( \WP_REST_Request $request ) {
		$order = $this->middleware( new $this->class( $request['id'] ), $request );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		return $order->where( $request->get_query_params() )->declineUpsell( $request['upsell_id'] );
	}

	/**
	 * Check if the user is trying to sign in.
	 * If so, validate credentials before finalizing.
	 *
	 * @param string $email Email.
	 * @param string $password Password.
	 *
	 * @return true|\WP_Error
	 */
	public function maybeValidateLoginCreds( $email = '', $password = '' ) {
		// check if the person is signing in using a password and sign them in.
		if ( $password && $email ) {
			// user exists, try signing in with password.
			$user = get_user_by( 'email', $email );
			// if there's a user, check the username and password before we submit the order.
			if ( false !== $user ) {
				return wp_authenticate_username_password( null, $user->user_login, $password );
			}
		}
		return true;
	}

	/**
	 * Create or login the user.
	 *
	 * @param string $user_email Username.
	 * @param string $password User password.
	 * @return \WP_Error|true
	 */
	protected function maybeLoginUser( $user_email, $password = '' ) {
		if ( empty( $password ) ) {
			return;
		}
		return wp_signon(
			[
				'user_login'    => $user_email,
				'user_password' => $password,
			]
		);
	}
}
