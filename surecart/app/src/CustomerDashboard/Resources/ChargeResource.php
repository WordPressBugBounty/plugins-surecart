<?php

namespace SureCart\CustomerDashboard\Resources;

use SureCart\CustomerDashboard\Markup;
use SureCart\Models\Charge;

/**
 * The customer's payment history.
 */
class ChargeResource extends AbstractResource {
	/**
	 * Model class.
	 *
	 * @var string
	 */
	protected $model = Charge::class;

	/**
	 * Capability noun.
	 *
	 * @var string
	 */
	protected $capability = 'charge';

	/**
	 * List expands.
	 *
	 * @var string[]
	 */
	protected $list_with = [ 'checkout', 'checkout.order', 'payment_method', 'payment_method.card', 'payment_method.payment_instrument', 'payment_method.paypal_account', 'payment_method.bank_account' ];

	/**
	 * List columns.
	 *
	 * @var string[]
	 */
	protected $columns = [ 'date', 'amount', 'status', 'payment_method' ];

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
		return 'charge';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Payment History', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function emptyMessage(): string {
		return __( "You don't have any payments.", 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function fieldDefinitions(): array {
		return [
			'date'           => [
				'label'  => __( 'Payment Date', 'surecart' ),
				'sample' => date_i18n( get_option( 'date_format' ) ),
				'render' => fn( $charge ) => esc_html( $charge->created_at_date ?? '' ),
			],
			'order'          => [
				'label'  => __( 'Order Number', 'surecart' ),
				'sample' => '#1001',
				'render' => fn( $charge ) => empty( $charge->checkout->order->number ) ? '' : Markup::isolate( '#' . $charge->checkout->order->number ),
			],
			'amount'         => [
				'label'  => __( 'Amount', 'surecart' ),
				'sample' => '$24.00',
				'render' => fn( $charge ) => esc_html( $charge->display_amount ?? '' ),
			],
			'status'         => [
				'label'  => __( 'Payment Status', 'surecart' ),
				'sample' => __( 'Paid', 'surecart' ),
				'badge'  => 'success',
				'render' => [ $this, 'status' ],
			],
			'payment_method' => [
				'label'  => __( 'Payment Method', 'surecart' ),
				'sample' => '**** 4242',
				'render' => fn( $charge ) => Markup::view( 'customer-dashboard/payment-method', [ 'payment_method' => $charge->payment_method ?? null ] ),
			],
		];
	}

	/**
	 * Charges open the order they paid for.
	 *
	 * @param object $charge Charge.
	 *
	 * @return string
	 */
	public function url( $charge ): string {
		$order_id = $charge->checkout->order->id ?? '';

		return $order_id ? \SureCart::customerDashboard()->url(
			[
				'action' => 'show',
				'model'  => 'order',
				'id'     => $order_id,
			]
		) : '';
	}

	/**
	 * Refund status badge, as in the classic payment history.
	 *
	 * @param object $charge Charge.
	 *
	 * @return string
	 */
	public function status( $charge ): string {
		if ( ! empty( $charge->fully_refunded ) ) {
			return Markup::badge( __( 'Refunded', 'surecart' ), 'danger' );
		}
		if ( ! empty( $charge->refunded_amount ) ) {
			return Markup::badge( __( 'Partially Refunded', 'surecart' ), 'warning' );
		}
		return Markup::badge( __( 'Paid', 'surecart' ), 'success' );
	}
}
