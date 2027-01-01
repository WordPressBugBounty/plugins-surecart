<section <?php echo get_block_wrapper_attributes( [ 'class' => 'sc-customer-plan-payment' ] ); ?>>
	<?php if ( $error ) : ?>
		<div class="sc-alert sc-alert__alert--danger" role="alert"><?php echo esc_html( $error ); ?></div>
	<?php else : ?>
		<header class="sc-customer-list__header">
			<h2 class="sc-customer-list__title"><?php echo wp_kses_post( $title ); ?></h2>
			<a class="sc-customer-list__view-all" href="<?php echo esc_url( $add_url ); ?>"><?php esc_html_e( 'Add New', 'surecart' ); ?></a>
		</header>

		<?php if ( ! $payment_methods && ! $manual_methods ) : ?>
			<p class="sc-customer-list__empty"><?php esc_html_e( 'You have no saved payment methods.', 'surecart' ); ?></p>
			<a class="sc-button sc-button--outline sc-button--primary sc-button--medium sc-button--has-label sc-button-reset" href="<?php echo esc_url( $back_url ); ?>"><span class="sc-button__label"><?php esc_html_e( 'Go Back', 'surecart' ); ?></span></a>
		<?php else : ?>
			<form
				class="sc-customer-form sc-customer-card"
				data-wp-interactive='{ "namespace": "surecart/customer-dashboard-plan-change" }'
				<?php echo wp_kses_data( wp_interactivity_data_wp_context( $context ) ); ?>
				data-sc:key="<?php echo esc_attr( $subscription_key ); ?>"
				data-wp-on--submit="actions.savePaymentMethod"
			>
				<div class="sc-choices" data-sc:fields="<?php echo esc_attr( $subscription_key ); ?>" role="radiogroup" aria-label="<?php echo esc_attr( wp_strip_all_tags( $title ) ); ?>">
					<?php foreach ( $payment_methods as $method ) : ?>
						<label class="sc-choice">
							<span class="sc-choice__content">
								<span class="sc-form-check">
									<input class="sc-check-input" type="radio" name="payment_method" value="<?php echo esc_attr( $method->id ); ?>" data-manual="false" <?php checked( $method->id, $current_id ); ?> required />
								</span>
								<?php \SureCart::render( 'customer-dashboard/payment-method', [ 'payment_method' => $method ] ); ?>
								<?php if ( ! empty( $method->card->exp_month ) ) : ?>
									<?php /* translators: 1: expiry month, 2: expiry year */ ?>
									<span class="sc-customer-plan-change__muted"><?php echo esc_html( sprintf( __( 'Exp. %1$s/%2$s', 'surecart' ), $method->card->exp_month, $method->card->exp_year ?? '' ) ); ?></span>
								<?php endif; ?>
								<?php if ( empty( $method->live_mode ) ) : ?>
									<span class="sc-tag sc-tag--warning"><?php esc_html_e( 'Test', 'surecart' ); ?></span>
								<?php endif; ?>
								<?php if ( $method->id === $current_id ) : ?>
									<span class="sc-tag sc-tag--info"><?php esc_html_e( 'Current Payment Method', 'surecart' ); ?></span>
								<?php endif; ?>
							</span>
						</label>
					<?php endforeach; ?>

					<?php foreach ( $manual_methods as $method ) : ?>
						<label class="sc-choice">
							<span class="sc-choice__content">
								<span class="sc-form-check">
									<input class="sc-check-input" type="radio" name="payment_method" value="<?php echo esc_attr( $method->id ); ?>" data-manual="true" <?php checked( $method->id, $current_id ); ?> required />
								</span>
								<span class="sc-customer-plan-switch__text">
									<strong><?php echo esc_html( $method->name ?? '' ); ?></strong>
									<?php if ( ! empty( $method->description ) ) : ?>
										<span class="sc-customer-plan-change__muted"><?php echo wp_kses_post( $method->description ); ?></span>
									<?php endif; ?>
								</span>
								<?php if ( $method->id === $current_id ) : ?>
									<span class="sc-tag sc-tag--info"><?php esc_html_e( 'Current Payment Method', 'surecart' ); ?></span>
								<?php endif; ?>
							</span>
						</label>
					<?php endforeach; ?>
				</div>

				<p class="sc-customer-action__error" role="alert" data-wp-text="context.error" data-wp-bind--hidden="!context.error" hidden></p>

				<div class="sc-customer-plan-change__buttons">
					<button type="submit" class="sc-button sc-button--standard sc-button--primary sc-button--medium sc-button--has-label sc-button-reset" data-wp-bind--aria-disabled="context.busy" data-wp-class--sc-button--busy="context.busy"><span class="sc-spinner" aria-hidden="true"></span><span class="sc-button__label"><?php echo wp_kses( $button_text, [ 'strong' => [], 'em' => [] ] ); ?></span></button>
					<a class="sc-button sc-button--outline sc-button--primary sc-button--medium sc-button--has-label sc-button-reset" href="<?php echo esc_url( $back_url ); ?>"><span class="sc-button__label"><?php esc_html_e( 'Go Back', 'surecart' ); ?></span></a>
				</div>
			</form>
		<?php endif; ?>
	<?php endif; ?>
</section>
