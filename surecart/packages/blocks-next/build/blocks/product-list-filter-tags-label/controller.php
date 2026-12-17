<?php
global $sc_query_id;
$params        = \SureCart::block()->urlParams( 'products' );
$clear_all_url = $params->removeAllFilterArgs();

// no filters, don't render this block.
if ( ! $params->hasActiveFilters() ) {
	return;
}

// return the view.
return 'file:./view.php';
