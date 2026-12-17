<?php

use SureCart\Models\Blocks\ProductListBlock;

$product_list = new ProductListBlock( $block );

// "All options": the label and list render once per option, each as its own group.
if ( ProductListBlock::showsAllVariantOptions( $attributes ) ) {
	$filter_names = array_column( $product_list->getVariantOptionFilters(), 'name' );

	return empty( $filter_names ) ? false : 'file:./view.php';
}

$options = $product_list->getFilterOptions(
	$attributes['source'] ?? '',
	$attributes['taxonomy'] ?? 'sc_collection',
	$attributes['variantOption'] ?? ''
);

// no filter options.
if ( empty( $options ) ) {
	return false;
}

return 'file:./view.php';
