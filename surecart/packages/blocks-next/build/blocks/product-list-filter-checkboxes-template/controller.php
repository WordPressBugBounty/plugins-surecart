<?php
use SureCart\Models\Blocks\ProductListBlock;

$filter_source         = $block->context['surecart/filter/source'] ?? '';
$filter_taxonomy       = $block->context['taxonomySlug'] ?? 'sc_collection';
$filter_variant_option = $block->context['surecart/filter/variantOption'] ?? '';

$options = ( new ProductListBlock( $block ) )->getFilterOptions( $filter_source, $filter_taxonomy, $filter_variant_option );

// no filter options.
if ( empty( $options ) ) {
	return false;
}

$filter_key = ProductListBlock::filterKey( $filter_source, $filter_taxonomy, $filter_variant_option );

// Each checkbox renders as a fresh WP_Block, so the wrapper's setting is handed down explicitly.
$show_count = (bool) ( $block->context['surecart/filter/showCount'] ?? true );

return 'file:./view.php';
