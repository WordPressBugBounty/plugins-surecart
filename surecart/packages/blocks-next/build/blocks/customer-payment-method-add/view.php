<?php
use SureCart\CustomerDashboard\Markup;

$sc_icon = static fn( $name ) => wp_kses( \SureCart::svg()->get( $name, [ 'class' => 'sc-customer-payment-method-add__icon', 'aria-hidden' => 'true' ] ), sc_allowed_svg_html() );
?>
<?php if ( $add_url ) : ?>
	<div <?php echo get_block_wrapper_attributes( [ 'class' => 'wp-block-button sc-customer-payment-method-add-link' ] ); ?>>
		<a class="sc-button sc-button--standard sc-button--primary sc-button--medium sc-button--has-label sc-button-reset" href="<?php echo esc_url( $add_url ); ?>"><span class="sc-button__label"><?php echo wp_kses( $label, [ 'strong' => [], 'em' => [] ] ); ?></span></a>
	</div>
	<?php return; ?>
<?php endif; ?>

<div
	<?php echo get_block_wrapper_attributes( [ 'class' => 'sc-customer-payment-method-add' ] ); ?>
	<?php if ( ! $notice ) : ?>
		data-wp-interactive='{ "namespace": "surecart/customer-payment-method" }'
		<?php echo wp_kses_data( wp_interactivity_data_wp_context( $context ) ); ?>
	<?php endif; ?>
>
	<?php if ( ! empty( $attributes['showTitle'] ) ) : ?>
		<div class="sc-customer-payment-method-add__header">
			<h2 class="sc-customer-payment-method-add__title"><?php echo wp_kses( $label, [ 'strong' => [], 'em' => [] ] ); ?></h2>
			<?php echo ! $live_mode ? Markup::badge( __( 'Test Mode', 'surecart' ), 'warning' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>
	<?php endif; ?>

	<?php if ( $notice ) : ?>
		<div class="sc-alert sc-alert__alert--info" role="status">
			<div class="sc-alert__text">
				<?php echo esc_html( $notice ); ?>
				<?php if ( $switch ) : ?>
					<a href="<?php echo esc_url( $switch[0] ); ?>"><?php echo esc_html( $switch[1] ); ?></a>
				<?php endif; ?>
			</div>
		</div>
	<?php else : ?>
		<div class="sc-alert sc-alert__alert--danger" role="alert" data-wp-bind--hidden="!context.error" hidden>
			<div class="sc-alert__text" data-wp-text="context.error"></div>
		</div>

		<?php if ( $methods ) : ?>
			<form class="sc-customer-payment-method-add__form" data-wp-on--submit="actions.submitMollie">
				<?php foreach ( $methods as $index => $method ) : ?>
					<label class="sc-customer-payment-method-add__option sc-form-check">
						<input class="sc-check-input" type="radio" name="sc-mollie-method" value="<?php echo esc_attr( $method->id ?? '' ); ?>" data-wp-on--change="actions.selectMethod" <?php checked( 0, $index ); ?> />
						<?php if ( ! empty( $method->image ) ) : ?>
							<img src="<?php echo esc_url( $method->image ); ?>" alt="" width="32" />
						<?php endif; ?>
						<span><?php echo esc_html( $method->description ?? '' ); ?></span>
					</label>
				<?php endforeach; ?>
				<p class="sc-customer-payment-method-add__note"><?php esc_html_e( 'Another step will appear after submitting your order to add this payment method.', 'surecart' ); ?></p>
				<button type="submit" class="sc-button sc-button--standard sc-button--primary sc-button--medium sc-button--has-label sc-button-reset" data-wp-bind--aria-disabled="context.busy" data-wp-class--sc-button--busy="context.busy"><span class="sc-spinner" aria-hidden="true"></span><span class="sc-button__label"><?php echo wp_kses( $label, [ 'strong' => [], 'em' => [] ] ); ?></span></button>
			</form>
		<?php else : ?>
			<?php foreach ( $options as $processor => [ $icon, $option_label ] ) : ?>
				<div class="sc-customer-payment-method-add__option" <?php echo wp_kses_data( wp_interactivity_data_wp_context( [ 'processor' => $processor ] ) ); ?>>
					<?php if ( count( $options ) > 1 ) : ?>
						<label class="sc-customer-payment-method-add__summary sc-form-check">
							<input class="sc-check-input" type="radio" name="sc-payment-processor" value="<?php echo esc_attr( $processor ); ?>" data-wp-on--change="actions.select" <?php checked( $processor, $context['selected'] ); ?> />
							<?php echo $sc_icon( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<span><?php echo esc_html( $option_label ); ?></span>
						</label>
					<?php endif; ?>

					<div class="sc-customer-payment-method-add__panel" data-processor="<?php echo esc_attr( $processor ); ?>" data-wp-bind--hidden="!state.isSelected" data-wp-watch="callbacks.mount">
						<?php if ( 'stripe' === $processor ) : ?>
							<form data-wp-on--submit="actions.submitStripe">
								<div class="sc-customer-payment-method-add__element"></div>
								<button type="submit" class="sc-button sc-button--standard sc-button--primary sc-button--medium sc-button--has-label sc-button-reset" data-wp-bind--aria-disabled="context.busy" data-wp-class--sc-button--busy="context.busy"><span class="sc-spinner" aria-hidden="true"></span><span class="sc-button__label"><?php esc_html_e( 'Save Payment Method', 'surecart' ); ?></span></button>
							</form>
						<?php elseif ( 'paypal' === $processor ) : ?>
							<div class="sc-customer-payment-method-add__element"></div>
						<?php else : ?>
							<p class="sc-customer-payment-method-add__note"><?php esc_html_e( 'In order to add a new card, we will need to make a small transaction to authenticate it. This is for authentication purposes and will be immediately refunded.', 'surecart' ); ?></p>
							<button type="button" class="sc-button sc-button--standard sc-button--primary sc-button--medium sc-button--has-label sc-button-reset" data-wp-on--click="actions.openPopup" data-wp-bind--aria-disabled="context.busy" data-wp-class--sc-button--busy="context.busy"><span class="sc-spinner" aria-hidden="true"></span><span class="sc-button__label"><?php esc_html_e( 'Add New Card', 'surecart' ); ?></span></button>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		<?php endif; ?>
	<?php endif; ?>
</div>
