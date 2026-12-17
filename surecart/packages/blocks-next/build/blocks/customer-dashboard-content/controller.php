<?php
$dashboard = \SureCart::customerDashboard();
$screen    = $dashboard->router()->screen();
$markup    = $screen ? $dashboard->templates()->renderScreen( \SureCart\CustomerDashboard\Router::slug( $screen ) ) : '';

// Same filters as classic. Their extra args only made sense there, so none are passed.
/** This filter is documented in packages/blocks/Blocks/Dashboard/DashboardPage/Block.php */
$before = apply_filters( 'surecart/dashboard/block/before', '', [], '' );
/** This filter is documented in packages/blocks/Blocks/Dashboard/DashboardPage/Block.php */
$after = apply_filters( 'surecart/dashboard/block/after', '', [], '' );

// An integration tab with its own `model` has no screen; what it prints through the filters is the page.
$not_found = '' === trim( $markup ) && '' === trim( $before . $after );

$dashboard->seedState();

return 'file:./view.php';
