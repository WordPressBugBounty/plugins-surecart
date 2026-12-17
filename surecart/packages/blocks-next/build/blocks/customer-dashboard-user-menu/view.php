<details <?php echo get_block_wrapper_attributes( [ 'class' => 'sc-customer-user-menu' ] ); ?>>
	<summary class="sc-customer-user-menu__trigger">
		<?php echo get_avatar( $user->ID, 34, '', '', [ 'class' => 'sc-customer-user-menu__avatar' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span class="sc-customer-user-menu__name"><?php echo esc_html( $user->display_name ); ?></span>
		<?php echo wp_kses( \SureCart::svg()->get( 'chevron-up', [ 'class' => 'sc-customer-user-menu__chevron', 'aria-hidden' => 'true' ] ), sc_allowed_svg_html() ); ?>
	</summary>
	<ul class="sc-customer-nav__group sc-customer-user-menu__items" role="list">
		<?php foreach ( $items as $item ) : ?>
			<?php
			\SureCart::render(
				'customer-dashboard/nav-item',
				[
					'item'       => $item,
					'label'      => esc_html( $item['name'] ?? '' ),
					'show_icons' => true,
				]
			);
			?>
		<?php endforeach; ?>
	</ul>
</details>
