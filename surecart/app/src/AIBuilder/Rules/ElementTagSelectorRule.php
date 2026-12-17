<?php

namespace SureCart\AIBuilder\Rules;

use SureCart\AIBuilder\ContentVocabulary;

/**
 * CSS that targets an element's authored name as a tag, which never matches: it compiles to a block.
 *
 * The tag-spelling sibling of {@see ElementClassSelectorRule}.
 */
class ElementTagSelectorRule implements Rule {
	/**
	 * The vocabulary, for deciding whether a token is really an element name.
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
		$css = $this->stylesheets( (string) $document );

		if ( '' === $css || ! preg_match_all( '/(?<![\w.#-])(' . ContentVocabulary::TAG_PREFIX . '[a-z0-9-]+)/i', $css, $matches ) ) {
			return array();
		}

		$named = array();

		foreach ( array_unique( array_map( 'strtolower', $matches[1] ) ) as $tag ) {
			if ( null !== $this->vocabulary->get( $tag ) ) {
				$named[] = $tag;
			}
		}

		if ( empty( $named ) ) {
			return array();
		}

		return array(
			new Problem(
				sprintf(
					// translators: %s is a comma-separated list of element tag names.
					__( 'This CSS uses %s as element selectors. An authored element never reaches the page as a tag — it compiles to a block that renders SureCart\'s own div or span with a generated class — so these rules match nothing and are dropped with nothing reported. Give each element a class of your own and target that instead.', 'surecart' ),
					implode( ', ', $named )
				)
			),
		);
	}

	/**
	 * The document's CSS, with comments and string literals removed so prose is not read as selectors.
	 *
	 * @param string $document The authored document.
	 * @return string
	 */
	protected function stylesheets( $document ) {
		if ( ! preg_match_all( '#<style\b[^>]*>(.*?)</style>#is', $document, $blocks ) ) {
			return '';
		}

		$css = implode( "\n", $blocks[1] );
		$css = preg_replace( '#/\*.*?\*/#s', '', $css );
		$css = preg_replace( '#"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'#s', '', $css );

		return (string) $css;
	}
}
