<?php
/**
 * A saved payment method: card, bank account, PayPal or other instrument.
 *
 * @var object $payment_method Payment method model.
 */

$payment_method = $payment_method ?? null;
if ( empty( $payment_method ) || ! is_object( $payment_method ) ) {
	return;
}

$sc_icon = static function ( $name ) {
	return wp_kses( \SureCart::svg()->get( $name, [ 'class' => 'sc-customer-payment-method__icon', 'aria-hidden' => 'true' ] ), sc_allowed_svg_html() );
};

$bank       = $payment_method->bank_account ?? null;
$instrument = $payment_method->payment_instrument ?? null;
$card       = $payment_method->card ?? null;
$paypal     = $payment_method->paypal_account ?? null;
$card_logos = [ 'visa', 'mastercard', 'amex', 'discover', 'diners', 'jcb', 'unionpay' ];
?>
<span class="sc-customer-payment-method">
	<?php if ( ! empty( $bank->id ) ) : ?>
		<span>
			<?php
			echo esc_html( 'savings' === ( $bank->account_type ?? '' ) ? __( 'Savings', 'surecart' ) : __( 'Checking', 'surecart' ) ) . ' ';
			echo \SureCart\CustomerDashboard\Markup::isolate( '**** ' . ( $bank->last4 ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</span>
	<?php elseif ( ! empty( $instrument->instrument_type ) ) : ?>
		<?php echo $sc_icon( $instrument->instrument_type ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span><?php echo esc_html( ! empty( $payment_method->payment_method_name ) ? $payment_method->payment_method_name : ucfirst( $instrument->instrument_type ) ); ?></span>
	<?php elseif ( ! empty( $card->brand ) ) : ?>
		<?php echo $sc_icon( in_array( $card->brand, $card_logos, true ) ? $card->brand : 'creditcard' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span><?php echo \SureCart\CustomerDashboard\Markup::isolate( '**** ' . ( $card->last4 ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
	<?php elseif ( ! empty( $paypal->id ) ) : ?>
		<?php echo $sc_icon( 'paypal' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span><?php echo esc_html( $paypal->email ?? '' ); ?></span>
	<?php else : ?>
		<span><?php echo esc_html( $payment_method->processor_type ?? '' ); ?></span>
	<?php endif; ?>
</span>
