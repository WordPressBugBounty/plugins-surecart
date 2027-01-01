<?php
use SureCart\Models\Customer;
use SureCart\Models\Processor;
use SureCart\Models\User;

if ( ! is_user_logged_in() ) {
	return '';
}

$dashboard = \SureCart::customerDashboard();
$label     = ! empty( $attributes['label'] ) ? $attributes['label'] : __( 'Add Payment Method', 'surecart' );
$add_url   = '';
$notice    = '';
$switch    = [];
$options   = [];
$methods   = [];
$live_mode = true;

if ( ! empty( $attributes['linkOnly'] ) ) {
	if ( ! User::current()->isCustomer() ) {
		return '';
	}
	$add_url = $dashboard->url(
		[
			'model'  => 'payment_method',
			'action' => 'create',
		]
	);
	return 'file:./view.php';
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$live_mode   = 'false' !== sanitize_text_field( wp_unslash( $_GET['live_mode'] ?? '' ) );
$customer_id = User::current()->customerId( $live_mode ? 'live' : 'test' );

$list_url = $dashboard->url(
	[
		'model'  => 'payment_method',
		'action' => 'index',
	]
);

$success_url = esc_url_raw( wp_unslash( $_GET['success_url'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$success_url = '' === $success_url ? $list_url : wp_validate_redirect( $success_url, $list_url );
// Processors (Stripe, Mollie) need an absolute return URL.
$success_url = WP_Http::make_absolute_url( $success_url, home_url( '/' ) );

if ( empty( $customer_id ) ) {
	$other_mode = User::current()->customerId( $live_mode ? 'test' : 'live' );
	if ( $live_mode && $other_mode ) {
		$notice = __( 'You are not a live mode customer.', 'surecart' );
		$switch = [
			$dashboard->routeUrl(
				[
					'live_mode'   => 'false',
					'success_url' => rawurlencode( $success_url ),
				]
			),
			__( 'Switch to test mode.', 'surecart' ),
		];
	} elseif ( ! $live_mode && $other_mode ) {
		$notice = __( 'You are not a test mode customer.', 'surecart' );
		$switch = [ $dashboard->routeUrl( [ 'success_url' => rawurlencode( $success_url ) ] ), __( 'Switch to live mode.', 'surecart' ) ];
	} else {
		$notice = __( 'You are not currently a customer.', 'surecart' );
	}
	return 'file:./view.php';
}

$processors = Processor::get();
$by_type    = [];
foreach ( is_wp_error( $processors ) ? [] : (array) $processors as $processor ) {
	if ( (bool) ( $processor->live_mode ?? false ) === $live_mode && ! empty( $processor->recurring_enabled ) && ! empty( $processor->enabled ) ) {
		$by_type[ $processor->processor_type ] = $processor;
	}
}

if ( empty( $by_type ) ) {
	$notice = __( 'You cannot currently add a payment method. Please contact us for support.', 'surecart' );
	return 'file:./view.php';
}

$mollie = $by_type['mollie'] ?? null;

// Mollie takes over the screen; otherwise Paystack only shows without Stripe, Razorpay only without either.
if ( $mollie ) {
	$customer = Customer::with( [ 'shipping_address' ] )->find( $customer_id );
	$types    = $mollie->where(
		[
			'amount'   => 0,
			'country'  => is_wp_error( $customer ) ? '' : ( $customer->shipping_address->country ?? '' ),
			'currency' => \SureCart::account()->currency,
			'reusable' => true,
		]
	)->paymentMethodTypes();
	$methods  = is_wp_error( $types ) || empty( $types->data ) ? [] : array_values( (array) $types->data );

	if ( ! $methods ) {
		$notice = is_wp_error( $types ) ? $types->get_error_message() : __( 'You cannot currently add a payment method. Please contact us for support.', 'surecart' );
		return 'file:./view.php';
	}
} else {
	$card_label = __( 'Credit Card', 'surecart' );
	$options    = array_filter(
		[
			'stripe'   => isset( $by_type['stripe'] ) ? [ 'creditcard', $card_label ] : null,
			'paypal'   => isset( $by_type['paypal'] ) ? [ 'paypal', __( 'PayPal', 'surecart' ) ] : null,
			'paystack' => isset( $by_type['paystack'] ) && ! isset( $by_type['stripe'] ) ? [ 'creditcard', $card_label ] : null,
			'razorpay' => isset( $by_type['razorpay'] ) && ! isset( $by_type['stripe'] ) && ! isset( $by_type['paystack'] ) ? [ 'razorpay', __( 'Cards, Netbanking, Wallet & UPI', 'surecart' ) ] : null,
		]
	);

	if ( ! $options ) {
		$notice = __( 'You cannot currently add a payment method. Please contact us for support.', 'surecart' );
		return 'file:./view.php';
	}
}

$context = [
	'customerId'  => $customer_id,
	'liveMode'    => $live_mode,
	'currency'    => \SureCart::account()->currency,
	'locale'      => str_replace( '_', '-', determine_locale() ),
	'selected'    => (string) array_key_first( $options ),
	'processorId' => $mollie->id ?? '',
	'methodType'  => $methods[0]->id ?? '',
	'busy'        => false,
	'error'       => '',
];

wp_interactivity_state(
	'surecart/customer-payment-method',
	[
		'successUrl'    => $success_url,
		'isSelected'    => function () {
			$context = wp_interactivity_get_context();
			return ( $context['selected'] ?? '' ) === ( $context['processor'] ?? null );
		},
		'genericError'  => __( 'Something went wrong. Please try again.', 'surecart' ),
		'sdkError'      => __( 'The payment form could not be loaded. Please reload and try again.', 'surecart' ),
		'notProcessed'  => __( 'The payment did not process. Please try again.', 'surecart' ),
		/* translators: %s: Paystack transaction status. */
		'paystackError' => __( 'Paystack transaction could not be finished. Status: %s', 'surecart' ),
		'verifyError'   => __( 'Payment verification failed. Please contact support.', 'surecart' ),
	]
);

return 'file:./view.php';
