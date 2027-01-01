<div
	<?php echo get_block_wrapper_attributes( [ 'class' => 'wp-block-button sc-customer-action' ] ); ?>
	<?php if ( ! $href ) : ?>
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
	<?php endif; ?>
>
	<?php if ( $href ) : ?>
		<a class="<?php echo esc_attr( $button_class ); ?>" href="<?php echo esc_url( $href ); ?>"<?php echo ! empty( $definition['target'] ) ? ' target="' . esc_attr( $definition['target'] ) . '" rel="noopener"' : ''; ?>><span class="sc-button__label"><?php echo wp_kses( $label, [ 'strong' => [], 'em' => [] ] ); ?><?php if ( $title ) : ?><span class="sc-screen-reader-text"> <?php echo esc_html( $title ); ?></span><?php endif; ?></span></a>
	<?php else : ?>
		<button
			type="button"
			class="<?php echo esc_attr( $button_class ); ?>"
			<?php if ( $confirm ) : ?>
				data-wp-on--click="actions.openConfirm"
			<?php else : ?>
				data-wp-on--click="actions.request"
				data-sc:key="<?php echo esc_attr( $request_key ); ?>"
			<?php endif; ?>
			data-wp-bind--aria-disabled="context.busy"
			data-wp-class--sc-button--busy="context.busy"
		><span class="sc-spinner" aria-hidden="true"></span><span class="sc-button__label"><?php echo wp_kses( $label, [ 'strong' => [], 'em' => [] ] ); ?><?php if ( $title ) : ?><span class="sc-screen-reader-text"> <?php echo esc_html( $title ); ?></span><?php endif; ?></span></button>
		<?php if ( ! $confirm ) : ?>
			<p class="sc-customer-action__error" role="alert" data-wp-text="context.error" data-wp-bind--hidden="!context.error" hidden></p>
		<?php endif; ?>

		<?php if ( $confirm ) : ?>
			<dialog class="sc-dialog sc-customer-action__dialog" aria-labelledby="<?php echo esc_attr( $dialog ); ?>" data-sc:fields="<?php echo esc_attr( $request_key ); ?>">
				<p id="<?php echo esc_attr( $dialog ); ?>"><?php echo esc_html( $confirm ); ?></p>
				<?php if ( ! empty( $definition['confirm_toggle']['name'] ) ) : ?>
					<label class="sc-customer-action__toggle">
						<input type="checkbox" name="<?php echo esc_attr( $definition['confirm_toggle']['name'] ); ?>" />
						<span>
							<?php echo esc_html( $definition['confirm_toggle']['label'] ?? '' ); ?>
							<?php if ( ! empty( $definition['confirm_toggle']['description'] ) ) : ?>
								<small><?php echo esc_html( $definition['confirm_toggle']['description'] ); ?></small>
							<?php endif; ?>
						</span>
					</label>
				<?php endif; ?>
				<p class="sc-customer-action__error" role="alert" data-wp-text="context.error" data-wp-bind--hidden="!context.error" hidden></p>
				<div class="sc-customer-action__dialog-buttons wp-block-buttons">
					<button type="button" class="sc-button sc-button--standard sc-button--default sc-button--medium sc-button--has-label sc-button-reset" data-wp-on--click="actions.closeConfirm"><span class="sc-button__label"><?php esc_html_e( 'Cancel', 'surecart' ); ?></span></button>
					<button type="button" class="sc-button sc-button--standard sc-button--primary sc-button--medium sc-button--has-label sc-button-reset" data-wp-on--click="actions.request" data-sc:key="<?php echo esc_attr( $request_key ); ?>" data-wp-bind--aria-disabled="context.busy" data-wp-class--sc-button--busy="context.busy"><span class="sc-spinner" aria-hidden="true"></span><span class="sc-button__label"><?php echo wp_kses( $label, [ 'strong' => [], 'em' => [] ] ); ?></span></button>
				</div>
			</dialog>
		<?php endif; ?>
	<?php endif; ?>
</div>
