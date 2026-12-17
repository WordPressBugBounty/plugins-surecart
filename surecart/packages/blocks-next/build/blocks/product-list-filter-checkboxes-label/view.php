<?php
use SureCart\Models\Blocks\ProductListBlock;

$filter_source         = $block->context['surecart/filter/source'] ?? '';
$filter_variant_option = $block->context['surecart/filter/variantOption'] ?? '';
$filter_key            = ProductListBlock::filterKey( $filter_source, $block->context['taxonomySlug'] ?? '', $filter_variant_option );
$filter_taxonomy       = get_taxonomy( $block->context['taxonomySlug'] ?? '' );

// One label serves every group in "all options" mode, so it can only be the option's name.
if ( ! empty( $block->context['surecart/filter/isAllOptions'] ) ) {
	$label = esc_html( $filter_variant_option );
} elseif ( ! empty( $attributes['label'] ) ) {
	$label = $attributes['label'];
} elseif ( 'variant_option' === $filter_source && '' !== $filter_variant_option ) {
	$label = esc_html( $filter_variant_option );
} elseif ( 'variant_option' !== $filter_source && $filter_taxonomy ) {
	// No saved label (the sidebar template inserts none): name the taxonomy, like the editor preview.
	$label = esc_html( $filter_taxonomy->label );
} else {
	$label = __( 'Filter by', 'surecart' );
}
?>
<span
	<?php
	echo get_block_wrapper_attributes(
		[
			'id' => 'filter-checkboxes-label-' . $filter_key . '-' . $sc_query_id,
		]
	);
	?>
>
	<?php echo wp_kses_post( $label ); ?>
</span>
