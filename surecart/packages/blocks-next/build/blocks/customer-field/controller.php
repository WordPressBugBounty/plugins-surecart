<?php
$dashboard  = \SureCart::customerDashboard();
$resource   = $dashboard->resources()->get( $block->context['surecart/customer/resource'] ?? '' );
$definition = $resource ? ( $resource->fields()[ $attributes['field'] ?? '' ] ?? null ) : null;
$item       = $resource ? $dashboard->item( $resource->name() ) : null;

if ( empty( $definition['render'] ) || ! $item ) {
	return '';
}

$value = (string) call_user_func( $definition['render'], $item );
if ( '' === trim( $value ) ) {
	return '';
}

$tag_name = $attributes['tagName'] ?? 'div';
$tag_name = in_array( $tag_name, [ 'div', 'span', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ], true ) ? $tag_name : 'div';
// Block content (line items, rows, alerts) inside a p, span or heading would be split by the parser.
if ( preg_match( '/<(?:div|ul|ol|dl|p|details|table|section|header)[\s>]/i', $value ) ) {
	$tag_name = 'div';
}
$label    = ! empty( $attributes['label'] ) ? $attributes['label'] : ( $definition['label'] ?? '' );

return 'file:./view.php';
