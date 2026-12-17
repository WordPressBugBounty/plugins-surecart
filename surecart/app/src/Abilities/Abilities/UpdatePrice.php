<?php

namespace SureCart\Abilities\Abilities;

use SureCart\Models\Price;

/**
 * Update an existing price.
 */
class UpdatePrice extends AbstractAbility {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/update-price';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Update Price', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Update an existing SureCart price by its ID. You can change the amount (in the smallest currency unit for that price), display name, and archive status. Currency is fixed when the price is created; create a new price to charge in a different currency.', 'surecart' );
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
		return 'Requires a valid price ID. You can update amount, scratch_amount, name, and archived. Currency cannot be changed after creation — create a new price for a different currency. Amounts use the smallest unit of the price\'s existing currency. Set archived=true to soft-delete a price.

To put something on sale, send scratch_amount as the higher "was" figure and leave amount as what you are charging; send scratch_amount: 0 to take it off sale. Do not raise amount and set scratch to the old price — that charges more, which is the opposite of a sale.

This deliberately does not change a price\'s recurring interval or ad-hoc settings, even though create-price accepts them. Those are the terms existing subscribers are billed on, and prices are versioned (`current_version` on the price object) precisely so the economics of a live price stay fixed. To change them, create a new price and move the product to it.';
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
			'properties' => array(
				'id'       => array(
					'type'        => 'string',
					'description' => __( 'The price ID to update.', 'surecart' ),
				),
				'amount'   => array(
					'type'        => 'integer',
					'description' => __( 'New price amount in the smallest currency unit (e.g., cents for USD). Must be greater than 0, except on an ad-hoc price, where 0 means no suggested amount. Currency cannot be changed; it stays the one set when the price was created.', 'surecart' ),
				),
				'scratch_amount' => array(
					'type'        => 'integer',
					'description' => __( 'The compare-at price in cents — the crossed-out "was" figure. Must be greater than the price\'s amount; 0 clears it and takes the product off sale.', 'surecart' ),
				),
				'name'     => array(
					'type'        => 'string',
					'description' => __( 'New display name for the price.', 'surecart' ),
				),
				'archived' => array(
					'type'        => 'boolean',
					'description' => __( 'Whether to archive this price.', 'surecart' ),
				),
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
				'price'   => array( 'type' => 'object' ),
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
			return $this->error( 'missing_id', __( 'A price ID is required.', 'surecart' ) );
		}

		$data = array();

		if ( isset( $input['amount'] ) ) {
			$data['amount'] = intval( $input['amount'] );
			if ( $data['amount'] < 0 ) {
				return $this->error( 'invalid_amount', __( 'Amount must be zero or greater.', 'surecart' ) );
			}

			// Same rule as create-price: 0 is a valid ad-hoc default, but would make a fixed price free.
			if ( 0 === $data['amount'] ) {
				$existing = Price::find( $id );

				if ( is_wp_error( $existing ) ) {
					return $existing;
				}

				if ( empty( $existing->ad_hoc ) ) {
					return $this->error( 'invalid_amount', __( 'Amount must be greater than zero for a fixed price. Only an ad-hoc price can have an amount of 0.', 'surecart' ) );
				}
			}
		}

		if ( isset( $input['scratch_amount'] ) ) {
			// Putting an existing price on sale usually means sending only the scratch, so the
			// amount to compare against is whatever the price already charges.
			$against = isset( $data['amount'] ) ? $data['amount'] : null;

			if ( intval( $input['scratch_amount'] ) > 0 && null === $against ) {
				$existing = Price::find( $id );

				if ( is_wp_error( $existing ) ) {
					return $existing;
				}

				$against = isset( $existing->amount ) ? intval( $existing->amount ) : null;
			}

			$scratch = $this->scratch_amount( $input['scratch_amount'], $against );

			if ( is_wp_error( $scratch ) ) {
				return $scratch;
			}

			$data['scratch_amount'] = $scratch;
		}

		if ( ! empty( $input['name'] ) ) {
			$data['name'] = sanitize_text_field( $input['name'] );
		}

		if ( isset( $input['archived'] ) ) {
			$data['archived'] = (bool) $input['archived'];
		}

		if ( empty( $data ) ) {
			return $this->error( 'missing_fields', __( 'At least one field must be provided to update.', 'surecart' ) );
		}

		$data['id'] = $id;
		$price      = Price::update( $data );
		if ( is_wp_error( $price ) ) {
			return $price;
		}

		return $this->success(
			array(
				'price' => $this->model_to_array( $price ),
			)
		);
	}
}
