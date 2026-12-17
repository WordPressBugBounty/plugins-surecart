<?php
use SureCart\CustomerDashboard\Router;

$dashboard = \SureCart::customerDashboard();
$resource  = $dashboard->resources()->get( $attributes['resource'] ?? '' );

if ( ! $resource || ! is_user_logged_in() ) {
	return '';
}

$paginate = ! empty( $attributes['paginate'] );
$result   = $dashboard->listItems( $resource->name(), (int) ( $attributes['perPage'] ?? 10 ), $paginate, ! empty( $attributes['forRecord'] ) );
$error    = is_wp_error( $result ) ? $result->get_error_message() : '';
$items    = is_array( $result ) ? $result['items'] : [];

if ( ! $items && ! $error && ! empty( $attributes['hideWhenEmpty'] ) ) {
	return '';
}
$page     = is_array( $result ) ? $result['page'] : 1;
$pages    = is_array( $result ) ? $result['pages'] : 0;

$title         = ! empty( $attributes['title'] ) ? $attributes['title'] : $resource->label();
$empty_message = ! empty( $attributes['emptyMessage'] ) ? $attributes['emptyMessage'] : $resource->emptyMessage();
$view_all      = ! empty( $attributes['viewAll'] ) && $items && isset( Router::ROUTES[ $resource->name() ]['index'] )
	? $dashboard->url(
		[
			'model'  => $resource->name(),
			'action' => 'index',
		]
	)
	: '';

$list_actions = $resource->listActions( $items );

$previous_url = $paginate && $page > 1 ? $dashboard->routeUrl( 2 === $page ? [] : [ Router::PAGE_ARG => $page - 1 ] ) : '';
$next_url     = $paginate && $page < $pages ? $dashboard->routeUrl( [ Router::PAGE_ARG => $page + 1 ] ) : '';

$dashboard->seedState();

return 'file:./view.php';
