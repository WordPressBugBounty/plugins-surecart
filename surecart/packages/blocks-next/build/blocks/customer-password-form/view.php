<form
	<?php echo get_block_wrapper_attributes( [ 'class' => 'sc-customer-form' ] ); ?>
	data-wp-interactive='{ "namespace": "surecart/customer-dashboard" }'
	<?php echo wp_kses_data( wp_interactivity_data_wp_context( $context ) ); ?>
	data-wp-on--submit="actions.submit"
>
	<h2 class="sc-customer-form__title"><?php echo wp_kses_post( $title ); ?></h2>
	<div class="sc-customer-form__body">
	<?php \SureCart::render( 'customer-dashboard/password-fields' ); ?>
	<?php \SureCart::render( 'customer-dashboard/form-status', [ 'label' => __( 'Update Password', 'surecart' ) ] ); ?>
	</div>
</form>
