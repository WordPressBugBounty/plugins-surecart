<?php
$wrapper_attrs = get_block_wrapper_attributes( array( 'class' => 'sc-order-bump__description' ) );
?>
<div
	<?php echo $wrapper_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by get_block_wrapper_attributes(). ?>
	data-wp-bind--hidden="!state.bumpRenderedDescription"
	hidden
>
	<span data-wp-watch="callbacks.renderBumpDescription"></span>
</div>
