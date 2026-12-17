<?php
use SureCart\Models\Blocks\ProductListBlock;

$prices       = \SureCart::priceFilter();
$price_filter = ( new ProductListBlock( $block ) )->getPriceFilter();
$scale        = $price_filter['scale'];

// Enqueued even without a scale: a later router navigation can bring the slider in.
wp_enqueue_script_module( '@surecart/price-range' );

// Hidden until the script runs; the slider is the one part that needs it.
wp_interactivity_state( 'surecart/price-range', [ 'ready' => false ] );

// Nothing to slide over (no prices in the whole list, or all the same): the From and To fields still work.
if ( ! $scale ) {
	return '';
}

$thumbs = [
	'min' => [
		'label' => __( 'Minimum price', 'surecart' ),
		'value' => min( $price_filter['min'] ?? 0, $scale['max'] ),
	],
	'max' => [
		'label' => __( 'Maximum price', 'surecart' ),
		'value' => min( $price_filter['max'] ?? $scale['max'], $scale['max'] ),
	],
];

// number_format, not a float cast: PHP 7.4 prints floats with the locale's decimal comma.
$min_pct       = number_format( $thumbs['min']['value'] / $scale['max'] * 100, 2, '.', '' );
$max_pct       = number_format( $thumbs['max']['value'] / $scale['max'] * 100, 2, '.', '' );
$accent_color  = SureCartBlocks\Util\BlockStyleAttributes::getColorValue( $attributes['accentColor'] ?? '' );
if ( ! preg_match( '/^(#[0-9a-f]{3,8}|var\(--wp--preset--color--[a-z0-9-]+\)|(rgb|hsl)a?\([0-9a-z\s.,%\/]+\))$/i', (string) $accent_color ) ) {
	$accent_color = '';
}
$slider_style  = '--sc-price-min:' . $min_pct . ';--sc-price-max:' . $max_pct . ( $accent_color ? ';--sc-price-accent:' . $accent_color : '' );
$currency_code = strtoupper( $prices->currency() );
$locale        = str_replace( '_', '-', \SureCart\Support\Currency::getCurrencyLocale() );

return 'file:./view.php';
