<?php
// Accounts created at checkout get this meta until the customer sets or dismisses a password.
if ( ! is_user_logged_in() || empty( get_user_meta( get_current_user_id(), 'default_password_nag', true ) ) ) {
	return '';
}

$title       = ! empty( $attributes['title'] ) ? $attributes['title'] : __( 'Reminder', 'surecart' );
$title_id    = wp_unique_id( 'sc-password-nag-' );
$request     = [
	'path'   => 'wp/v2/users/me',
	'method' => 'PATCH',
	'data'   => [ 'meta' => [ 'default_password_nag' => false ] ],
];
$dismiss_key = \SureCart::customerDashboard()->requestKey( $request );
$set_key     = \SureCart::customerDashboard()->requestKey( $request );

return 'file:./view.php';
