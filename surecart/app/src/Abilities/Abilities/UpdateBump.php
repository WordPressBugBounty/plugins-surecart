<?php

namespace SureCart\Abilities\Abilities;

use SureCart\Abilities\Concerns\DescribesBumps;
use SureCart\Models\Bump;

/**
 * Update or archive an order bump.
 */
class UpdateBump extends AbstractAbility {
	use DescribesBumps;

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/update-bump';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Update Order Bump', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Update a SureCart order bump\'s offer, discount, display conditions or wording, or archive it to stop showing it.', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_annotations(): array {
		return array(
			'readonly'    => false,
			'destructive' => false,
			'idempotent'  => true,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_instructions(): string {
		return 'Only include the fields you want to change; the rest are kept. Setting percent_off clears amount_off and the other way round. Send filter_product_ids and filter_price_ids both as [] to show the bump on every checkout. To take a bump off every checkout, set archived to true — it can be restored with archived false, so there is no delete.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function check_permission(): bool {
		return current_user_can( 'edit_sc_prices' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_input_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array_merge(
				array(
					'id' => array(
						'type'        => 'string',
						'description' => __( 'The bump ID to update.', 'surecart' ),
					),
				),
				$this->bump_properties(),
				array(
					'archived' => array(
						'type'        => 'boolean',
						'description' => __( 'true stops showing the bump; false restores it.', 'surecart' ),
					),
				)
			),
			'required'   => array( 'id' ),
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
		$id = sanitize_text_field( $input['id'] ?? '' );

		if ( empty( $id ) ) {
			return $this->error( 'missing_id', __( 'A bump ID is required.', 'surecart' ) );
		}

		$data = $this->bump_payload( $input );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( isset( $input['archived'] ) ) {
			$data['archived'] = (bool) $input['archived'];
		}

		$bump = Bump::with( array( 'price' ) )->update( array_merge( array( 'id' => $id ), $data ) );

		if ( is_wp_error( $bump ) ) {
			return $bump;
		}

		return $this->success( array( 'bump' => $this->model_to_array( $bump ) ) );
	}
}
