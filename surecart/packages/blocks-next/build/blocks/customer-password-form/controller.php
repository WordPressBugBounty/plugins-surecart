<?php
if ( ! is_user_logged_in() ) {
	return '';
}

$title       = ! empty( $attributes['title'] ) ? $attributes['title'] : __( 'Update Password', 'surecart' );
$request_key = \SureCart::customerDashboard()->requestKey(
	[
		'path'     => 'wp/v2/users/me',
		'method'   => 'PATCH',
		'data'     => [ 'meta' => [ 'default_password_nag' => false ] ],
		'redirect' => \SureCart::customerDashboard()->url(),
	]
);

return 'file:./view.php';
