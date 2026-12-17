<?php
$key        = $attributes['item'] ?? 'dashboard';
$show_icons = $block->context['surecart/customer-nav/showIcons'] ?? true;

if ( 'separator' === $key ) {
	return 'file:./view.php';
}

if ( 'custom' === $key ) {
	$url  = esc_url( $attributes['url'] ?? '' );
	$item = $url && ! empty( $attributes['label'] ) ? [ 'href' => $url ] : null;
} else {
	// Absent when the store or customer doesn't have it, e.g. Billing without a customer.
	$item = \SureCart::customerDashboard()->navigation()->item( $key );
}

if ( ! $item ) {
	return '';
}

$label = ! empty( $attributes['label'] ) ? $attributes['label'] : ( $item['name'] ?? '' );

return 'file:./view.php';
