<?php

namespace SureCart\AIBuilder\Rules;

use SureCart\AIBuilder\ContentVocabulary;

/**
 * A link inside a card that the product loop already wrapped in a link.
 */
class NestedLinkRule implements Rule {
	/**
	 * {@inheritDoc}
	 *
	 * @param string $document    The authored document.
	 * @param string $destination Where it will render.
	 * @return Problem[]
	 */
	public function check( $document, $destination ) {
		$problems  = array();
		$processor = new \WP_HTML_Tag_Processor( $document );
		$template  = ContentVocabulary::TAG_PREFIX . 'product-template';
		$depth     = 0;

		// Closers must be visited, or `$depth` never falls and every later is-link is flagged.
		while ( $processor->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tag = strtolower( $processor->get_tag() );

			if ( $template === $tag ) {
				$depth = $processor->is_tag_closer() ? max( 0, $depth - 1 ) : $depth + 1;
				continue;
			}

			if ( ! $depth || $processor->is_tag_closer() ) {
				continue;
			}

			$is_link = $processor->get_attribute( 'is-link' );

			if ( null === $is_link || 'false' === $is_link ) {
				continue;
			}

			$problems[] = new Problem(
				sprintf(
					/* translators: %s: the element carrying is-link. */
					__( 'is-link on <%s> puts a link inside the card link that <sc-product-template> already wraps every card in. Nested anchors are invalid HTML, and the browser does not ignore the inner one — it closes the outer link early and leaves empty stubs through the card, with a console error. Remove is-link: the whole card is already clickable.', 'surecart' ),
					$tag
				),
				$tag
			);
		}

		return $problems;
	}
}
