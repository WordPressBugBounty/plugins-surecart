<div
	<?php
	echo get_block_wrapper_attributes(
		[
			'class'      => 'sc-price-filter',
			'role'       => 'group',
			'aria-label' => wp_strip_all_tags( $label ),
		]
	);
	?>
	data-wp-interactive='{ "namespace": "surecart/product-list" }'
>
	<?php if ( $attributes['showLabel'] ?? true ) : ?>
		<span class="sc-price-filter__label" aria-hidden="true"><?php echo wp_kses_post( $label ); ?></span>
	<?php endif; ?>

	<form
		class="sc-price-filter__form"
		method="get"
		data-wp-on--submit="actions.submitFilterForm"
		<?php echo $has_apply ? '' : 'data-sc-auto-apply'; ?>
	>
		<?php foreach ( $form_fields as $form_field ) : ?>
			<input type="hidden" name="<?php echo \SureCart::block()->escapeShortcodeBrackets( esc_attr( $form_field['name'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr'd. ?>" value="<?php echo \SureCart::block()->escapeShortcodeBrackets( esc_attr( $form_field['value'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr'd. ?>" />
		<?php endforeach; ?>

		<?php if ( ! $has_fields ) : ?>
			<?php foreach ( $price_keys as $bound => $price_key ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $price_key ); ?>" value="<?php echo esc_attr( \SureCart::priceFilter()->inputValue( $price_args[ $bound ] ) ); ?>" data-sc-price-field="<?php echo esc_attr( $bound ); ?>" />
			<?php endforeach; ?>
		<?php endif; ?>

		<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered inner blocks. ?>

		<?php if ( ! $has_apply ) : ?>
			<button type="submit" class="sc-screen-reader-text" tabindex="-1" aria-hidden="true"><?php esc_html_e( 'Apply', 'surecart' ); ?></button>
		<?php endif; ?>
	</form>
</div>
