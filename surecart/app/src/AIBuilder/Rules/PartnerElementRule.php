<?php

namespace SureCart\AIBuilder\Rules;

use SureCart\AIBuilder\ContentVocabulary;

/**
 * Elements that render an invisible container until a partner element drives them, and the
 * quick view, which its button already supplies.
 */
class PartnerElementRule implements Rule {
	/**
	 * Element => array( partner it needs, what the partner does ).
	 *
	 * @var array
	 */
	const NEEDS_PARTNER = array(
		'product-review-form' => array( 'product-review-add-button', 'the button that opens it' ),
	);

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
		$present   = array();

		while ( $processor->next_tag() ) {
			$present[ strtolower( $processor->get_tag() ) ] = true;
		}

		foreach ( self::NEEDS_PARTNER as $element => $requirement ) {
			list( $partner, $describes ) = $requirement;

			$element_tag = ContentVocabulary::TAG_PREFIX . $element;
			$partner_tag = ContentVocabulary::TAG_PREFIX . $partner;

			if ( ! isset( $present[ $element_tag ] ) || isset( $present[ $partner_tag ] ) ) {
				continue;
			}

			$problems[] = new Problem(
				sprintf(
					/* translators: 1: the element present, 2: the missing partner element, 3: what the partner does. */
					__( '<%1$s> is in this document but <%2$s> is not, and it needs %3$s. On its own it renders a container that occupies no space, so the page looks finished and the feature simply is not there — nothing fails at render time to tell you.', 'surecart' ),
					$element_tag,
					$partner_tag,
					$describes
				),
				$element_tag
			);
		}

		if ( isset( $present[ ContentVocabulary::TAG_PREFIX . 'product-quick-view' ] ) ) {
			$problems[] = new Problem(
				__( '<sc-product-quick-view> was removed. <sc-product-quick-view-button> already adds the store\'s quick view to the page once, and it opens whichever product was clicked. A copy in the document renders a second dialog, and one inside a product loop renders a dialog per card, all opening at once. The merchant changes the dialog itself in the Site Editor as the "Product Quick Add" template part.', 'surecart' ),
				ContentVocabulary::TAG_PREFIX . 'product-quick-view'
			);
		}

		return $problems;
	}
}
