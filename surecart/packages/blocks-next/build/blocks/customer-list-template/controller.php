<?php
$dashboard = \SureCart::customerDashboard();
$name      = $block->context['surecart/customer/resource'] ?? '';
$resource  = $dashboard->resources()->get( $name );
$result    = $resource ? $dashboard->listItems(
	$name,
	(int) ( $block->context['surecart/customer/perPage'] ?? 10 ),
	! empty( $block->context['surecart/customer/paginate'] ),
	! empty( $block->context['surecart/customer/forRecord'] )
) : null;

if ( ! is_array( $result ) || empty( $result['items'] ) ) {
	return '';
}

// Rendered as core/null so the inner blocks repeat without this block's wrapper or supports.
$inner_block              = $block->parsed_block;
$inner_block['blockName'] = 'core/null';

$rows = [];
foreach ( $result['items'] as $item ) {
	$rows[] = [
		'html'  => $dashboard->scope()->with(
			$name,
			$item,
			fn() => ( new WP_Block( $inner_block, $block->context ) )->render( [ 'dynamic' => false ] )
		),
		'url'   => ! empty( $attributes['linkToItem'] ) ? $resource->url( $item ) : '',
		'title' => $resource->title( $item ),
	];
}

return 'file:./view.php';
