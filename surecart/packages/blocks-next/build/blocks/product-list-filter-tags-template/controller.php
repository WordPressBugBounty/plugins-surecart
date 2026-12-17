<?php
global $sc_query_id;
$params         = \SureCart::block()->urlParams( 'products' );
$all_taxonomies = $params->getAllTaxonomyArgs();

$product_terms = array();
foreach ( $all_taxonomies as $taxonomy_name => $term_slugs ) {
	$terms = get_terms(
		[
			'taxonomy'   => $taxonomy_name,
			'hide_empty' => false,
			'slug'       => $term_slugs,
		]
	);

	if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
		$product_terms = array_merge( $product_terms, $terms );
	}
}

// map the collections to the view.
$product_terms = array_map(
	function ( $term ) use ( $params ) {
		return [
			'href' => $params->removeFilterArg( $term->taxonomy, $term->slug ),
			'name' => $term->name,
		];
	},
	$product_terms ?? []
);

// Variant options, labelled with the option ("Size: M") since a bare value is often ambiguous.
// Only values the store has, in their stored spelling: the list ignores the rest, and a
// crafted link must not get its text shown as a filter.
$variant_option_args = $params->getAllVariantOptionArgs();
if ( ! empty( $variant_option_args ) ) {
	foreach ( \SureCart::variantOptionFilters()->resolveArgs( $variant_option_args ) as $handle => $resolved ) {
		foreach ( $resolved['values'] as $value ) {
			$product_terms[] = [
				'href' => $params->removeVariantOptionArg( $handle, $value ),
				/* translators: 1: variant option name, e.g. Size. 2: selected value, e.g. M. */
				'name' => sprintf( __( '%1$s: %2$s', 'surecart' ), $resolved['names'][0], $value ),
			];
		}
	}
}

// One tag for the whole price range; removing it clears both bounds.
if ( $params->hasPriceArgs() ) {
	$product_terms[] = [
		'href' => $params->removePriceArgs(),
		'name' => \SureCart::priceFilter()->label( $params->getPriceArgs() ),
	];
}

return 'file:/view.php';
