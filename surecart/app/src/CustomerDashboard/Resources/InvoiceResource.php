<?php

namespace SureCart\CustomerDashboard\Resources;

use SureCart\CustomerDashboard\Markup;
use SureCart\Models\Invoice;

/**
 * The customer's open and paid invoices.
 */
class InvoiceResource extends AbstractResource {
	/**
	 * Model class.
	 *
	 * @var string
	 */
	protected $model = Invoice::class;

	/**
	 * Capability noun.
	 *
	 * @var string
	 */
	protected $capability = 'invoice';

	/**
	 * Classic list query filter.
	 *
	 * @var string
	 */
	protected $query_filter = 'surecart/dashboard/invoice_list/query';

	/**
	 * List expands.
	 *
	 * @var string[]
	 */
	protected $list_with = [ 'checkout' ];

	/**
	 * List columns.
	 *
	 * @var string[]
	 */
	protected $columns = [ 'number', 'date', 'status', 'total' ];

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'invoice';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Invoices', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function emptyMessage(): string {
		return __( "You don't have any invoices.", 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function query(): array {
		return [ 'status' => [ 'paid', 'open' ] ];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function fieldDefinitions(): array {
		return [
			'number'   => [
				'label'  => __( 'Invoice Number', 'surecart' ),
				'sample' => '#1001',
				'render' => fn( $invoice ) => Markup::isolate( '#' . ( $invoice->order_number ?? '' ) ),
			],
			'date'     => [
				'label'  => __( 'Invoice Date', 'surecart' ),
				'sample' => date_i18n( get_option( 'date_format' ) ),
				'render' => fn( $invoice ) => esc_html( ! empty( $invoice->issue_date ) ? $invoice->issue_date_date : ( $invoice->created_at_date ?? '' ) ),
			],
			'due_date' => [
				'label'  => __( 'Due Date', 'surecart' ),
				/* translators: %s: due date */
				'sample' => sprintf( __( 'Due %s', 'surecart' ), date_i18n( get_option( 'date_format' ) ) ),
				'render' => function ( $invoice ) {
					if ( 'open' !== ( $invoice->status ?? '' ) || empty( $invoice->due_date ) ) {
						return '';
					}
					/* translators: %s: due date */
					return esc_html( sprintf( __( 'Due %s', 'surecart' ), $invoice->due_date_date ) );
				},
			],
			'status'   => [
				'label'  => __( 'Invoice Status', 'surecart' ),
				'sample' => __( 'Paid', 'surecart' ),
				'badge'  => 'success',
				'render' => [ $this, 'status' ],
			],
			'total'    => [
				'label'  => __( 'Invoice Total', 'surecart' ),
				'sample' => '$24.00',
				'render' => fn( $invoice ) => esc_html( $invoice->checkout->amount_due_display_amount ?? '' ),
			],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function actionDefinitions(): array {
		return [
			'pay'  => [
				'label'   => __( 'Pay Invoice', 'surecart' ),
				'visible' => fn( $invoice ) => 'open' === ( $invoice->status ?? '' ),
				'href'    => [ $this, 'url' ],
			],
			'view' => [
				'label'   => __( 'View Order', 'surecart' ),
				'visible' => fn( $invoice ) => 'paid' === ( $invoice->status ?? '' ) && '' !== $this->url( $invoice ),
				'href'    => [ $this, 'url' ],
			],
		];
	}

	/**
	 * Open invoices go to checkout to be paid; paid ones to their order, as in the classic list.
	 *
	 * @param object $invoice Invoice.
	 *
	 * @return string
	 */
	public function url( $invoice ): string {
		$checkout = $invoice->checkout ?? null;

		if ( 'open' === ( $invoice->status ?? '' ) ) {
			$checkout_id = is_object( $checkout ) ? ( $checkout->id ?? '' ) : (string) $checkout;
			return $checkout_id ? add_query_arg( 'checkout_id', $checkout_id, \SureCart::pages()->url( 'checkout' ) ) : '';
		}

		$order    = is_object( $checkout ) ? ( $checkout->order ?? null ) : null;
		$order_id = is_object( $order ) ? ( $order->id ?? '' ) : (string) $order;

		return $order_id ? \SureCart::customerDashboard()->url(
			[
				'action' => 'show',
				'model'  => 'order',
				'id'     => $order_id,
			]
		) : '';
	}

	/**
	 * Invoice status badge.
	 *
	 * @param object $invoice Invoice.
	 *
	 * @return string
	 */
	public function status( $invoice ): string {
		$statuses = [
			'paid'  => [ __( 'Paid', 'surecart' ), 'success' ],
			'open'  => [ __( 'Open', 'surecart' ), 'info' ],
			'draft' => [ __( 'Draft', 'surecart' ), 'default' ],
		];

		[ $label, $type ] = $statuses[ $invoice->status ?? '' ] ?? [ (string) ( $invoice->status ?? '' ), 'default' ];
		return Markup::badge( $label, $type );
	}
}
