<?php

namespace SureCart\Rest;

use SureCart\Controllers\Rest\PaymentIntentsController;
use SureCart\Models\PaymentIntent;
use SureCart\Models\User;
use SureCart\Rest\RestServiceInterface;

/**
 * Service provider for Price Rest Requests
 */
class PaymentIntentsRestServiceProvider extends RestServiceProvider implements RestServiceInterface {

	/**
	 * Endpoint.
	 *
	 * @var string
	 */
	protected $endpoint = 'payment_intents';

	/**
	 * Rest Controller
	 *
	 * @var string
	 */
	protected $controller = PaymentIntentsController::class;

	/**
	 * Methods allowed for the model.
	 *
	 * No `edit`: the platform has no update route, and its policy would accept `amount`.
	 *
	 * @var array
	 */
	protected $methods = [ 'create', 'find' ];

	/**
	 * Guests reach these routes, so the checkout's customer is only for its owner.
	 *
	 * @var boolean
	 */
	protected $withholds_customer = true;

	/**
	 * Register REST Routes
	 *
	 * @return void
	 */
	public function registerRoutes() {
		register_rest_route(
			"$this->name/v$this->version",
			$this->endpoint . '/(?P<id>[^/]+)/capture/',
			[
				[
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => $this->callback( $this->controller, 'capture' ),
					'permission_callback' => [ $this, 'capture_item_permissions_check' ],
				],
				// Register our schema callback.
				'schema' => [ $this, 'get_item_schema' ],
			]
		);
	}


	/**
	 * Get our sample schema for a post.
	 *
	 * @return array The sample schema for a post
	 */
	public function get_item_schema() {
		if ( $this->schema ) {
			// Since WordPress 5.3, the schema can be cached in the $schema property.
			return $this->schema;
		}

		$this->schema = [
			// This tells the spec of JSON Schema we are using which is draft 4.
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			// The title property marks the identity of the resource.
			'title'      => $this->endpoint,
			'type'       => 'object',
			// In JSON Schema you can specify object properties in the properties attribute.
			'properties' => [
				'id' => [
					'description' => esc_html__( 'Unique identifier for the object.', 'surecart' ),
					'type'        => 'string',
					'context'     => [ 'view', 'edit', 'embed' ],
					'readonly'    => true,
				],
			],
		];

		return $this->schema;
	}

	/**
	 * Read permissions: anyone who may read any customer, or the customer the intent belongs to.
	 *
	 * No storefront code reads an intent, so a guest never needs this.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return bool
	 */
	public function get_item_permissions_check( $request ) {
		if ( $this->canManageCustomers() ) {
			return true;
		}

		return $this->canAccessIntent( $request['id'] );
	}

	/**
	 * List permissions.
	 * Nobody can list these.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return true|\WP_Error True if the request has access to create items, WP_Error object otherwise.
	 */
	public function get_items_permissions_check( $request ) {
		return false;
	}

	/**
	 * Create permissions: staff, or a signed-in customer adding a payment method.
	 *
	 * The controller forces a customer's intent onto their own customer, with no amount.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return true|\WP_Error True if the request has access to create items, WP_Error object otherwise.
	 */
	public function create_item_permissions_check( $request ) {
		if ( $this->canActForAnyCustomer() ) {
			return true;
		}

		return is_user_logged_in() && User::current()->isCustomer();
	}

	/**
	 * Capture permissions: staff, the intent's customer, or the buyer completing its checkout.
	 *
	 * A guest PayPal buyer is not linked to the checkout's customer, so the checkout
	 * they are paying (`checkout_id`) must be the one the platform put the intent on.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return true|\WP_Error True if the request may capture, WP_Error object otherwise.
	 */
	public function capture_item_permissions_check( $request ) {
		if ( $this->canActForAnyCustomer() ) {
			return true;
		}

		$checkout_id = $request->get_param( 'checkout_id' );
		$checkout_id = is_string( $checkout_id ) && '' !== $checkout_id ? $checkout_id : null;

		$allowed = $this->canAccessIntent(
			$request['id'],
			null === $checkout_id ? null : function ( $intent ) use ( $checkout_id ) {
				return $checkout_id === $this->customerRelationId( $intent->checkout ?? null );
			}
		);

		if ( $allowed ) {
			return true;
		}

		// checkout pages cached with the previous script send no checkout_id, and show this message.
		return new \WP_Error(
			'payment_intent_capture_forbidden',
			esc_html__( 'We could not confirm your payment. Please refresh the page and try again.', 'surecart' ),
			[ 'status' => rest_authorization_required_code() ]
		);
	}

	/**
	 * Can the current user act on behalf of any customer?
	 *
	 * Matches CheckoutsController: edit_sc_customers may read any customer, but
	 * only edit_sc_checkouts may create or capture a payment for one.
	 *
	 * @return bool
	 */
	protected function canActForAnyCustomer(): bool {
		return current_user_can( 'edit_sc_checkouts' );
	}

	/**
	 * Can the current user act on this payment intent?
	 *
	 * Ownership is read from the platform's copy of the intent, never from the request.
	 * The controller then fetches it again: a permission callback has no way to hand it on.
	 *
	 * @param mixed         $id    Payment intent id from the route.
	 * @param callable|null $guest Extra check on the fetched intent for a caller who doesn't own it.
	 *
	 * @return bool
	 */
	protected function canAccessIntent( $id, $guest = null ) {
		// nothing could pass, so don't let anonymous callers make us fetch.
		if ( ! is_user_logged_in() && null === $guest ) {
			return false;
		}

		if ( ! is_string( $id ) || '' === $id ) {
			return false;
		}

		// a plain deny, so a missing intent looks the same as someone else's.
		$intent = PaymentIntent::find( $id );
		if ( is_wp_error( $intent ) ) {
			return false;
		}

		// the id is interpolated into the platform path, so make sure it fetched this intent.
		if ( 'payment_intent' !== ( $intent->object ?? null ) || $id !== ( $intent->id ?? null ) ) {
			return false;
		}

		if ( $this->ownsCustomer( $intent->customer ?? null ) ) {
			return true;
		}

		return null !== $guest && (bool) $guest( $intent );
	}
}
