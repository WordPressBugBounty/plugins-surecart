<?php

namespace SureCart\AIBuilder\Rules;

use SureCart\AIBuilder\ContentVocabulary;

/**
 * A composed `sc-sticky-purchase` plus `show-sticky-purchase-button` renders two stacked bars.
 */
class StickyPurchaseRule implements Rule {
	/**
	 * {@inheritDoc}
	 *
	 * @param string $document    The authored document.
	 * @param string $destination Where it will render.
	 * @return Problem[]
	 */
	public function check( $document, $destination ) {
		$processor = new \WP_HTML_Tag_Processor( $document );
		$bar       = ContentVocabulary::TAG_PREFIX . 'sticky-purchase';
		$button    = ContentVocabulary::TAG_PREFIX . 'product-buy-button';
		$has_bar   = false;
		$asked     = false;

		while ( $processor->next_tag() ) {
			$tag = strtolower( $processor->get_tag() );

			if ( $bar === $tag ) {
				$has_bar = true;
			}

			if ( $button === $tag ) {
				$show = $processor->get_attribute( 'show-sticky-purchase-button' );

				if ( is_string( $show ) && 'never' !== $show ) {
					$asked = true;
				}
			}
		}

		if ( ! $has_bar || ! $asked ) {
			return array();
		}

		return array(
			new Problem(
				__( 'This page renders two sticky bars: your <sc-sticky-purchase> and the stock one that show-sticky-purchase-button asks for. Drop show-sticky-purchase-button from the buy button — it is only needed by pages that have no bar of their own. Your composed bar reveals itself without it.', 'surecart' ),
				$bar
			),
		);
	}
}
