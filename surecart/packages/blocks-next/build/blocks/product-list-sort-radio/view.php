<a
	<?php echo get_block_wrapper_attributes(
		[
			'aria-label'   => esc_html( $radio->label ),
			'aria-checked' => $radio->checked ? 'true' : 'false',
			'class'        => 'sc-form-check',
		]
	); ?>
	href="<?php echo esc_url( $radio->href ); ?>"
	rel="nofollow"
	data-wp-on--click="surecart/product-list::actions.navigate"
	data-wp-on--mouseenter="surecart/product-list::actions.prefetch"
	role="radio"
>
	<input tabindex="-1" class="sc-check-input" type="radio" <?php checked( $radio->checked ); ?> />
	<label><?php echo esc_html( $radio->label ); ?></label>
</a>

