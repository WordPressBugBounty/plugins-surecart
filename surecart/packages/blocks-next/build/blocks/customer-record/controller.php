<?php
$dashboard = \SureCart::customerDashboard();
$resource  = $dashboard->resources()->get( $attributes['resource'] ?? '' );
$record    = $resource ? $resource->record() : null;

// The URL is for another resource; nothing to show.
if ( null === $record ) {
	return '';
}

$error  = is_wp_error( $record ) ? $record->get_error_message() : '';
$header = ! $error && ! empty( $attributes['showTitle'] )
	? [
		'title' => ! empty( $attributes['title'] ) ? $attributes['title'] : $resource->recordTitle(),
		'links' => $resource->recordActions( $record ),
	]
	: null;

$dashboard->seedState();

return 'file:./view.php';
