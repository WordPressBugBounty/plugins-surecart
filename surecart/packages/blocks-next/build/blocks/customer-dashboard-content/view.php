<div
	<?php echo get_block_wrapper_attributes( [ 'class' => 'sc-customer-dashboard-content' ] ); ?>
	data-wp-interactive='{ "namespace": "surecart/customer-dashboard" }'
	data-wp-router-region="surecart-customer-dashboard"
	tabindex="-1"
	data-wp-class--is-loading="state.loading"
>
	<?php echo $before; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<?php if ( $not_found ) : ?>
		<div class="sc-alert sc-alert__alert--danger" role="alert"><?php esc_html_e( 'Not found.', 'surecart' ); ?></div>
	<?php else : ?>
		<?php echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<?php endif; ?>
	<?php echo $after; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
