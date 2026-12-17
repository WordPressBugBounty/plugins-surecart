<div
	<?php
		echo get_block_wrapper_attributes( array( 'class' => 'sc-choice ' ) );
		echo wp_kses_data( wp_interactivity_data_wp_context( array( 'price' => \SureCart\Support\PublicCatalogData::price( $price ) ) ) );
	?>
	data-wp-on--click="callbacks.setPrice"
	data-wp-class--sc-choice--checked="state.isPriceSelected"
	data-wp-bind--aria-checked="state.isPriceSelected"
	tabindex="0"
	role="radio"
	data-wp-on--keydown="callbacks.setPrice"
>
	<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput ?>
</div>

<?php
// Only a real colour may reach the stylesheet; `border-color:true` removes the border.
$highlight = \SureCart::block()->styles()->color( $attributes['highlight_border'] ?? '' );

if ( '' !== $highlight ) {
	printf(
		'<style class="price-choice-custom-css">div.sc-choice--checked{border-color:%s!important;box-shadow: 0 0 0 1px %s;}</style>',
		esc_attr( $highlight ),
		esc_attr( $highlight )
	);
}
?>
