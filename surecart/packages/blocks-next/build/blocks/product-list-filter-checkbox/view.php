<a
	<?php echo get_block_wrapper_attributes(
		[
			'aria-label'   => $accessible_name,
			'aria-checked' => $checkbox->checked ? 'true' : 'false',
			'class'        => 'sc-form-check',
		]
	); ?>
	href="<?php echo esc_url( $checkbox->href ); ?>"
	rel="nofollow"
	data-wp-on--click="surecart/product-list::actions.navigate"
	data-wp-on--mouseenter="surecart/product-list::actions.prefetch"
	role="checkbox"
>
	<input tabindex="-1" class="sc-check-input" type="checkbox" <?php checked( $checkbox->checked ); ?> />
	<label>
		<?php echo esc_html( $checkbox->label ); ?>
		<?php if ( $show_count ) : ?>
			<span class="sc-form-check__count" aria-hidden="true">
				<?php
				/* translators: %s: number of products. */
				echo esc_html( sprintf( __( '(%s)', 'surecart' ), number_format_i18n( (int) $checkbox->count ) ) );
				?>
			</span>
		<?php endif; ?>
	</label>
</a>
