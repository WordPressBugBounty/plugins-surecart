<?php

namespace SureCart\AIBuilder\Rules;

use SureCart\AIBuilder\ContentVocabulary;

/**
 * A price choice row's `for` that matches no price, or a scoped set that leaves prices uncovered.
 */
class PriceChoiceScopeRule implements Rule {
	/**
	 * Keywords `for` accepts, besides a price id.
	 *
	 * @var array
	 */
	const KEYWORDS = array( 'recurring', 'one-time', 'one_time' );

	/**
	 * {@inheritDoc}
	 *
	 * @param string $document    The authored document.
	 * @param string $destination Where it will render.
	 * @return Problem[]
	 */
	public function check( $document, $destination ) {
		$processor = new \WP_HTML_Tag_Processor( $document );
		$row       = ContentVocabulary::TAG_PREFIX . 'product-price-choice-template';
		$problems  = array();
		$scopes    = array();
		$unscoped  = false;

		while ( $processor->next_tag() ) {
			if ( strtolower( $processor->get_tag() ) !== $row ) {
				continue;
			}

			$for = $processor->get_attribute( 'for' );

			if ( ! is_string( $for ) || '' === trim( $for ) ) {
				$unscoped = true;
				continue;
			}

			$for      = strtolower( trim( $for ) );
			$scopes[] = $for;

			if ( in_array( $for, self::KEYWORDS, true ) || $this->isPriceId( $for ) ) {
				continue;
			}

			$problems[] = new Problem(
				sprintf(
					// translators: %s is the for attribute value the author wrote.
					__( 'for="%s" on <sc-product-price-choice-template> matches no price, so this row never renders and the prices it was meant for come out blank. Use for="recurring", for="one-time", or a price id.', 'surecart' ),
					$for
				),
				$row
			);
		}

		// Every price is covered by an unscoped row, or by having both kinds named.
		$covers_all = $unscoped
			|| ( in_array( 'recurring', $scopes, true ) && (bool) array_intersect( array( 'one-time', 'one_time' ), $scopes ) );

		if ( ! empty( $scopes ) && ! $covers_all ) {
			$problems[] = new Problem(
				__( 'Every <sc-product-price-choice-template> here names the prices it applies to, and nothing covers the rest — any price you did not name renders no row at all. Add a row with for="recurring" and one with for="one-time", or leave one row without a for so it takes whatever is left.', 'surecart' ),
				$row
			);
		}

		return $problems;
	}

	/**
	 * Whether a value looks like a platform price id.
	 *
	 * @param string $value The `for` value.
	 * @return bool
	 */
	protected function isPriceId( $value ) {
		return 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $value );
	}
}
