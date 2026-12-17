<nav <?php echo get_block_wrapper_attributes( [ 'class' => 'sc-customer-nav' ] ); ?> aria-label="<?php esc_attr_e( 'Customer dashboard', 'surecart' ); ?>">
	<ul class="sc-customer-nav__group" role="list">
		<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<?php foreach ( $extras as $item ) : ?>
			<?php
			\SureCart::render(
				'customer-dashboard/nav-item',
				[
					'item'       => $item,
					'label'      => esc_html( $item['name'] ?? '' ),
					'show_icons' => $show_icons,
				]
			);
			?>
		<?php endforeach; ?>
	</ul>
</nav>
