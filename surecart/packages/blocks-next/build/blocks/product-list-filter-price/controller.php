<?php
use SureCart\Models\Blocks\ProductListBlock;

$params      = ( new ProductListBlock( $block ) )->urlParams();
$price_keys  = $params->getPriceKeys();
$price_args  = $params->getPriceArgs();
$form_fields = $params->getFormFieldsExcept( array_values( $price_keys ) );
$label       = ! empty( $attributes['label'] ) ? $attributes['label'] : __( 'Price', 'surecart' );
$children    = wp_list_pluck( $block->parsed_block['innerBlocks'] ?? [], 'blockName' );

// Inserted without children (code, AI, an old pattern), the filter falls back to the Inputs layout.
if ( empty( $children ) ) {
	$children = [ 'surecart/product-list-filter-price-fields', 'surecart/product-list-filter-price-apply' ];

	foreach ( $children as $child_name ) {
		$content .= ( new WP_Block(
			[
				'blockName'    => $child_name,
				'attrs'        => [],
				'innerBlocks'  => [],
				'innerHTML'    => '',
				'innerContent' => [],
			],
			$block->context
		) )->render();
	}
}

// Without the From and To block, the slider writes into hidden fields the form submits.
$has_fields = in_array( 'surecart/product-list-filter-price-fields', $children, true );

// Slider only, and nothing to slide over: a bare heading would be all that shows.
if ( ! $has_fields && empty( ( new ProductListBlock( $block ) )->getPriceFilter()['scale'] ) ) {
	return '';
}

// Without an Apply button, typed amounts apply on a pause, and a hidden submit keeps Enter working.
$has_apply = in_array( 'surecart/product-list-filter-price-apply', $children, true );

return 'file:./view.php';
