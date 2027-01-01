<?php
use SureCart\CustomerDashboard\Router;
use SureCart\Models\ManualPaymentMethod;
use SureCart\Models\Price;
use SureCart\Models\Product;
use SureCart\Models\Subscription;
use SureCart\Support\Currency;
use SureCartBlocks\Controllers\Middleware\SubscriptionPermissionsControllerMiddleware;
use SureCartBlocks\Controllers\Middleware\UpdateSubscriptionMiddleware;
use SureCartBlocks\Controllers\SubscriptionController;

$dashboard = \SureCart::customerDashboard();
$router    = $dashboard->router();

if ( 'subscription' !== $router->model() || '' === $router->id() ) {
	return '';
}

// Same checks as classic: edit permission (dies if missing) and saving a method after an off-site setup.
$dashboard->runMiddleware( [ SubscriptionPermissionsControllerMiddleware::class, UpdateSubscriptionMiddleware::class ] );

$resource     = $dashboard->resources()->get( 'subscription' );
$subscription = $resource ? $resource->record() : null;
if ( ! $subscription ) {
	return '';
}

$error    = is_wp_error( $subscription ) ? $subscription->get_error_message() : '';
$param    = fn( $name ) => sanitize_text_field( wp_unslash( $_GET[ $name ] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$price_id = Router::sanitizeId( $param( 'price_id' ) );
$price    = ! $error && $price_id ? Price::with( [ 'product' ] )->find( $price_id ) : null;

if ( ! $error && ( ! $price || is_wp_error( $price ) ) ) {
	$error = is_wp_error( $price ) ? $price->get_error_message() : __( 'Not found.', 'surecart' );
}

if ( $error ) {
	return 'file:./view.php';
}

$currency = $price->currency ?? \SureCart::account()->currency;
$variant  = Router::sanitizeId( $param( 'variant' ) );
$ad_hoc   = (int) $param( 'ad_hoc_amount' );
$amount   = $param( 'amount' );
$quantity = max( 1, (int) $param( 'quantity' ) );
$coupon   = $param( 'coupon' );
$edit_url = $dashboard->url(
	[
		'model'  => 'subscription',
		'action' => 'edit',
		'id'     => $subscription->id,
	]
);

// The amount step submits a decimal; the API and the classic URLs carry minor units.
if ( ! $ad_hoc && '' !== $amount && is_numeric( $amount ) ) {
	$ad_hoc = (int) round( Currency::isZeroDecimal( $currency ) ? (float) $amount : (float) $amount * 100 );
}

$step = 'confirm';
if ( ! empty( $subscription->variant_options ) && ( 'confirm_variation' === $router->action() || '' === $variant ) ) {
	$step = 'variant';
} elseif ( ! empty( $price->ad_hoc ) && ( 'confirm_amount' === $router->action() || ! $ad_hoc ) ) {
	$step = 'amount';
}

$args = array_filter(
	[
		'model'         => 'subscription',
		'action'        => 'confirm',
		'id'            => $subscription->id,
		'price_id'      => $price->id,
		'nonce'         => wp_create_nonce( 'subscription-switch' ),
		'live_mode'     => false === ( $subscription->live_mode ?? null ) ? 'false' : '',
		'variant'       => $variant,
		'ad_hoc_amount' => $ad_hoc ? $ad_hoc : '',
		'quantity'      => $quantity > 1 ? $quantity : '',
		'coupon'        => $coupon,
	]
);

// GET forms drop their action's query string, so every form carries the step's args as hidden fields.
$fields_for = function ( array $except = [] ) use ( $dashboard, $args ) {
	$url = $dashboard->url( array_diff_key( $args, array_flip( $except ) ) );
	wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $fields );
	return $fields;
};
$form_action = strtok( $dashboard->url(), '?' );

// Classic renders the add-card form inline here; we link to the add screen instead.
if ( empty( $subscription->payment_method ) && empty( $subscription->manual_payment_method ) ) {
	$manual = ManualPaymentMethod::where(
		[
			'archived' => false,
			'reusable' => true,
		]
	)->get();

	if ( empty( $manual ) || is_wp_error( $manual ) ) {
		$add_payment_method_url = $dashboard->url(
			array_filter(
				[
					'model'       => 'payment_method',
					'action'      => 'create',
					'live_mode'   => $args['live_mode'] ?? '',
					'success_url' => rawurlencode( $dashboard->url( $args ) ),
				]
			)
		);
		return 'file:./view.php';
	}
}

if ( 'variant' === $step ) {
	$product_id = is_object( $price->product ?? null ) ? $price->product->id : ( $price->product ?? '' );
	$product    = Product::with( [ 'variants', 'variant_options' ] )->find( $product_id );
	$variants   = is_wp_error( $product ) ? [] : (array) ( $product->variants->data ?? [] );
	$current    = $variant ? $variant : ( is_object( $subscription->variant ?? null ) ? $subscription->variant->id : ( $subscription->variant ?? '' ) );

	return 'file:./view.php';
}

if ( 'amount' === $step ) {
	$zero_decimal = Currency::isZeroDecimal( $currency );
	$to_major     = fn( $minor ) => '' === (string) $minor || null === $minor ? '' : Currency::maybeConvertAmount( (int) $minor, $currency );
	$min          = $to_major( $price->ad_hoc_min_amount ?? '' );
	$max          = $to_major( $price->ad_hoc_max_amount ?? '' );
	$value        = $ad_hoc ? $to_major( $ad_hoc ) : '';
	$interval     = ! empty( $price->recurring_interval ) ? \SureCart\CustomerDashboard\Markup::interval( $price ) : '';

	return 'file:./view.php';
}

$preview_args = array_filter(
	[
		'id'            => $subscription->id,
		'price'         => $price->id,
		'variant'       => $variant,
		'quantity'      => $quantity,
		'ad_hoc_amount' => $ad_hoc,
	]
);
$expand       = [
	'period.checkout',
	'checkout.line_items',
	'checkout.checkout_fees',
	'checkout.shipping_fees',
	'line_item.price',
	'line_item.fees',
	'price.product',
	'checkout.payment_method',
	'checkout.manual_payment_method',
	'checkout.discount',
	'discount.promotion',
	'discount.coupon',
	'payment_method.card',
	'payment_method.payment_instrument',
	'payment_method.paypal_account',
	'payment_method.bank_account',
];
$coupon_error = '';
$period       = Subscription::with( $expand )->upcomingPeriod( $preview_args + ( $coupon ? [ 'discount' => [ 'promotion_code' => $coupon ] ] : [] ) );

// A bad code must not hide the preview: show it without the coupon and say why.
if ( is_wp_error( $period ) && $coupon ) {
	$coupon_error = $period->get_error_message();
	$coupon       = '';
	$period       = Subscription::with( $expand )->upcomingPeriod( $preview_args );
}

if ( is_wp_error( $period ) || empty( $period->checkout ) ) {
	$error = is_wp_error( $period ) ? $period->get_error_message() : __( 'Something went wrong.', 'surecart' );
	return 'file:./view.php';
}

$checkout         = $period->checkout;
$immediate        = (int) ( $period->start_at ?? 0 ) < time();
$quantity_enabled = ! $ad_hoc && ! empty( \SureCart::account()->customer_portal_protocol->subscription_quantity_updates_enabled );
$terms            = ( new SubscriptionController() )->getTermsText();
$payment_url      = $dashboard->url( array_merge( $args, [ 'action' => 'payment' ] ) );
$remove_coupon    = $dashboard->url( array_diff_key( $args, [ 'coupon' => true ] ) );
$plan_name        = trim( ( $price->product->name ?? '' ) . ( ! empty( $price->name ) ? ' — ' . $price->name : '' ) );
$confirm_text     = ! empty( $attributes['confirmText'] ) ? $attributes['confirmText'] : __( 'Confirm', 'surecart' );
$request          = [
	'path'     => 'surecart/v1/subscriptions/' . $subscription->id,
	'method'   => 'PATCH',
	'data'     => array_filter(
		[
			'price'         => $price->id,
			'quantity'      => $quantity,
			'variant'       => $variant,
			'ad_hoc_amount' => $ad_hoc,
			'discount'      => $coupon ? [ 'promotion_code' => $coupon ] : null,
		]
	),
	'redirect' => $edit_url,
];
$request_key      = $dashboard->requestKey( $request );

// The quantity and coupon forms reload this screen from here, not from their `action`, which markup can set.
wp_interactivity_state( 'surecart/customer-dashboard-plan-change', [ 'formUrl' => $form_action ] );

return 'file:./view.php';
