<?php

namespace SureCart\Abilities\Abilities;

use SureCart\Models\Subscription;

/**
 * Cancel a subscription.
 */
class CancelSubscription extends AbstractAbility {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/cancel-subscription';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Cancel Subscription', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Cancel an active SureCart subscription by its ID. Supports immediate cancellation or pending cancellation at the end of the current billing period. This stops recurring billing and may revoke access to associated products.', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_annotations(): array {
		return array(
			'readonly'    => false,
			'destructive' => true,
			'idempotent'  => false,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_instructions(): string {
		return 'Always confirm with the user before canceling. Ask whether they want immediate cancellation or at end of billing period; cancel_behavior is required, and confirm must be true. Immediate cancellation stops access right away; pending lets the customer use their remaining paid time. A past-due subscription always ends immediately, and a paused or ended one cannot be canceled here.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function check_permission(): bool {
		return current_user_can( 'edit_sc_subscriptions' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_input_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'id'              => array(
					'type'        => 'string',
					'description' => __( 'The subscription ID to cancel.', 'surecart' ),
				),
				'cancel_behavior' => array(
					'type'        => 'string',
					'description' => __( 'When to cancel: "immediate" cancels now, "pending" cancels at end of the current billing period.', 'surecart' ),
					'enum'        => array( 'immediate', 'pending' ),
				),
				'confirm'         => array(
					'type'        => 'boolean',
					'description' => __( 'Must be true. Set it only after the merchant has confirmed this subscription and the cancel_behavior.', 'surecart' ),
				),
			),
			'required'   => array( 'id', 'cancel_behavior', 'confirm' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_output_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'success'      => array( 'type' => 'boolean' ),
				'subscription' => array( 'type' => 'object' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The input data.
	 */
	public function execute( array $input ) {
		$id = sanitize_text_field( $input['id'] ?? '' );
		if ( empty( $id ) ) {
			return $this->error( 'missing_id', __( 'A subscription ID is required.', 'surecart' ) );
		}

		if ( empty( $input['confirm'] ) ) {
			return $this->error( 'confirmation_required', __( 'Canceling stops the customer\'s billing and may end their access. Confirm with the merchant, then set confirm to true.', 'surecart' ) );
		}

		if ( empty( $input['cancel_behavior'] ) ) {
			return $this->error( 'missing_cancel_behavior', __( 'cancel_behavior is required: immediate ends the subscription now, pending at the end of the paid period. Ask the merchant which.', 'surecart' ) );
		}

		$allowed  = array( 'immediate', 'pending' );
		$behavior = sanitize_text_field( $input['cancel_behavior'] );
		if ( ! in_array( $behavior, $allowed, true ) ) {
			return $this->error(
				'invalid_cancel_behavior',
				/* translators: %s: comma-separated list of valid cancel_behavior values */
				sprintf( __( 'Invalid cancel_behavior. Allowed values: %s', 'surecart' ), implode( ', ', $allowed ) )
			);
		}

		// The platform reads cancel_behavior from the query; in the body it is dropped for the account default.
		$subscription = Subscription::where( array( 'cancel_behavior' => $behavior ) )->cancel( $id );
		if ( is_wp_error( $subscription ) ) {
			return $subscription;
		}

		return $this->success(
			array(
				'subscription' => $this->model_to_array( $subscription ),
			)
		);
	}
}
