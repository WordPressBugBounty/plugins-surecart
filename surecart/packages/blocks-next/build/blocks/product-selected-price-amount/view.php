<span <?php echo get_block_wrapper_attributes(); ?>
	data-wp-interactive='{ "namespace": "surecart/product-page" }'>
	<span class="sc-screen-reader-text" data-wp-bind--aria-hidden="!context.selectedPrice.scratch_display_amount">
		<?php esc_html_e( 'Now', 'surecart' ); ?>
	</span>
	<span data-wp-text="state.selectedDisplayAmount"></span>
</span>
