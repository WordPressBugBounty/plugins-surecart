<?php
/**
 * Totals of a checkout: the order summary on order and plan screens.
 *
 * @var object $checkout Checkout model.
 */

use SureCart\CustomerDashboard\Markup;

$checkout = $checkout ?? null;
if ( empty( $checkout ) || ! is_object( $checkout ) ) {
	return;
}

$shipping_method = $checkout->selected_shipping_choice->shipping_method->name ?? '';
$coupon          = $checkout->discount->promotion->code ?? '';
$fees            = array_merge( (array) ( $checkout->checkout_fees->data ?? [] ), (array) ( $checkout->shipping_fees->data ?? [] ) );

$rows = [
	__( 'Subtotal', 'surecart' ) => ( $checkout->subtotal_amount ?? 0 ) !== ( $checkout->total_amount ?? 0 ) ? esc_html( $checkout->subtotal_display_amount ) : '',
	__( 'Trial', 'surecart' )    => ! empty( $checkout->trial_amount ) ? esc_html( $checkout->trial_display_amount ) : '',
	/* translators: %s: coupon code */
	( $coupon ? sprintf( __( 'Discount (%s)', 'surecart' ), $coupon ) : __( 'Discounts', 'surecart' ) ) => ! empty( $checkout->discount_amount ) ? esc_html( $checkout->discounts_display_amount ) : '',
	/* translators: %s: shipping method name */
	( $shipping_method ? sprintf( __( 'Shipping (%s)', 'surecart' ), $shipping_method ) : __( 'Shipping', 'surecart' ) ) => ! empty( $checkout->shipping_amount ) ? esc_html( $checkout->shipping_display_amount ) : '',
];

$fee_rows = array_map( fn( $fee ) => [ $fee->description ?? __( 'Fee', 'surecart' ), esc_html( $fee->display_amount ?? '' ) ], $fees );

$totals = [
	__( 'Tax', 'surecart' )              => ! empty( $checkout->tax_amount ) ? esc_html( $checkout->tax_display_amount ) . ( ! empty( $checkout->tax_inclusive_amount ) ? ' <small>' . esc_html__( '(included)', 'surecart' ) . '</small>' : '' ) : '',
	__( 'Total', 'surecart' )            => '<small>' . esc_html( strtoupper( $checkout->currency ?? '' ) ) . '</small>' . esc_html( $checkout->total_display_amount ?? '' ),
	__( 'Proration', 'surecart' )        => ! empty( $checkout->proration_amount ) ? esc_html( $checkout->proration_display_amount ) : '',
	__( 'Applied Balance', 'surecart' )  => ! empty( $checkout->applied_balance_amount ) ? esc_html( $checkout->applied_balance_display_amount ) : '',
	__( 'Credited Balance', 'surecart' ) => ! empty( $checkout->credited_balance_amount ) ? esc_html( $checkout->credited_balance_display_amount ) : '',
	__( 'Amount Due', 'surecart' )       => ( $checkout->amount_due ?? 0 ) !== ( $checkout->total_amount ?? 0 ) ? esc_html( $checkout->amount_due_display_amount ) : '',
	__( 'Paid', 'surecart' )             => ! empty( $checkout->paid_amount ) ? esc_html( $checkout->paid_display_amount ) : '',
	__( 'Refunded', 'surecart' )         => ! empty( $checkout->refunded_amount ) ? esc_html( $checkout->refunded_display_amount ) : '',
	__( 'Net Payment', 'surecart' )      => ! empty( $checkout->refunded_amount ) ? esc_html( $checkout->net_paid_display_amount ) : '',
];

// A list, not label keys: two fees, or a fee named "Total", must each keep their own row.
echo Markup::rowList( array_merge( Markup::pairs( $rows ), $fee_rows, Markup::pairs( $totals, [ __( 'Total', 'surecart' ), __( 'Amount Due', 'surecart' ) ] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

if ( ( $checkout->tax_reverse_charged_amount ?? 0 ) > 0 ) : ?>
	<p class="sc-customer-rows__note"><?php esc_html_e( '*Tax to be paid on reverse charge basis', 'surecart' ); ?></p>
<?php endif; ?>
