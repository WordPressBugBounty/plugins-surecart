<?php

namespace SureCart\CustomerDashboard\Resources;

use SureCart\CustomerDashboard\Markup;
use SureCart\Models\PaymentMethod;

/**
 * The customer's saved, reusable payment methods.
 */
class PaymentMethodResource extends AbstractResource {
	/**
	 * Model class.
	 *
	 * @var string
	 */
	protected $model = PaymentMethod::class;

	/**
	 * Capability noun.
	 *
	 * @var string
	 */
	protected $capability = 'payment_method';

	/**
	 * List expands; `customer` tells which method is the default.
	 *
	 * @var string[]
	 */
	protected $list_with = [ 'card', 'customer', 'billing_agreement', 'paypal_account', 'payment_instrument', 'bank_account' ];

	/**
	 * List columns.
	 *
	 * @var string[]
	 */
	protected $columns = [ 'method', 'expires', 'default' ];

	/**
	 * Empty list icon.
	 *
	 * @var string
	 */
	protected $icon = 'credit-card';

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'payment_method';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Payment Methods', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function emptyMessage(): string {
		return __( "You don't have any saved payment methods.", 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function query(): array {
		return [ 'reusable' => true ];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function fieldDefinitions(): array {
		return [
			'method'  => [
				'label'  => __( 'Payment Method', 'surecart' ),
				'sample' => '**** 4242',
				'render' => fn( $payment_method ) => Markup::view( 'customer-dashboard/payment-method', [ 'payment_method' => $payment_method ] ),
			],
			'expires' => [
				'label'  => __( 'Expiration', 'surecart' ),
				/* translators: 1: expiry month, 2: expiry year */
				'sample' => sprintf( __( 'Exp. %1$s/%2$s', 'surecart' ), '12', '2030' ),
				'render' => [ $this, 'expires' ],
			],
			'default' => [
				'label'  => __( 'Default Badge', 'surecart' ),
				'sample' => __( 'Default', 'surecart' ),
				'badge'  => 'info',
				'render' => fn( $payment_method ) => $this->isDefault( $payment_method ) ? Markup::badge( __( 'Default', 'surecart' ), 'info' ) : '',
			],
			'mode'    => [
				'label'  => __( 'Test Mode Badge', 'surecart' ),
				'sample' => __( 'Test Mode', 'surecart' ),
				'badge'  => 'warning',
				'render' => fn( $payment_method ) => empty( $payment_method->live_mode ) ? Markup::badge( __( 'Test Mode', 'surecart' ), 'warning' ) : '',
			],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function listActionDefinitions( array $items ): array {
		$dashboard = \SureCart::customerDashboard();
		return [
			'history' => [
				'label' => __( 'Payment History', 'surecart' ),
				'icon'  => 'clock',
				'href'  => $dashboard->url(
					[
						'model'  => 'charge',
						'action' => 'index',
					]
				),
			],
			'add'     => [
				'label' => __( 'Add', 'surecart' ),
				'icon'  => 'plus',
				'href'  => $dashboard->url(
					[
						'model'  => 'payment_method',
						'action' => 'create',
					]
				),
			],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function actionDefinitions(): array {
		return [
			'make_default' => [
				'label'          => __( 'Make Default', 'surecart' ),
				'visible'        => fn( $payment_method ) => ! empty( $payment_method->customer->id ) && ! $this->isDefault( $payment_method ),
				'request'        => fn( $payment_method ) => [
					'path'   => 'surecart/v1/customers/' . $payment_method->customer->id,
					'method' => 'PATCH',
					'data'   => [
						'default_payment_method'         => $payment_method->id,
						'cascade_default_payment_method' => false,
					],
				],
				'confirm'        => __( 'A default payment method will be used as a fallback in case other payment methods get removed from a subscription.', 'surecart' ),
				// Shown as a checkbox in the confirm dialog; sent with the request.
				'confirm_toggle' => [
					'name'        => 'cascade_default_payment_method',
					'label'       => __( 'Update All Subscriptions', 'surecart' ),
					'description' => __( 'Update all existing subscriptions to use this payment method', 'surecart' ),
				],
			],
			'remove'       => [
				'label'   => __( 'Delete', 'surecart' ),
				'visible' => fn( $payment_method ) => ! $this->isDefault( $payment_method ) || $this->canDetachDefault(),
				'request' => fn( $payment_method ) => [
					'path'   => 'surecart/v1/payment_methods/' . $payment_method->id . '/detach',
					'method' => 'PATCH',
				],
				'confirm' => __( 'Are you sure you want to remove this payment method?', 'surecart' ),
			],
		];
	}

	/**
	 * Card expiry, or the PayPal account email.
	 *
	 * @param PaymentMethod $payment_method Payment method.
	 *
	 * @return string
	 */
	public function expires( $payment_method ): string {
		if ( ! empty( $payment_method->card->exp_month ) ) {
			/* translators: 1: expiry month, 2: expiry year */
			return esc_html( sprintf( __( 'Exp. %1$s/%2$s', 'surecart' ), $payment_method->card->exp_month, $payment_method->card->exp_year ?? '' ) );
		}
		return Markup::text( $payment_method->paypal_account->email ?? '' );
	}

	/**
	 * Whether this is its customer's default payment method.
	 *
	 * @param PaymentMethod $payment_method Payment method.
	 *
	 * @return bool
	 */
	public function isDefault( $payment_method ): bool {
		return ! empty( $payment_method->id ) && ( $payment_method->customer->default_payment_method ?? null ) === $payment_method->id;
	}

	/**
	 * Whether the store lets customers remove their default payment method.
	 *
	 * @return bool
	 */
	protected function canDetachDefault(): bool {
		return (bool) ( \SureCart::account()->subscription_protocol->default_payment_method_detach_enabled ?? false );
	}
}
