<form
	<?php echo get_block_wrapper_attributes( [ 'class' => 'sc-customer-form sc-customer-billing-form' ] ); ?>
	data-wp-interactive='{ "namespace": "surecart/customer-dashboard" }'
	<?php
	echo wp_kses_data(
		wp_interactivity_data_wp_context(
			[
				'busy'                   => false,
				'error'                  => '',
				'billingMatchesShipping' => ! empty( $customer->billing_matches_shipping ),
			]
		)
	);
	?>
	data-sc:key="<?php echo esc_attr( $request_key ); ?>"
	data-wp-on--submit="actions.submit"
>
	<h2 class="sc-customer-form__title">
		<?php echo wp_kses( $title, [ 'strong' => [], 'em' => [] ] ); ?>
		<?php if ( empty( $customer->live_mode ) ) : ?>
			<span class="sc-tag sc-tag--warning"><?php esc_html_e( 'Test', 'surecart' ); ?></span>
		<?php endif; ?>
	</h2>
	<div class="sc-customer-form__body" data-sc:fields="<?php echo esc_attr( $request_key ); ?>">

	<div class="sc-customer-form__columns"><?php $render_fields( $contact ); ?></div>

	<fieldset class="sc-customer-form__fieldset">
		<legend class="sc-form-label"><?php esc_html_e( 'Shipping Address', 'surecart' ); ?></legend>
		<?php $render_fields( $shipping ); ?>
	</fieldset>

	<label class="sc-form-check">
		<input type="checkbox" name="billing_matches_shipping" <?php checked( ! empty( $customer->billing_matches_shipping ) ); ?> data-wp-on--change="actions.toggleBilling" />
		<?php esc_html_e( 'Billing address is same as shipping', 'surecart' ); ?>
	</label>

	<fieldset class="sc-customer-form__fieldset" data-wp-bind--hidden="context.billingMatchesShipping" data-wp-bind--disabled="context.billingMatchesShipping" <?php echo ! empty( $customer->billing_matches_shipping ) ? 'hidden disabled' : ''; ?>>
		<legend class="sc-form-label"><?php esc_html_e( 'Billing Address', 'surecart' ); ?></legend>
		<?php $render_fields( $billing ); ?>
	</fieldset>

	<div class="sc-customer-form__columns"><?php $render_fields( $tax_id ); ?></div>

	<?php \SureCart::render( 'customer-dashboard/form-status', [ 'label' => __( 'Save', 'surecart' ) ] ); ?>
	</div>
</form>
