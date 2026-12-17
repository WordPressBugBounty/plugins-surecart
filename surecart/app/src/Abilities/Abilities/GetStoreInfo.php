<?php

namespace SureCart\Abilities\Abilities;

use SureCart\Models\Account;
use SureCart\Models\Form;
use SureCart\Models\ManualPaymentMethod;
use SureCart\Models\Processor;

/**
 * Get the store's settings and whether it is ready to sell.
 */
class GetStoreInfo extends AbstractAbility {

	/**
	 * Account fields an agent orients by; the rest of the account is internal ids and cache keys.
	 *
	 * @var string[]
	 */
	const STORE_FIELDS = array( 'id', 'name', 'url', 'currency', 'currency_locked', 'time_zone', 'locale', 'plan', 'claimed', 'claim_expired', 'entitlements' );

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/get-store-info';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Get Store Info', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Retrieve the store\'s name, currency, time zone and plan, and whether it can sell: whether it is claimed, whether checkout runs in test or live mode, which payment processors and manual payment methods are set up, and whether it can take live payments.', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_annotations(): array {
		return array(
			'readonly'    => true,
			'destructive' => false,
			'idempotent'  => true,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_instructions(): string {
		return 'Call this first when orienting to a store, and before telling a merchant their store is ready to sell.

`checkout_mode` is the mode of the default checkout form: in `test` no real money moves and orders are test orders. `can_take_live_payments` is true when a processor approved for live payments or a manual payment method is enabled. A store sells for real only when `claimed` is true, `checkout_mode` is `live` and `can_take_live_payments` is true.

Claiming the store, connecting a processor and switching checkout to live are dashboard actions with no ability. Send the merchant to `claim_url` while the store is unclaimed, and to `setup_url` for the rest.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function check_permission(): bool {
		return current_user_can( 'manage_sc_shop_settings' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_input_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_output_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'success'                => array( 'type' => 'boolean' ),
				'store'                  => array(
					'type'       => 'object',
					'properties' => array(
						'id'              => array( 'type' => 'string' ),
						'name'            => array( 'type' => 'string' ),
						'url'             => array( 'type' => 'string' ),
						'currency'        => array( 'type' => 'string' ),
						'currency_locked' => array( 'type' => 'boolean' ),
						'time_zone'       => array( 'type' => 'string' ),
						'locale'          => array( 'type' => 'string' ),
						'plan'            => array( 'type' => 'object' ),
						'claimed'         => array( 'type' => 'boolean' ),
						'claim_expired'   => array( 'type' => 'boolean' ),
						'entitlements'    => array( 'type' => 'object' ),
					),
				),
				'checkout_mode'          => array(
					'type' => 'string',
					'enum' => array( 'test', 'live', '' ),
				),
				'can_take_live_payments' => array( 'type' => 'boolean' ),
				'payment_methods'        => array(
					'type'       => 'object',
					'properties' => array(
						'processors' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'id'             => array( 'type' => 'string' ),
									'processor_type' => array( 'type' => 'string' ),
									'live_mode'      => array( 'type' => 'boolean' ),
									'enabled'        => array( 'type' => 'boolean' ),
									'approved'       => array( 'type' => 'boolean' ),
								),
							),
						),
						'manual'     => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'id'   => array( 'type' => 'string' ),
									'name' => array( 'type' => 'string' ),
								),
							),
						),
					),
				),
				'claim_url'              => array( 'type' => 'string' ),
				'setup_url'              => array( 'type' => 'string' ),
				'versions'               => array( 'type' => 'object' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The input data.
	 */
	public function execute( array $input ) {
		$account = Account::find();
		if ( is_wp_error( $account ) ) {
			return $account;
		}

		$processors = Processor::get();
		if ( is_wp_error( $processors ) ) {
			return $processors;
		}

		$manual = ManualPaymentMethod::where( array( 'archived' => false ) )->get();
		if ( is_wp_error( $manual ) ) {
			return $manual;
		}

		$default_form = \SureCart::forms()->getDefault();

		return $this->success(
			array(
				'store'                  => $this->project( $account, self::STORE_FIELDS ),
				'checkout_mode'          => ! empty( $default_form->ID ) ? (string) Form::getMode( $default_form->ID ) : '',
				// The setup guide owns the rule for what counts as a live-ready payment method.
				'can_take_live_payments' => \SureCart::setupGuide()->paymentSignals()['live_payments'],
				'payment_methods'        => array(
					'processors' => $this->project_all( (array) $processors, array( 'id', 'processor_type', 'live_mode', 'enabled', 'approved' ), 'compact' ),
					'manual'     => $this->project_all( (array) $manual, array( 'id', 'name' ), 'compact' ),
				),
				'claim_url'              => ! $account->claimed ? esc_url_raw( admin_url( 'admin.php?page=sc-claim-account' ) ) : '',
				'setup_url'              => esc_url_raw( admin_url( 'admin.php?page=sc-setup-guide' ) ),
				'versions'               => array(
					'surecart'    => \SureCart::plugin()->version(),
					'wordpress'   => get_bloginfo( 'version' ),
					'php'         => PHP_VERSION,
					'theme'       => wp_get_theme()->get( 'Name' ),
					'block_theme' => wp_is_block_theme(),
				),
			)
		);
	}
}
