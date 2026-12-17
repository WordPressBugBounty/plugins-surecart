<?php
use SureCart\Models\Blocks\ProductListBlock;

// no collection id context.
if ( empty( $block->context['surecart/checkbox'] ) ) {
	return;
}

$checkbox = (object) $block->context['surecart/checkbox'];

$show_count      = isset( $checkbox->count ) && (bool) ( $block->context['surecart/filter/showCount'] ?? true );
$accessible_name = ProductListBlock::optionAccessibleName( (array) $checkbox, $show_count );

// return the view.
return 'file:./view.php';
