<?php
if ( empty( $block->parsed_block['innerBlocks'] ) || empty( $block->parsed_block['innerBlocks'][0] ) ) {
	return;
}

if ( 'surecart/product-list-filter-tag' === $block->parsed_block['innerBlocks'][0]['blockName'] ) {
	echo \SureCart::block()->productListFilterTagsMigration()->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	return;
}

$has_filters = \SureCart::block()->urlParams( 'products' )->hasActiveFilters();

return 'file:/view.php';
