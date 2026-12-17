<?php
$product = sc_get_product();

// no product.
if ( empty( $product ) ) {
	return;
}

// reviews are not enabled.
if ( ! apply_filters( 'surecart/review_form/enabled', $product->reviews_enabled ) ) {
	return;
}

// A unique router region per list, so paginating one does not navigate another. Only later lists
// get a suffix: the counter includes discarded render passes, so the common one-list case stays stable.
$review_instance = \SureCart::block()->instance( 'surecart/product-review-list' );
$review_region   = 'product-reviews-' . $product->id . ( $review_instance > 1 ? '-' . $review_instance : '' );

// return the view.
return 'file:./view.php';
