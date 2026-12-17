<?php

namespace SureCart\Abilities\Concerns;

/**
 * The redemption limit and expiry a promotion code shares between create and update.
 */
trait LimitsPromotions {
	/**
	 * Schema for the limit fields.
	 *
	 * @return array
	 */
	protected function promotion_limit_properties(): array {
		return array(
			'max_redemptions' => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => __( 'How many times this code can be used in total, across all customers. Leave it out for no limit.', 'surecart' ),
			),
			'redeem_by'       => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => __( 'Unix timestamp after which this code stops working, the same format as a coupon\'s redeem_by. Leave it out for a code that never expires.', 'surecart' ),
			),
		);
	}

	/**
	 * The limit fields that were sent, ready for the API.
	 *
	 * @param array $input The ability input.
	 *
	 * @return array|\WP_Error
	 */
	protected function promotion_limits( array $input ) {
		$data = array();

		if ( isset( $input['max_redemptions'] ) ) {
			$data['max_redemptions'] = absint( $input['max_redemptions'] );
		}

		if ( isset( $input['redeem_by'] ) ) {
			$data['redeem_by'] = absint( $input['redeem_by'] );

			if ( $data['redeem_by'] <= time() ) {
				return $this->error( 'invalid_redeem_by', __( 'redeem_by is in the past, so the code would never work. Use a Unix timestamp in the future.', 'surecart' ) );
			}
		}

		return $data;
	}
}
