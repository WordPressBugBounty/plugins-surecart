<?php

namespace SureCart\AIBuilder\Rules;

use SureCart\AIBuilder\ContentVocabulary;

/**
 * A layout class on the wrapper instead of the element that becomes the list.
 */
class GridClassRule implements Rule {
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
		$content   = ContentVocabulary::TAG_PREFIX . 'product-list-content';
		$template  = ContentVocabulary::TAG_PREFIX . 'product-template';
		$styled    = null;

		while ( $processor->next_tag() ) {
			$tag = strtolower( $processor->get_tag() );

			if ( $content === $tag ) {
				$styled = $processor->get_attribute( 'class' );
				continue;
			}

			if ( $template !== $tag ) {
				continue;
			}

			if ( ! empty( $styled ) && null === $processor->get_attribute( 'class' ) ) {
				$problems[] = new Problem(
					sprintf(
						/* translators: %s: the class the author put on the wrong element. */
						__( 'The class "%s" is on <sc-product-list-content>, which renders a wrapper with a single child, so a grid or flex rule there lays out nothing and every card fills the row. Move it to <sc-product-template> — that is the element that becomes the list.', 'surecart' ),
						$styled
					),
					$content
				);
			}

			$styled = null;
		}

		return $problems;
	}
}
