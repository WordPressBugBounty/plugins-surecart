<?php
use SureCart\Models\Product;

$dashboard    = \SureCart::customerDashboard();
$resource     = $dashboard->resources()->get( 'subscription' );
$subscription = $resource ? $resource->record() : null;

if ( ! $subscription || is_wp_error( $subscription ) || ! $subscription->canBeSwitched() ) {
	return '';
}

$title   = ! empty( $attributes['title'] ) ? $attributes['title'] : __( 'Update Plan', 'surecart' );
$notice  = '';
$filters = [];

if ( ! empty( $subscription->finite ) ) {
	$notice = __( 'To make changes to your payment plan, please contact us.', 'surecart' );
	return 'file:./view.php';
}

// The plan's own product plus every product of its group, as the classic switcher.
$product_id = is_object( $subscription->price->product ?? null ) ? $subscription->price->product->id : ( $subscription->price->product ?? '' );
$product    = $product_id ? Product::with( [ 'prices', 'product_group' ] )->find( $product_id ) : null;
$products   = $product && ! is_wp_error( $product ) ? [ $product ] : [];
$group      = $product && ! is_wp_error( $product ) ? ( $product->product_group ?? null ) : null;

if ( is_object( $group ) && ! empty( $group->id ) && empty( $group->archived ) ) {
	$grouped  = Product::where( [ 'product_group_ids' => [ $group->id ] ] )->with( [ 'prices' ] )->get();
	$products = array_merge( $products, is_wp_error( $grouped ) ? [] : (array) $grouped );
}

$names  = [];
$prices = [];
foreach ( $products as $item ) {
	foreach ( (array) ( $item->prices->data ?? [] ) as $price ) {
		$names[ $price->id ] = $item->name ?? '';
		$prices[ $price->id ] = $price;
	}
}

$prices = array_values(
	array_filter(
		$prices,
		fn( $price ) => empty( $price->archived ) && ! empty( $price->portal_subscription_update_enabled ) && ( $price->currency ?? '' ) === ( $subscription->currency ?? '' )
	)
);
usort( $prices, fn( $a, $b ) => (int) ( $a->amount ?? 0 ) <=> (int) ( $b->amount ?? 0 ) );

$current_price_id = is_object( $subscription->price ?? null ) ? $subscription->price->id : ( $subscription->price ?? '' );
$has_variants     = ! empty( $subscription->variant_options );

// Nothing to switch to.
if ( ! $prices || count( $prices ) < 2 && empty( $prices[0]->ad_hoc ) && ! $has_variants ) {
	return '';
}

$interval_of = function ( $price ) {
	if ( ! empty( $price->recurring_period_count ) ) {
		return 'split';
	}
	return empty( $price->recurring_interval ) || 'never' === $price->recurring_interval ? 'never' : $price->recurring_interval;
};

$filter_labels = [
	'month' => __( 'Monthly', 'surecart' ),
	'week'  => __( 'Weekly', 'surecart' ),
	'year'  => __( 'Yearly', 'surecart' ),
	'never' => __( 'Lifetime', 'surecart' ),
	'split' => __( 'Payment Plan', 'surecart' ),
];
$available     = array_values( array_intersect( array_keys( $filter_labels ), array_unique( array_map( $interval_of, $prices ) ) ) );
$filters       = count( $prices ) > (int) ( $attributes['filterAbove'] ?? 4 ) && count( $available ) > 1 ? $available : [];

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$filter = sanitize_key( wp_unslash( $_GET['sc-interval'] ?? '' ) );
if ( $filters && ! in_array( $filter, $filters, true ) ) {
	$current = array_values( array_filter( $prices, fn( $price ) => $price->id === $current_price_id ) );
	$filter  = $current ? $interval_of( $current[0] ) : $filters[0];
	$filter  = in_array( $filter, $filters, true ) ? $filter : $filters[0];
}

$visible = $filters ? array_values( array_filter( $prices, fn( $price ) => $interval_of( $price ) === $filter ) ) : $prices;

$describe = function ( $price ) {
	$interval = ! empty( $price->recurring_interval ) ? \SureCart\CustomerDashboard\Markup::interval( $price ) : __( 'once', 'surecart' );
	return ! empty( $price->ad_hoc ) ? __( 'Custom amount', 'surecart' ) . ' ' . $interval : $price->display_amount . ' ' . $interval;
};

// The confirm screen decides whether a variant or amount step comes first.
$form_args = [
	'model'  => 'subscription',
	'action' => 'confirm',
	'id'     => $subscription->id,
	'nonce'  => wp_create_nonce( 'subscription-switch' ),
];
if ( isset( $subscription->live_mode ) && false === $subscription->live_mode ) {
	$form_args['live_mode'] = 'false';
}
// A GET form drops its action's query string, so it travels as hidden fields (plain permalinks keep their page id).
$form_url = $dashboard->url( $form_args );
wp_parse_str( (string) wp_parse_url( $form_url, PHP_URL_QUERY ), $form_fields );
$form_action = strtok( $form_url, '?' );

$button_text = $attributes['buttonText'] ?? '';
// Without a custom label, it follows the checked plan like the classic switcher.
$has_options   = ! empty( $subscription->variant_options );
$choice_kind   = static function ( $price ) use ( $current_price_id, $has_options ) {
	if ( $price->id === $current_price_id ) {
		return 'current';
	}
	return ! $has_options && ! empty( $price->ad_hoc ) ? 'amount' : 'other';
};
$current_price = array_values( array_filter( $visible, fn( $price ) => $price->id === $current_price_id ) )[0] ?? null;
$button_labels = [
	'current' => $has_options ? __( 'Update Options', 'surecart' ) : ( ! empty( $current_price->ad_hoc ) ? __( 'Update Amount', 'surecart' ) : __( 'Next', 'surecart' ) ),
	'amount'  => __( 'Choose Amount', 'surecart' ),
	'other'   => $has_options ? __( 'Choose Options', 'surecart' ) : __( 'Next', 'surecart' ),
];

return 'file:./view.php';
