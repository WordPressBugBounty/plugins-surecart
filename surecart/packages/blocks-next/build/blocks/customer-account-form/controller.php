<?php
$user = wp_get_current_user();
if ( empty( $user->ID ) ) {
	return '';
}

$title       = ! empty( $attributes['title'] ) ? $attributes['title'] : __( 'Update Account Details', 'surecart' );
$fields      = [
	[ 'email', __( 'Account Email', 'surecart' ), $user->user_email, 'email', true, 'email' ],
	[ 'first_name', __( 'First Name', 'surecart' ), $user->first_name, 'text', false, 'given-name' ],
	[ 'last_name', __( 'Last Name', 'surecart' ), $user->last_name, 'text', false, 'family-name' ],
	[ 'name', __( 'Display Name', 'surecart' ), $user->display_name, 'text', false, 'nickname' ],
];
$request_key = \SureCart::customerDashboard()->requestKey(
	[
		'path'     => 'wp/v2/users/me',
		'method'   => 'PATCH',
		'redirect' => \SureCart::customerDashboard()->url(),
	]
);

return 'file:./view.php';
