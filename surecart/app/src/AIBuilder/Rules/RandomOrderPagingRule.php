<?php

namespace SureCart\AIBuilder\Rules;

use SureCart\AIBuilder\ContentVocabulary;

/**
 * Random ordering re-rolls per page, so paginating it repeats and hides products.
 */
class RandomOrderPagingRule implements Rule {
	/**
	 * {@inheritDoc}
	 *
	 * @param string $document    The authored document.
	 * @param string $destination Where it will render.
	 * @return Problem[]
	 */
	public function check( $document, $destination ) {
		$processor = new \WP_HTML_Tag_Processor( $document );
		$list      = ContentVocabulary::TAG_PREFIX . 'product-list';
		$random    = false;
		$paginated = false;

		while ( $processor->next_tag() ) {
			$tag = strtolower( $processor->get_tag() );

			if ( $list === $tag ) {
				$order = $processor->get_attribute( 'order-by' );

				if ( is_string( $order ) && 'rand' === strtolower( $order ) ) {
					$random = true;
				}
			}

			if ( ContentVocabulary::TAG_PREFIX . 'product-pagination' === $tag ) {
				$paginated = true;
			}
		}

		if ( ! $random || ! $paginated ) {
			return array();
		}

		return array(
			new Problem(
				__( 'order-by="rand" with <sc-product-pagination> re-randomises on every page, so a shopper sees the same products again on page two while others never appear. Pick one: random order for a fixed-size feature row, or pagination with a stable order. Worth knowing either way — random output gets baked into full-page caches, so "random per visit" becomes "random until the cache clears".', 'surecart' ),
				$list
			),
		);
	}
}
