<?php
$dashboard  = \SureCart::customerDashboard();
$resource   = $dashboard->resources()->get( $block->context['surecart/customer/resource'] ?? '' );
$definition = $resource ? ( $resource->actions()[ $attributes['action'] ?? '' ] ?? null ) : null;
$item       = $resource ? $dashboard->item( $resource->name() ) : null;

if ( ! $definition || ! $item || ( isset( $definition['visible'] ) && ! call_user_func( $definition['visible'], $item ) ) ) {
	return '';
}

$label = $definition['label'] ?? '';
if ( ! empty( $attributes['label'] ) ) {
	$label = $attributes['label'];
} elseif ( ( $definition['item_label'] ?? null ) instanceof \Closure ) {
	$label = (string) $definition['item_label']( $item );
}
$href    = isset( $definition['href'] ) ? (string) call_user_func( $definition['href'], $item ) : '';
// An empty href means the action sends its request instead. Only those confirm, so links
// skip building the message (which may cost an API call).
$confirm = $href ? '' : ( $definition['confirm'] ?? '' );
$confirm = $confirm instanceof \Closure ? (string) $confirm( $item ) : (string) $confirm;
// SureCart buttons, so they follow the brand color.
$class_name   = $attributes['className'] ?? '';
$button_class = false !== strpos( $class_name, 'is-style-link' )
	? 'sc-button sc-button--text sc-button--medium sc-button--has-label sc-button-reset'
	: 'sc-button ' . ( false !== strpos( $class_name, 'is-style-outline' ) ? 'sc-button--outline' : 'sc-button--standard' ) . ' sc-button--primary sc-button--medium sc-button--has-label sc-button-reset';
$title   = $resource->title( $item );
$dialog  = wp_unique_id( 'sc-customer-action-' );
$context = [
	'request'           => isset( $definition['request'] ) ? call_user_func( $definition['request'], $item ) : null,
	'redirect'          => isset( $definition['redirect'] ) ? (string) call_user_func( $definition['redirect'], $item ) : '',
	'followResponseUrl' => ! empty( $definition['follow_response_url'] ),
	'busy'              => false,
	'error'             => '',
];

if ( ! $href && empty( $context['request'] ) ) {
	return '';
}

$dashboard->seedState();

return 'file:./view.php';
