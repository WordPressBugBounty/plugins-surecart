<div
	<?php echo get_block_wrapper_attributes( [ 'class' => 'sc-alert sc-alert__alert--primary sc-customer-password-nag' ] ); ?>
	data-wp-interactive='{ "namespace": "surecart/customer-dashboard" }'
	<?php
	echo wp_kses_data(
		wp_interactivity_data_wp_context(
			[
				'busy'  => false,
				'error' => '',
			]
		)
	);
	?>
	role="region"
	aria-labelledby="<?php echo esc_attr( $title_id ); ?>"
>
	<div class="sc-alert__text">
		<strong id="<?php echo esc_attr( $title_id ); ?>" class="sc-customer-password-nag__title"><?php echo wp_kses( $title, [ 'strong' => [], 'em' => [] ] ); ?></strong>
		<p><?php esc_html_e( 'You have not yet set a password. Please set a password for your account.', 'surecart' ); ?></p>
		<p class="sc-customer-action__error" role="alert" data-wp-text="context.error" data-wp-bind--hidden="!context.error" hidden></p>

		<div class="sc-customer-password-nag__actions">
		<details class="sc-customer-password-nag__set">
			<summary class="sc-button sc-button--standard sc-button--primary sc-button--small sc-button--has-label sc-button-reset"><span class="sc-button__label"><?php esc_html_e( 'Set A Password', 'surecart' ); ?></span></summary>
			<form
				class="sc-customer-form"
				<?php
				echo wp_kses_data(
					wp_interactivity_data_wp_context(
						// Own busy/error state, so a failed save isn't announced twice.
						[
							'busy'  => false,
							'error' => '',
						]
					)
				);
				?>
				data-sc:key="<?php echo esc_attr( $set_key ); ?>"
				data-sc:fields="<?php echo esc_attr( $set_key ); ?>"
				data-wp-on--submit="actions.submit"
			>
				<?php \SureCart::render( 'customer-dashboard/password-fields' ); ?>
				<?php \SureCart::render( 'customer-dashboard/form-status', [ 'label' => __( 'Set Password', 'surecart' ) ] ); ?>
			</form>
		</details>

		<button type="button" class="sc-customer-password-nag__dismiss" data-wp-on--click="actions.request" data-sc:key="<?php echo esc_attr( $dismiss_key ); ?>" data-wp-bind--aria-disabled="context.busy"><?php esc_html_e( 'Dismiss', 'surecart' ); ?></button>
		</div>
	</div>
</div>
