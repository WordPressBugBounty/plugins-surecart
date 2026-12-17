<?php
$crumbs = \SureCart::customerDashboard()->router()->breadcrumbs();

if ( count( $crumbs ) < 2 ) {
	return '';
}

return 'file:./view.php';
