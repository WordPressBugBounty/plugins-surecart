<?php if ( empty( $filter_names ) ) : ?>
<div <?php echo get_block_wrapper_attributes(); ?>>
	<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
	<?php
else :
	foreach ( $filter_names as $filter_name ) :
		// Render this block again as a one-option filter, so each group gets the layout and
		// spacing supports WordPress only applies to the first element a block outputs.
		$option_block                           = $block->parsed_block;
		$option_block['attrs']['variantOption'] = $filter_name;

		echo ( new WP_Block( $option_block, array_merge( $block->context, [ 'surecart/filter/isAllOptions' => true ] ) ) )->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	endforeach;
endif;
