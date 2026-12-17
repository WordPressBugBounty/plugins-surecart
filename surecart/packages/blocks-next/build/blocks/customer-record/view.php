<?php if ( $error ) : ?>
	<div <?php echo get_block_wrapper_attributes( [ 'class' => 'sc-alert sc-alert__alert--danger' ] ); ?> role="alert"><?php echo esc_html( $error ); ?></div>
<?php else : ?>
	<div
		<?php echo get_block_wrapper_attributes( [ 'class' => 'sc-customer-record sc-customer-record--' . $resource->name() ] ); ?>
		data-wp-interactive='{ "namespace": "surecart/customer-dashboard" }'
	>
		<?php if ( $header ) : ?>
			<?php \SureCart::render( 'customer-dashboard/section-header', $header ); ?>
		<?php endif; ?>
		<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
<?php endif; ?>
