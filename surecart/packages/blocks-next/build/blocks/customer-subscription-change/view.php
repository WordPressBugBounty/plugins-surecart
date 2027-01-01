<?php
$hidden_fields = static function ( array $fields ) {
	foreach ( $fields as $name => $value ) {
		printf( '<input type="hidden" name="%s" value="%s" />', esc_attr( $name ), esc_attr( $value ) );
	}
};
?>
<section
	<?php echo get_block_wrapper_attributes( [ 'class' => 'sc-customer-plan-change' ] ); ?>
	data-wp-interactive='{ "namespace": "surecart/customer-dashboard" }'
>
	<?php if ( $error ) : ?>
		<div class="sc-alert sc-alert__alert--danger" role="alert"><?php echo esc_html( $error ); ?></div>

	<?php elseif ( ! empty( $add_payment_method_url ) ) : ?>
		<div class="sc-alert sc-alert__alert--warning" role="status">
			<?php esc_html_e( 'Add a payment method to change your plan.', 'surecart' ); ?>
			<a href="<?php echo esc_url( $add_payment_method_url ); ?>"><?php esc_html_e( 'Add Payment Method', 'surecart' ); ?></a>
		</div>

	<?php elseif ( 'variant' === $step ) : ?>
		<h2 class="sc-customer-list__title"><?php esc_html_e( 'Choose a Variation', 'surecart' ); ?></h2>
		<form class="sc-customer-form sc-customer-card" method="get" action="<?php echo esc_url( $form_action ); ?>">
			<?php $hidden_fields( $fields_for( [ 'variant' ] ) ); ?>
			<div class="sc-choices" role="radiogroup" aria-label="<?php esc_attr_e( 'Choose a Variation', 'surecart' ); ?>">
				<?php foreach ( $variants as $variant_option ) : ?>
					<label class="sc-choice">
						<span class="sc-choice__content">
							<span class="sc-form-check">
								<input class="sc-check-input" type="radio" name="variant" value="<?php echo esc_attr( $variant_option->id ); ?>" <?php checked( $variant_option->id, $current ); ?> required />
							</span>
							<span><?php echo esc_html( implode( ' / ', array_filter( [ $variant_option->option_1 ?? '', $variant_option->option_2 ?? '', $variant_option->option_3 ?? '' ] ) ) ); ?></span>
						</span>
					</label>
				<?php endforeach; ?>
			</div>
			<button type="submit" class="sc-button sc-button--standard sc-button--primary sc-button--medium sc-button--has-label sc-button-reset"><span class="sc-button__label"><?php echo esc_html( ! empty( $price->ad_hoc ) ? __( 'Choose Amount', 'surecart' ) : __( 'Next', 'surecart' ) ); ?></span></button>
		</form>

	<?php elseif ( 'amount' === $step ) : ?>
		<h2 class="sc-customer-list__title"><?php esc_html_e( 'Enter An Amount', 'surecart' ); ?></h2>
		<form class="sc-customer-form sc-customer-card" method="get" action="<?php echo esc_url( $form_action ); ?>">
			<?php $hidden_fields( $fields_for( [ 'ad_hoc_amount' ] ) ); ?>
			<div class="sc-form-group">
				<label class="sc-form-label" for="sc-plan-change-amount"><?php esc_html_e( 'Amount', 'surecart' ); ?></label>
				<div class="sc-input-group">
					<span class="sc-input-group-text"><?php echo esc_html( $price->currency_symbol ?? '' ); ?></span>
					<input
						class="sc-form-control"
						id="sc-plan-change-amount"
						type="number"
						name="amount"
						inputmode="decimal"
						step="<?php echo $zero_decimal ? '1' : '0.01'; ?>"
						<?php echo '' !== $min ? 'min="' . esc_attr( $min ) . '"' : ''; ?>
						<?php echo '' !== $max ? 'max="' . esc_attr( $max ) . '"' : ''; ?>
						value="<?php echo esc_attr( $value ); ?>"
						required
						autofocus
					/>
					<?php if ( $interval ) : ?>
						<span class="sc-input-group-text"><?php echo esc_html( $interval ); ?></span>
					<?php endif; ?>
				</div>
			</div>
			<button type="submit" class="sc-button sc-button--standard sc-button--primary sc-button--medium sc-button--has-label sc-button-reset"><span class="sc-button__label"><?php esc_html_e( 'Next', 'surecart' ); ?></span></button>
		</form>

	<?php else : ?>
		<div class="sc-customer-card sc-customer-plan-change__plan">
			<h2 class="sc-customer-list__title"><?php esc_html_e( 'New Plan', 'surecart' ); ?></h2>
			<strong><?php echo esc_html( $plan_name ); ?></strong>
			<span><?php echo esc_html( $checkout->subtotal_display_amount ?? '' ); ?></span>
			<p class="sc-customer-plan-change__timing">
				<?php
				if ( $immediate ) {
					echo wp_kses_post( __( "You'll be switched to this plan <strong>immediately</strong>", 'surecart' ) );
				} else {
					/* translators: %s: date the new plan starts */
					echo wp_kses_post( sprintf( __( "You'll be switched to this plan <strong>at the end of your billing cycle on %s</strong>", 'surecart' ), esc_html( $period->start_at_date ?? '' ) ) );
				}
				?>
			</p>
		</div>

		<div class="sc-customer-card sc-customer-plan-change__summary">
			<h2 class="sc-customer-list__title"><?php esc_html_e( 'Summary', 'surecart' ); ?></h2>

			<?php \SureCart::render( 'customer-dashboard/line-items', [ 'line_items' => $checkout->line_items->data ?? [] ] ); ?>

			<?php if ( $quantity_enabled ) : ?>
				<form class="sc-customer-plan-change__inline-form" method="get" action="<?php echo esc_url( $form_action ); ?>" data-wp-on--submit="surecart/customer-dashboard-plan-change::actions.navigateForm">
					<?php $hidden_fields( $fields_for( [ 'quantity' ] ) ); ?>
					<label class="sc-form-label" for="sc-plan-change-quantity"><?php esc_html_e( 'Quantity', 'surecart' ); ?></label>
					<input class="sc-form-control" id="sc-plan-change-quantity" type="number" name="quantity" min="1" step="1" value="<?php echo esc_attr( $quantity ); ?>" data-wp-on--input="surecart/customer-dashboard-plan-change::actions.submitSoon" />
					<button type="submit" class="sc-button sc-button--standard sc-button--default sc-button--medium sc-button--has-label sc-button-reset sc-customer-plan-change__inline-submit"><span class="sc-button__label"><?php esc_html_e( 'Update', 'surecart' ); ?></span></button>
				</form>
			<?php endif; ?>

			<?php if ( $coupon ) : ?>
				<p class="sc-customer-plan-change__coupon">
					<span class="sc-tag sc-tag--success"><?php echo esc_html( $coupon ); ?></span>
					<a href="<?php echo esc_url( $remove_coupon ); ?>" data-wp-on--click="actions.navigate"><?php esc_html_e( 'Remove', 'surecart' ); ?></a>
				</p>
			<?php else : ?>
				<form class="sc-customer-plan-change__inline-form" method="get" action="<?php echo esc_url( $form_action ); ?>" data-wp-on--submit="surecart/customer-dashboard-plan-change::actions.navigateForm">
					<?php $hidden_fields( $fields_for( [ 'coupon' ] ) ); ?>
					<label class="sc-form-label" for="sc-plan-change-coupon"><?php esc_html_e( 'Add Coupon Code', 'surecart' ); ?></label>
					<input class="sc-form-control" id="sc-plan-change-coupon" type="text" name="coupon" autocomplete="off" required />
					<button type="submit" class="sc-button sc-button--standard sc-button--default sc-button--medium sc-button--has-label sc-button-reset sc-customer-plan-change__inline-submit"><span class="sc-button__label"><?php esc_html_e( 'Apply', 'surecart' ); ?></span></button>
				</form>
				<?php if ( $coupon_error ) : ?>
					<p class="sc-form-error" role="alert"><?php echo esc_html( $coupon_error ); ?></p>
				<?php endif; ?>
			<?php endif; ?>

			<?php \SureCart::render( 'customer-dashboard/checkout-summary', [ 'checkout' => $checkout ] ); ?>

			<p class="sc-customer-plan-change__payment">
				<span><?php esc_html_e( 'Payment', 'surecart' ); ?></span>
				<a href="<?php echo esc_url( $payment_url ); ?>">
					<?php
					if ( ! empty( $checkout->manual_payment ) && ! empty( $checkout->manual_payment_method->name ) ) {
						echo esc_html( $checkout->manual_payment_method->name );
					} else {
						\SureCart::render( 'customer-dashboard/payment-method', [ 'payment_method' => $checkout->payment_method ?? null ] );
					}
					?>
				</a>
			</p>
		</div>

		<div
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
		>
			<button
					type="button"
					class="sc-button sc-button--standard sc-button--primary sc-button--medium sc-button--has-label sc-button-reset"
					data-wp-on--click="actions.request"
					data-sc:key="<?php echo esc_attr( $request_key ); ?>"
					data-wp-bind--aria-disabled="context.busy"
					data-wp-class--sc-button--busy="context.busy"
				><span class="sc-spinner" aria-hidden="true"></span><span class="sc-button__label"><?php echo wp_kses( $confirm_text, [ 'strong' => [], 'em' => [] ] ); ?></span></button>
			<p class="sc-customer-action__error" role="alert" data-wp-text="context.error" data-wp-bind--hidden="!context.error" hidden></p>
		</div>

		<?php if ( $terms ) : ?>
			<p class="sc-customer-plan-change__terms"><?php echo wp_kses_post( $terms ); ?></p>
		<?php endif; ?>
	<?php endif; ?>
</section>
