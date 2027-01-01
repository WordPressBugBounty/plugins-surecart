<?php
use SureCart\Models\ManualPaymentMethod;
use SureCart\Models\PaymentMethod;
use SureCart\Models\User;
use SureCartBlocks\Controllers\Middleware\SubscriptionNonceVerificationMiddleware;
use SureCartBlocks\Controllers\Middleware\SubscriptionPermissionsControllerMiddleware;
use SureCartBlocks\Controllers\Middleware\UpdateSubscriptionMiddleware;

$dashboard = \SureCart::customerDashboard();
$router    = $dashboard->router();

if ( 'subscription' !== $router->model() || '' === $router->id() ) {
	return '';
}

// Changing a running plan's method keeps the classic checks: nonce, edit permission, off-site setup return.
$is_update = 'update_payment_method' === $router->action();
if ( $is_update ) {
	$dashboard->runMiddleware( [ SubscriptionNonceVerificationMiddleware::class, SubscriptionPermissionsControllerMiddleware::class, UpdateSubscriptionMiddleware::class ] );
}

$resource     = $dashboard->resources()->get( 'subscription' );
$subscription = $resource ? $resource->record() : null;
if ( ! $subscription ) {
	return '';
}

$error = is_wp_error( $subscription ) ? $subscription->get_error_message() : '';
if ( $error ) {
	return 'file:./view.php';
}

// The switch flow's choices ride along so the confirm screen comes back as it was.
$carried = [];
foreach ( [ 'price_id', 'variant', 'ad_hoc_amount', 'quantity', 'coupon', 'live_mode' ] as $key ) {
	$value = sanitize_text_field( wp_unslash( $_GET[ $key ] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( '' !== $value ) {
		$carried[ $key ] = $value;
	}
}

$route    = [
	'model' => 'subscription',
	'id'    => $subscription->id,
	'nonce' => wp_create_nonce( 'subscription-switch' ),
];
$edit_url = $dashboard->url(
	[
		'model'  => 'subscription',
		'action' => 'edit',
		'id'     => $subscription->id,
	]
);
$back_url = $is_update ? $edit_url : $dashboard->url( $route + $carried + [ 'action' => 'confirm' ] );
$self_url = $dashboard->url( $route + $carried + [ 'action' => $router->action() ] );
$add_url  = $dashboard->url(
	array_filter(
		[
			'model'       => 'payment_method',
			'action'      => 'create',
			'live_mode'   => false === ( $subscription->live_mode ?? null ) ? 'false' : '',
			'success_url' => rawurlencode( $self_url ),
		]
	)
);

$customer_ids = array_values( (array) User::current()->customerIds() );
$query        = [
	'customer_ids' => $customer_ids,
	'reusable'     => true,
	'live_mode'    => (bool) ( $subscription->live_mode ?? true ),
];

$payment_methods = [];
$manual_methods  = [];
if ( $customer_ids && current_user_can( 'read_sc_payment_methods', [ 'customer_ids' => $customer_ids ] ) ) {
	$payment_methods = PaymentMethod::where( $query )->with( [ 'card', 'customer', 'billing_agreement', 'paypal_account', 'payment_instrument', 'bank_account' ] )->get();
	$manual_methods  = ManualPaymentMethod::where( $query )->get();
}
$payment_methods = is_wp_error( $payment_methods ) ? [] : (array) $payment_methods;
$manual_methods  = is_wp_error( $manual_methods ) ? [] : (array) $manual_methods;

$id_of      = fn( $value ) => is_object( $value ) ? ( $value->id ?? '' ) : (string) $value;
$current_id = ! empty( $subscription->manual_payment ) ? $id_of( $subscription->manual_payment_method ?? '' ) : $id_of( $subscription->payment_method ?? '' );

// An archived manual method only stays listed while it is the one in use.
$manual_methods = array_values( array_filter( $manual_methods, fn( $method ) => empty( $method->archived ) || $method->id === $current_id ) );

$title       = ! empty( $attributes['title'] ) ? $attributes['title'] : ( $is_update ? __( 'Update Payment Method', 'surecart' ) : __( 'Select a payment method', 'surecart' ) );
$button_text = ! empty( $attributes['buttonText'] ) ? $attributes['buttonText'] : ( $is_update ? __( 'Update Payment Method', 'surecart' ) : __( 'Update', 'surecart' ) );
$context     = [
	'busy'         => false,
	'error'        => '',
	'genericError' => __( 'Something went wrong. Please try again.', 'surecart' ),
];

$subscription_key = $dashboard->subscriptionKey(
	'surecart/customer-dashboard-plan-change',
	[
		'subscriptionId' => $subscription->id,
		'redirect'       => $back_url,
	]
);

return 'file:./view.php';
