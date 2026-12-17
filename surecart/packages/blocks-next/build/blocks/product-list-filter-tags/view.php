<div
<?php
echo get_block_wrapper_attributes(
	[
		'class'       => $has_filters ? '' : 'is-empty',
		'aria-hidden' => $has_filters ? 'false' : 'true',
	]
);
?>
>
	<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
