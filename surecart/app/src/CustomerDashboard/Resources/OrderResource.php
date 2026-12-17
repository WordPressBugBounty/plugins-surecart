<?php

namespace SureCart\CustomerDashboard\Resources;

use SureCart\CustomerDashboard\Markup;
use SureCart\Models\Fulfillment;
use SureCart\Models\Order;

/**
 * The customer's orders.
 */
class OrderResource extends AbstractResource {
	/**
	 * Model class.
	 *
	 * @var string
	 */
	protected $model = Order::class;

	/**
	 * Capability noun.
	 *
	 * @var string
	 */
	protected $capability = 'order';

	/**
	 * Classic list query filter.
	 *
	 * @var string
	 */
	protected $query_filter = 'surecart/dashboard/order_list/query';

	/**
	 * List expands.
	 *
	 * @var string[]
	 */
	protected $list_with = [ 'checkout', 'checkout.line_items', 'checkout.charge' ];

	/**
	 * List columns.
	 *
	 * @var string[]
	 */
	protected $columns = [ 'date', 'items', 'status', 'total' ];

	/**
	 * Empty list icon.
	 *
	 * @var string
	 */
	protected $icon = 'shopping-bag';

	/**
	 * Record expands.
	 *
	 * @var string[]
	 */
	protected $with = [
		'checkout',
		'checkout.checkout_fees',
		'checkout.shipping_fees',
		'checkout.line_items',
		'line_item.price',
		'line_item.fees',
		'line_item.variant',
		'line_item.component_line_items',
		'variant.image',
		'price.product',
		'checkout.manual_payment_method',
		'checkout.payment_method',
		'checkout.selected_shipping_choice',
		'shipping_choice.shipping_method',
		'payment_method.card',
		'payment_method.payment_instrument',
		'payment_method.paypal_account',
		'payment_method.bank_account',
		'checkout.discount',
		'discount.promotion',
		'checkout.charge',
	];

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'order';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Order History', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function emptyMessage(): string {
		return __( "You don't have any orders.", 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function query(): array {
		return [ 'status' => [ 'paid', 'processing', 'payment_failed', 'canceled', 'void' ] ];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function fieldDefinitions(): array {
		return [
			'number'          => [
				'label'  => __( 'Order Number', 'surecart' ),
				'sample' => '#1001',
				'render' => fn( $order ) => Markup::isolate( '#' . ( $order->number ?? '' ) ),
			],
			'date'            => [
				'label'  => __( 'Order Date', 'surecart' ),
				'sample' => date_i18n( get_option( 'date_format' ) ),
				'render' => fn( $order ) => esc_html( $order->checkout->charge->created_at_date ?? $order->created_at_date ?? '' ),
			],
			'status'          => [
				'label'  => __( 'Order Status', 'surecart' ),
				'sample' => __( 'Paid', 'surecart' ),
				'badge'  => 'success',
				'render' => [ $this, 'status' ],
			],
			'shipment_status' => [
				'label'  => __( 'Shipment Status', 'surecart' ),
				'sample' => __( 'Shipped', 'surecart' ),
				'badge'  => 'info',
				'render' => [ $this, 'shipmentStatus' ],
			],
			'items'           => [
				'label'  => __( 'Item Count', 'surecart' ),
				/* translators: %s: number of items */
				'sample' => sprintf( _n( '%s item', '%s items', 2, 'surecart' ), 2 ),
				'render' => function ( $order ) {
					$count = (int) ( $order->checkout->delivered_items_count ?? 0 );
					/* translators: %s: number of items */
					return esc_html( sprintf( _n( '%s item', '%s items', $count, 'surecart' ), $count ) );
				},
			],
			'total'           => [
				'label'  => __( 'Order Total', 'surecart' ),
				'sample' => '$24.00',
				'render' => fn( $order ) => esc_html( $order->checkout->amount_due_display_amount ?? '' ),
			],
			'mode'            => [
				'label'  => __( 'Test Mode Badge', 'surecart' ),
				'sample' => __( 'Test Mode', 'surecart' ),
				'badge'  => 'warning',
				'render' => fn( $order ) => empty( $order->checkout->live_mode ) ? Markup::badge( __( 'Test Mode', 'surecart' ), 'warning' ) : '',
			],
			'payment_method'  => [
				'label'  => __( 'Payment Method', 'surecart' ),
				'sample' => '**** 4242',
				'render' => fn( $order ) => Markup::view( 'customer-dashboard/payment-method', [ 'payment_method' => $order->checkout->payment_method ?? null ] ),
			],
			'instructions'    => [
				'label'   => __( 'Payment Instructions', 'surecart' ),
				'sample'  => __( 'Pay by bank transfer within 7 days.', 'surecart' ),
				'preview' => fn() => $this->instructions(
					(object) [
						'checkout' => (object) [
							'manual_payment_method' => (object) [
								'name'         => __( 'Bank Transfer', 'surecart' ),
								'instructions' => __( 'Pay by bank transfer within 7 days.', 'surecart' ),
							],
						],
					]
				),
				'render'  => [ $this, 'instructions' ],
			],
			'line_items'      => [
				'label'   => __( 'Order Items', 'surecart' ),
				'sample'  => __( 'Product name × 1', 'surecart' ),
				'preview' => fn() => Markup::view( 'customer-dashboard/line-items', [ 'line_items' => Markup::sampleCheckout()->line_items->data ] ),
				'render'  => fn( $order ) => Markup::view( 'customer-dashboard/line-items', [ 'line_items' => $order->checkout->line_items->data ?? [] ] ),
			],
			'summary'         => [
				'label'   => __( 'Order Summary', 'surecart' ),
				'sample'  => __( 'Subtotal, tax and total', 'surecart' ),
				'preview' => fn() => Markup::view( 'customer-dashboard/checkout-summary', [ 'checkout' => Markup::sampleCheckout() ] ),
				'render'  => fn( $order ) => Markup::view( 'customer-dashboard/checkout-summary', [ 'checkout' => $order->checkout ?? null ] ),
			],
			'fulfillments'    => [
				'label'   => __( 'Shipments', 'surecart' ),
				'sample'  => __( 'Shipped · Tracking number', 'surecart' ),
				'preview' => fn() => Markup::view(
					'customer-dashboard/fulfillments',
					[
						'fulfillments'      => [],
						'awaiting_shipment' => true,
					]
				),
				'render'  => [ $this, 'fulfillments' ],
			],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function actionDefinitions(): array {
		return [
			'view'    => [
				'label'   => __( 'View Order', 'surecart' ),
				'visible' => fn( $order ) => ! empty( $order->id ),
				'href'    => [ $this, 'url' ],
			],
			'receipt' => [
				'label'   => __( 'Download Receipt', 'surecart' ),
				'visible' => fn( $order ) => ! empty( $order->statement_url ),
				'href'    => fn( $order ) => add_query_arg( 'receipt', 'true', $order->statement_url ),
				'target'  => '_blank',
			],
		];
	}

	/**
	 * Order status badge; refunds win over the order status, as in the classic list.
	 *
	 * @param Order $order Order.
	 *
	 * @return string
	 */
	public function status( $order ): string {
		$charge = $order->checkout->charge ?? null;

		if ( is_object( $charge ) && ! empty( $charge->fully_refunded ) ) {
			return Markup::badge( __( 'Refunded', 'surecart' ), 'danger' );
		}
		if ( is_object( $charge ) && ! empty( $charge->refunded_amount ) ) {
			return Markup::badge( __( 'Partially Refunded', 'surecart' ), 'info' );
		}

		$statuses = [
			'processing'     => [ __( 'Processing', 'surecart' ), 'warning' ],
			'paid'           => [ __( 'Paid', 'surecart' ), 'success' ],
			'payment_failed' => [ __( 'Payment Failed', 'surecart' ), 'danger' ],
			'canceled'       => [ __( 'Canceled', 'surecart' ), 'danger' ],
			'void'           => [ __( 'Canceled', 'surecart' ), 'danger' ],
			'draft'          => [ __( 'Draft', 'surecart' ), 'default' ],
		];

		[ $label, $type ] = $statuses[ $order->status ?? '' ] ?? [ (string) ( $order->status ?? '' ), 'default' ];
		return Markup::badge( $label, $type );
	}

	/**
	 * Shipment status badge, hidden for orders with nothing to ship.
	 *
	 * @param Order $order Order.
	 *
	 * @return string
	 */
	public function shipmentStatus( $order ): string {
		$statuses = [
			'unshipped'         => [ __( 'Not Shipped', 'surecart' ), 'default' ],
			'shipped'           => [ __( 'Shipped', 'surecart' ), 'info' ],
			'partially_shipped' => [ __( 'Partially Shipped', 'surecart' ), 'warning' ],
			'delivered'         => [ __( 'Delivered', 'surecart' ), 'success' ],
			'label_purchased'   => [ __( 'Preparing to Ship', 'surecart' ), 'info' ],
			'in_transit'        => [ __( 'In Transit', 'surecart' ), 'warning' ],
		];

		if ( empty( $statuses[ $order->shipment_status ?? '' ] ) ) {
			return '';
		}

		[ $label, $type ] = $statuses[ $order->shipment_status ];
		return Markup::badge( $label, $type );
	}

	/**
	 * Shipments with tracking, or the pre-shipment notice.
	 *
	 * @param Order $order Order.
	 *
	 * @return string
	 */
	public function fulfillments( $order ): string {
		$fulfillments = Fulfillment::where(
			[
				'order_ids'       => [ $order->id ],
				'shipment_status' => [ 'shipped', 'delivered', 'in_transit', 'label_purchased', 'unshipped', 'returned', 'failed' ],
			]
		)->with( [ 'trackings', 'shipments', 'fulfillment_items', 'fulfillment_item.line_item', 'line_item.price', 'price.product' ] )->get();

		$fulfillments = is_wp_error( $fulfillments ) ? [] : array_values(
			array_filter(
				(array) $fulfillments,
				// A voided label resets the status to unshipped; keep those, hide never-labeled ones.
				fn( $fulfillment ) => 'unshipped' !== ( $fulfillment->shipment_status ?? '' )
					|| array_filter( (array) ( $fulfillment->shipments->data ?? [] ), fn( $shipment ) => 'voided' === ( $shipment->status ?? '' ) )
			)
		);

		/** This filter is documented in packages/blocks/Controllers/OrderController.php */
		$show_notice = (bool) apply_filters( 'surecart/dashboard/order/pre_shipment_notice', true );
		$shippable   = array_filter( (array) ( $order->checkout->line_items->data ?? [] ), fn( $item ) => ! empty( $item->price->product->shipping_enabled ) );

		return Markup::view(
			'customer-dashboard/fulfillments',
			[
				'fulfillments'      => $fulfillments,
				'awaiting_shipment' => $show_notice && $shippable && in_array( $order->status ?? '', [ 'paid', 'processing' ], true ),
			]
		);
	}

	/**
	 * The manual payment method's instructions, in an info box like the classic order screen.
	 *
	 * @param Order $order Order.
	 *
	 * @return string
	 */
	public function instructions( $order ): string {
		$method = $order->checkout->manual_payment_method ?? null;
		if ( empty( $method->instructions ) ) {
			return '';
		}

		return sprintf(
			'<div class="sc-alert sc-alert__alert--info sc-customer-instructions">%s<div class="sc-alert__text"><strong>%s</strong>%s</div></div>',
			wp_kses( \SureCart::svg()->get( 'info', [ 'class' => 'sc-customer-instructions__icon', 'aria-hidden' => 'true' ] ), sc_allowed_svg_html() ),
			esc_html( $method->name ?? '' ),
			wp_kses_post( wpautop( $method->instructions ) )
		);
	}
}
