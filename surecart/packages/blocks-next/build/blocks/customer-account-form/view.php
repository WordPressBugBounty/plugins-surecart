<form
	<?php echo get_block_wrapper_attributes( [ 'class' => 'sc-customer-form' ] ); ?>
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
	data-sc:key="<?php echo esc_attr( $request_key ); ?>"
	data-wp-on--submit="actions.submit"
>
	<h2 class="sc-customer-form__title"><?php echo wp_kses( $title, [ 'strong' => [], 'em' => [] ] ); ?></h2>
	<div class="sc-customer-form__body" data-sc:fields="<?php echo esc_attr( $request_key ); ?>">
		<?php foreach ( $fields as $index => [ $name, $label, $value, $type, $required, $autocomplete ] ) : ?>
			<?php if ( 1 === $index ) : ?>
				<div class="sc-customer-form__columns">
			<?php endif; ?>
			<?php \SureCart::render( 'customer-dashboard/form-field', compact( 'name', 'label', 'value', 'type', 'required', 'autocomplete' ) ); ?>
			<?php if ( 2 === $index ) : ?>
				</div>
			<?php endif; ?>
		<?php endforeach; ?>
		<?php \SureCart::render( 'customer-dashboard/form-status', [ 'label' => __( 'Save', 'surecart' ) ] ); ?>
	</div>
</form>
