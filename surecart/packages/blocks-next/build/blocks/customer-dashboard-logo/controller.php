<?php
$logo_url = \SureCart::theme()->logoUrl();
/** This filter is documented in templates/pages/template-surecart-dashboard.php */
$home_url = apply_filters( 'sc_customer_dashboard_store_logo_url', get_home_url() );
$width    = preg_match( '/^\d+(\.\d+)?(px|em|rem|%)$/', $attributes['width'] ?? '' ) ? $attributes['width'] : '180px';

return 'file:./view.php';
