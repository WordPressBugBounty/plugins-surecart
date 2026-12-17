<?php

namespace SureCart\Abilities\Abilities;

use SureCart\Abilities\Concerns\DescribesBumps;
use SureCart\Models\Bump;

/**
 * Create an order bump.
 */
class CreateBump extends AbstractAbility {
	use DescribesBumps;

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/create-bump';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Create Order Bump', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Create a SureCart order bump: a one-click add-on offer, optionally discounted, shown on the checkouts its conditions match.', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_annotations(): array {
		return array(
			'readonly'    => false,
			'destructive' => false,
			'idempotent'  => false,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_instructions(): string {
		return 'Each call creates a new bump, so check list-bumps first. `price` is the add-on being offered, not the product being bought: get its id from list-prices. The filters decide where it shows — to offer it on Product A\'s checkout, set filter_product_ids to Product A\'s id with filter_match_type "any"; with no filters it shows on every checkout. A bump appears wherever the checkout has an order bumps block (sc-checkout-order-bumps in an AI Content Builder instant checkout, or the default checkout layout), and the block hides itself while no bump matches.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function check_permission(): bool {
		return current_user_can( 'publish_sc_prices' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_input_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => $this->bump_properties(),
			'required'   => array( 'price' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_output_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'success' => array( 'type' => 'boolean' ),
				'bump'    => array( 'type' => 'object' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function execute( array $input ) {
		if ( empty( $input['price'] ) ) {
			return $this->error( 'missing_price', __( 'price is required: the id of the price being offered. list-prices returns it.', 'surecart' ) );
		}

		$data = $this->bump_payload( $input );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		// Filters with no match type are ignored by the platform, so the bump would show everywhere.
		$filtered = ! empty( $data['filter_product_ids'] ) || ! empty( $data['filter_price_ids'] );

		if ( $filtered && empty( $data['filter_match_type'] ) ) {
			$data['filter_match_type'] = 'any';
		}

		// Expanded so the result shows the offer's real price, not a $0 total.
		$bump = Bump::with( array( 'price' ) )->create( $data );

		if ( is_wp_error( $bump ) ) {
			return $bump;
		}

		return $this->success( array( 'bump' => $this->model_to_array( $bump ) ) );
	}
}
