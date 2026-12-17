<div
<?php echo get_block_wrapper_attributes( array( 'class' => 'sc-pill-option__button' ) ); ?>
<?php
echo wp_kses_data(
	wp_interactivity_data_wp_context(
		array(
			'option_value'      => $option_value,
			'option_name'       => $option_name,
			'option_name_slug'  => sanitize_title( $option_name ),
			'option_value_slug' => sanitize_title( $option_value ),
		)
	)
);
?>
data-wp-on--click="callbacks.setOption"
data-wp-class--sc-pill-option__button--selected="state.isOptionSelected"
data-wp-class--sc-pill-option__button--disabled="state.isOptionUnavailable"
data-wp-bind--aria-checked="state.isOptionSelected"
data-wp-bind--aria-disabled="state.isOptionUnavailable"
role="radio"
tabindex="0"
data-wp-on--keydown="callbacks.setOption"
>
	<span class="sc-screen-reader-text">
		<?php
		printf(
			// translators: %s is the name of the variant option.
			esc_html__( 'Select %s', 'surecart' ),
			esc_html( $option_name )
		);
		?>
	</span>
	<?php
	// The screen-reader label stays outside the slot so an image-only pill still announces itself.
	echo \SureCart::block()->slot( $content, esc_html( $option_value ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	?>
</div>
