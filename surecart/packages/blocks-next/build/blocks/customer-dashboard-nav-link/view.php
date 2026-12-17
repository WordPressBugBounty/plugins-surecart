<?php if ( 'separator' === $key ) : ?>
	<li <?php echo get_block_wrapper_attributes( [ 'class' => 'sc-customer-nav__separator' ] ); ?> role="separator"></li>
<?php else : ?>
	<?php
	\SureCart::render(
		'customer-dashboard/nav-item',
		[
			'item'       => $item,
			'label'      => $label,
			'show_icons' => $show_icons,
			'wrapper'    => get_block_wrapper_attributes(),
		]
	);
	?>
<?php endif; ?>
