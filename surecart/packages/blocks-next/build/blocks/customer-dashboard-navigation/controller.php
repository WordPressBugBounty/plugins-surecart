<?php
use SureCart\CustomerDashboard\Navigation;

if ( ! is_user_logged_in() ) {
	return '';
}

$navigation = \SureCart::customerDashboard()->navigation();
$show_icons = ! empty( $attributes['showIcons'] );

// No links placed (e.g. as a shortcode): render the default menu.
if ( '' === trim( $content ) ) {
	$content = do_blocks(
		implode(
			'',
			array_map(
				fn( $key ) => sprintf( '<!-- wp:surecart/customer-dashboard-nav-link {"item":"%s"} /-->', $key ? $key : 'separator' ),
				Navigation::DEFAULT_LAYOUT
			)
		)
	);
}

$extras = ! empty( $attributes['showIntegrations'] ) ? $navigation->extras() : [];

return 'file:./view.php';
