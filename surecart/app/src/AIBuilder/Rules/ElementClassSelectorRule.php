<?php

namespace SureCart\AIBuilder\Rules;

use SureCart\AIBuilder\ContentVocabulary;

/**
 * CSS that targets an element's authored name as a class (`.sc-product-media`), which never matches.
 *
 * Fires only for real element names, so genuine inner classes such as `.sc-choice` pass.
 */
class ElementClassSelectorRule implements Rule {
	/**
	 * Element names that the rendered markup also carries as a class, so a selector on them matches.
	 * The instant checkout form is how a document reaches the page and dialog outside it.
	 *
	 * @var string[]
	 */
	const RENDERED_AS_CLASS = array( 'sc-instant-checkout-form' );

	/**
	 * The vocabulary, for deciding whether a class is really an element name.
	 *
	 * @var ContentVocabulary
	 */
	protected $vocabulary;

	/**
	 * Constructor.
	 *
	 * @param ContentVocabulary|null $vocabulary The vocabulary.
	 */
	public function __construct( $vocabulary = null ) {
		$this->vocabulary = $vocabulary ?? new ContentVocabulary();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $document    The authored document.
	 * @param string $destination Where it will render.
	 * @return Problem[]
	 */
	public function check( $document, $destination ) {
		// `_` belongs to the class, so a BEM inner class (`.sc-checkout-submit__button`) is not cut back to its block's name.
		if ( ! preg_match_all( '/\.(' . ContentVocabulary::TAG_PREFIX . '[a-z0-9_-]+)/i', (string) $document, $matches ) ) {
			return array();
		}

		$named = array();

		foreach ( array_unique( array_map( 'strtolower', $matches[1] ) ) as $tag ) {
			if ( null !== $this->vocabulary->get( $tag ) && ! in_array( $tag, self::RENDERED_AS_CLASS, true ) ) {
				$named[] = $tag;
			}
		}

		if ( empty( $named ) ) {
			return array();
		}

		return array(
			new Problem(
				sprintf(
					// translators: %s is a comma-separated list of class selectors.
					__( 'This CSS targets %s, and no element renders those classes — the rules are dropped and the page looks unstyled with nothing reported. An element name is not a class name. Put a class of your own on the element and style that, or wrap it and style the wrapper.', 'surecart' ),
					'.' . implode( ', .', $named )
				)
			),
		);
	}
}
