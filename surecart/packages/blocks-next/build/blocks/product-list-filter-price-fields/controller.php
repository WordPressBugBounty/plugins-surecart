<?php
use SureCart\Models\Blocks\ProductListBlock;

$params     = ( new ProductListBlock( $block ) )->urlParams();
$prices     = \SureCart::priceFilter();
$price_keys = $params->getPriceKeys();
$price_args = $params->getPriceArgs();
$symbol     = $prices->symbol();
$step       = $prices->inputStep();

/* translators: %s: currency code, e.g. USD. Read by screen readers after the From and To labels. */
$currency_hint = sprintf( __( '(%s)', 'surecart' ), strtoupper( $prices->currency() ) );

$fields = [
	'min' => [
		'label'       => ! empty( $attributes['minLabel'] ) ? $attributes['minLabel'] : _x( 'From', 'lowest price in a price range', 'surecart' ),
		'placeholder' => '0',
	],
	'max' => [
		'label'       => ! empty( $attributes['maxLabel'] ) ? $attributes['maxLabel'] : _x( 'To', 'highest price in a price range', 'surecart' ),
		'placeholder' => '',
	],
];

// Typing moves the slider, or applies on a pause when there is no Apply button.
wp_enqueue_script_module( '@surecart/price-range' );

return 'file:./view.php';
