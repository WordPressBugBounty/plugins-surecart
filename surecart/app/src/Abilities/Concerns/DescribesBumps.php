<?php

namespace SureCart\Abilities\Concerns;

/**
 * The order bump fields create-bump and update-bump share, and how they map to the API.
 */
trait DescribesBumps {
	/**
	 * Schema for the editable bump fields.
	 *
	 * @return array
	 */
	protected function bump_properties(): array {
		return array(
			'name'               => array(
				'type'        => 'string',
				'description' => __( 'Title shown to shoppers on the bump card. Leave it out to show the offered product\'s name; never put internal notes here.', 'surecart' ),
			),
			'price'              => array(
				'type'        => 'string',
				'description' => __( 'ID of the price being offered — the add-on the shopper can add with one click. list-prices returns a product\'s price ids.', 'surecart' ),
			),
			'percent_off'        => array(
				'type'        => 'number',
				'minimum'     => 0,
				'maximum'     => 100,
				'description' => __( 'Percentage taken off the offered price, e.g. 20 for 20% off. Use this or amount_off, not both.', 'surecart' ),
			),
			'amount_off'         => array(
				'type'        => 'integer',
				'minimum'     => 0,
				'description' => __( 'Fixed amount taken off the offered price, in the smallest unit of that price\'s currency (cents). Use this or percent_off, not both.', 'surecart' ),
			),
			'auto_apply'         => array(
				'type'        => 'boolean',
				'description' => __( 'Apply the discount when the offered price is already in the checkout and the conditions match, even if the shopper never clicks the bump. Needs filter conditions: the platform refuses it on a bump shown everywhere.', 'surecart' ),
			),
			'priority'           => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'maximum'     => 5,
				'description' => __( 'Order among bumps that match the same checkout, 1 (low) to 5 (high).', 'surecart' ),
			),
			'filter_product_ids' => array(
				'type'        => 'array',
				'items'       => array( 'type' => 'string' ),
				'description' => __( 'Products whose presence in the checkout decides whether the bump shows (see filter_match_type). Leave both filters empty to show the bump on every checkout.', 'surecart' ),
			),
			'filter_price_ids'   => array(
				'type'        => 'array',
				'items'       => array( 'type' => 'string' ),
				'description' => __( 'Prices whose presence in the checkout decides whether the bump shows, for a condition narrower than the whole product.', 'surecart' ),
			),
			'filter_match_type'  => array(
				'type'        => 'string',
				'enum'        => array( 'all', 'any', 'none' ),
				'description' => __( 'Show the bump when all, any, or none of the filter items are in the checkout. Defaults to any when filters are set on create; without a match type the platform ignores the filters.', 'surecart' ),
			),
			'cta'                => array(
				'type'        => 'string',
				'description' => __( 'Optional call-to-action line shown on the bump card under the title, e.g. "Add gift wrapping".', 'surecart' ),
			),
			'description'        => array(
				'type'        => 'string',
				'description' => __( 'Optional offer description shown on the bump card. Basic HTML is allowed.', 'surecart' ),
			),
		);
	}

	/**
	 * The bump fields that were sent, validated and shaped for the API.
	 *
	 * @param array $input The ability input.
	 * @return array|\WP_Error
	 */
	protected function bump_payload( array $input ) {
		if ( ! empty( $input['percent_off'] ) && ! empty( $input['amount_off'] ) ) {
			return $this->error( 'invalid_input', __( 'You cannot set both percent_off and amount_off. Please use one or the other.', 'surecart' ) );
		}

		if ( ! empty( $input['percent_off'] ) && ( floatval( $input['percent_off'] ) <= 0 || floatval( $input['percent_off'] ) > 100 ) ) {
			return $this->error( 'invalid_percent_off', __( 'percent_off must be more than 0 and at most 100.', 'surecart' ) );
		}

		if ( isset( $input['priority'] ) && ( (int) $input['priority'] < 1 || (int) $input['priority'] > 5 ) ) {
			return $this->error( 'invalid_priority', __( 'priority must be from 1 to 5.', 'surecart' ) );
		}

		if ( isset( $input['filter_match_type'] ) && ! in_array( $input['filter_match_type'], array( 'all', 'any', 'none' ), true ) ) {
			return $this->error( 'invalid_filter_match_type', __( 'filter_match_type must be all, any or none.', 'surecart' ) );
		}

		$data = array();

		foreach ( array( 'name', 'price', 'filter_match_type', 'cta' ) as $field ) {
			if ( isset( $input[ $field ] ) ) {
				$data[ $field ] = sanitize_text_field( $input[ $field ] );
			}
		}

		// One discount replaces the other, as the admin editor does.
		if ( ! empty( $input['percent_off'] ) ) {
			$data['percent_off'] = floatval( $input['percent_off'] );
			$data['amount_off']  = null;
		} elseif ( ! empty( $input['amount_off'] ) ) {
			$data['amount_off']  = absint( $input['amount_off'] );
			$data['percent_off'] = null;
		}

		if ( isset( $input['priority'] ) ) {
			$data['priority'] = (int) $input['priority'];
		}

		if ( isset( $input['auto_apply'] ) ) {
			$data['auto_apply'] = (bool) $input['auto_apply'];
		}

		foreach ( array( 'filter_product_ids', 'filter_price_ids' ) as $field ) {
			if ( isset( $input[ $field ] ) && is_array( $input[ $field ] ) ) {
				$data[ $field ] = array_values( array_map( 'sanitize_text_field', $input[ $field ] ) );
			}
		}

		if ( isset( $input['description'] ) ) {
			$data['description'] = wp_kses_post( $input['description'] );
		}

		// Emptying both filters means "every checkout", which the platform spells as no match type.
		if ( isset( $data['filter_product_ids'], $data['filter_price_ids'] ) && ! $data['filter_product_ids'] && ! $data['filter_price_ids'] ) {
			$data['filter_match_type'] = null;
		}

		return $data;
	}
}
