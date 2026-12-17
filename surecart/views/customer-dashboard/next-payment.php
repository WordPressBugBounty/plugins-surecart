<?php
/**
 * A plan's next payment: the amount, expandable to the upcoming invoice.
 *
 * @var object $checkout       Upcoming period checkout.
 * @var string $remaining      Remaining payments text, or ''.
 * @var string $payment_method Payment method markup (escaped), or ''.
 */

use SureCart\CustomerDashboard\Markup;

$remaining      = $remaining ?? '';
$payment_method = $payment_method ?? '';
?>
<details class="sc-customer-next-payment">
	<summary>
		<span>
			<?php
			echo wp_kses(
				/* translators: %s: amount */
				sprintf( esc_html__( 'Your next payment is %s', 'surecart' ), '<strong><bdi>' . esc_html( $checkout->amount_due_display_amount ?? '' ) . '</bdi></strong>' ),
				[
					'strong' => [],
					'bdi'    => [],
				]
			);
			?>
			<?php if ( '' !== $remaining ) : ?>
				&mdash; <?php echo esc_html( $remaining ); ?>
			<?php endif; ?>
		</span>
		<?php echo wp_kses( \SureCart::svg()->get( 'chevron-down', [ 'class' => 'sc-customer-next-payment__icon', 'aria-hidden' => 'true' ] ), sc_allowed_svg_html() ); ?>
	</summary>
	<div class="sc-customer-next-payment__details">
		<?php echo Markup::view( 'customer-dashboard/line-items', [ 'line_items' => $checkout->line_items->data ?? [] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<?php echo Markup::view( 'customer-dashboard/checkout-summary', [ 'checkout' => $checkout ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<?php echo Markup::rows( [ __( 'Payment', 'surecart' ) => $payment_method ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
</details>
