<?php
if ( ! is_user_logged_in() ) {
	return '';
}

$user       = wp_get_current_user();
$navigation = \SureCart::customerDashboard()->navigation();
$items      = array_filter( array_map( [ $navigation, 'item' ], [ 'account', 'billing', 'logout' ] ) );

return 'file:./view.php';
