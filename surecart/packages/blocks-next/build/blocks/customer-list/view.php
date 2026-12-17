<section
	<?php echo get_block_wrapper_attributes( [ 'class' => 'sc-customer-list sc-customer-list--' . $resource->name() ] ); ?>
	data-wp-interactive='{ "namespace": "surecart/customer-dashboard" }'
>
	<?php
	\SureCart::render(
		'customer-dashboard/section-header',
		[
			'title'    => ! empty( $attributes['showTitle'] ) ? $title : '',
			'links'    => $list_actions,
			'view_all' => $view_all,
			'name'     => $title,
		]
	);
	?>

	<?php if ( $error ) : ?>
		<div class="sc-alert sc-alert__alert--danger" role="alert"><?php echo esc_html( $error ); ?></div>
	<?php elseif ( ! $items ) : ?>
		<div class="sc-customer-list__empty">
			<?php echo wp_kses( \SureCart::svg()->get( $resource->icon(), [ 'class' => 'sc-customer-list__empty-icon', 'aria-hidden' => 'true' ] ), sc_allowed_svg_html() ); ?>
			<p><?php echo wp_kses_post( $empty_message ); ?></p>
		</div>
	<?php else : ?>
		<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<?php endif; ?>

	<?php if ( $previous_url || $next_url ) : ?>
		<nav class="sc-customer-list__pagination" aria-label="<?php esc_attr_e( 'Pagination', 'surecart' ); ?>">
			<?php foreach ( [ [ $previous_url, __( 'Previous', 'surecart' ), 'previous' ], [ $next_url, __( 'Next', 'surecart' ), 'next' ] ] as [ $url, $label, $rel ] ) : ?>
				<?php if ( $url ) : ?>
					<a
						class="sc-customer-list__page-link"
						href="<?php echo esc_url( $url ); ?>"
						rel="<?php echo esc_attr( 'previous' === $rel ? 'prev' : 'next' ); ?>"
						data-wp-on--click="actions.navigate"
					><?php echo esc_html( $label ); ?></a>
				<?php else : ?>
					<span class="sc-customer-list__page-link" aria-disabled="true"><?php echo esc_html( $label ); ?></span>
				<?php endif; ?>
			<?php endforeach; ?>
			<?php /* translators: 1: current page, 2: total pages */ ?>
			<span class="sc-customer-list__page-count"><?php echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'surecart' ), $page, $pages ) ); ?></span>
		</nav>
	<?php endif; ?>
</section>
