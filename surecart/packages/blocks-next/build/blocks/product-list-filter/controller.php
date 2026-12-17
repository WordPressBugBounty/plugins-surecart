<?php
use SureCart\Models\Blocks\ProductListBlock;

$product_list = new ProductListBlock( $block );
$show_count   = (bool) ( $attributes['showCount'] ?? true );

// "All options": one dropdown per variant option, each labelled with its name.
if ( ProductListBlock::showsAllVariantOptions( $attributes ) ) {
	$filters = array_map(
		fn( $filter ) => $filter + [ 'label' => $filter['name'] ],
		$product_list->getVariantOptionFilters()
	);

	return empty( $filters ) ? '' : 'file:./view.php';
}

$filter_source         = $attributes['source'] ?? '';
$filter_variant_option = $attributes['variantOption'] ?? '';
$taxonomy_slug         = $attributes['taxonomy'] ?? 'sc_collection';

$options = $product_list->getFilterOptions( $filter_source, $taxonomy_slug, $filter_variant_option );

// no filter options.
if ( empty( $options ) ) {
	return '';
}

$is_variant_option = 'variant_option' === $filter_source && '' !== $filter_variant_option;

if ( ! empty( $attributes['label'] ) ) {
	$filter_label = $attributes['label'];
} elseif ( $is_variant_option ) {
	$filter_label = $filter_variant_option;
} else {
	$filter_label = __( 'Filter', 'surecart' );
}

$filters = [
	[
		'name'    => $is_variant_option ? $filter_variant_option : ( get_taxonomy( $taxonomy_slug )->label ?? '' ),
		'label'   => $filter_label,
		'options' => $options,
	],
];

// return the view.
return 'file:./view.php';
