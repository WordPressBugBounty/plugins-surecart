<?php

namespace SureCart\Controllers\Rest;

use SureCart\Models\PaymentIntent;
use SureCart\Models\User;

/**
 * Handle Price requests through the REST API
 */
class PaymentIntentsController extends RestController {
	/**
	 * Class to make the requests.
	 *
	 * @var string
	 */
	protected $class = PaymentIntent::class;

	/**
	 * Params a customer may send when adding a payment method.
	 *
	 * An allowlist, so `amount`, `customer` and anything the platform permits later stay out.
	 *
	 * @var string[]
	 */
	protected $customer_create_keys = [
		'processor_type',
		'reusable',
		'currency',
		'return_url',
		'payment_method_type',
		'refresh_status',
	];

	/**
	 * Create a payment intent.
	 *
	 * Staff may create any intent. Anyone else only adds a payment method to
	 * their own customer: an intent with an amount is chargeable, and the route
	 * sends it to the platform with the store's secret token.
	 *
	 * @param \WP_REST_Request $request Rest Request.
	 *
	 * @return \SureCart\Models\Model|\WP_Error
	 */
	public function create( \WP_REST_Request $request ) {
		// matches the provider's canActForAnyCustomer().
		if ( current_user_can( 'edit_sc_checkouts' ) ) {
			return parent::create( $request );
		}

		$params = (array) $request->get_json_params();

		// the platform treats a missing live_mode as live.
		$live_mode   = ! isset( $params['live_mode'] ) || rest_sanitize_boolean( $params['live_mode'] );
		$customer_id = User::current()->customerId( $live_mode ? 'live' : 'test' );

		if ( empty( $customer_id ) ) {
			return new \WP_Error( 'no_customer', esc_html__( 'You are not a customer of this store.', 'surecart' ), [ 'status' => 403 ] );
		}

		$model = $this->middleware( new $this->class(), $request );
		if ( is_wp_error( $model ) ) {
			return $model;
		}

		// no query is forwarded: the platform merges `payment_intent[...]` query params over the body.
		return $model->create(
			array_merge(
				array_intersect_key( $params, array_flip( $this->customer_create_keys ) ),
				[
					'customer_id' => $customer_id,
					'live_mode'   => $live_mode,
				]
			)
		);
	}

	/**
	 * Capture a payment intent the permission check has cleared.
	 *
	 * @param \WP_REST_Request $request Rest Request.
	 *
	 * @return \WP_REST_Response
	 */
	public function capture( \WP_REST_Request $request ) {
		$intent = new $this->class( [ 'id' => $request['id'] ] );

		// only the expand, already cut to what the caller may see: capture takes no other params.
		return $intent->where( array_intersect_key( $this->forwardableQueryParams( $request ), [ 'expand' => true ] ) )
			->capture();
	}
}
