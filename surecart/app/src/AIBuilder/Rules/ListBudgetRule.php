<?php

namespace SureCart\AIBuilder\Rules;

use SureCart\AIBuilder\ContentVocabulary;

/**
 * How many product cards a page renders, and when that is more than it can afford.
 *
 * Owns the estimate too, so `ContentService` and this warning never disagree.
 */
class ListBudgetRule implements Rule {
	/**
	 * Cards a page can render before the request risks running out of memory.
	 *
	 * @var int
	 */
	const CARD_BUDGET = 40;

	/**
	 * What one list renders when nobody tells it otherwise.
	 *
	 * @var int
	 */
	const DEFAULT_PER_PAGE = 15;

	/**
	 * Cards this document asks for, and how many lists left it to the default.
	 *
	 * @param string $document The authored document.
	 *
	 * @return array
	 */
	public function estimate( $document ) {
		$processor = new \WP_HTML_Tag_Processor( (string) $document );
		$list      = ContentVocabulary::TAG_PREFIX . 'product-list';
		$unbounded = 0;
		$cards     = 0;

		while ( $processor->next_tag() ) {
			if ( strtolower( $processor->get_tag() ) !== $list ) {
				continue;
			}

			$per_page = $processor->get_attribute( 'per-page' );

			if ( null === $per_page || '' === trim( (string) $per_page ) ) {
				++$unbounded;
				$cards += self::DEFAULT_PER_PAGE;
				continue;
			}

			$cards += max( 0, (int) $per_page );
		}

		return array(
			'cards'     => $cards,
			'unbounded' => $unbounded,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $document    The authored document.
	 * @param string $destination Where it will render.
	 * @return Problem[]
	 */
	public function check( $document, $destination ) {
		$estimate = $this->estimate( $document );

		if ( $estimate['cards'] <= self::CARD_BUDGET ) {
			return array();
		}

		return array(
			new Problem(
				sprintf(
					/* translators: 1: total product cards, 2: lists without per-page, 3: the default per list, 4: the budget. */
					__( 'This page renders about %1$d product cards, because %2$d of its product lists set no per-page and each one then falls back to %3$d. That is past what a page can render — around %4$d — and the cost lands on the editor before the shopper: the front end can survive a page that makes wp-admin run out of memory when the same content is opened for editing. Put per-page on every sc-product-list and size it to the row you are designing, usually 3 to 8. Do not use limit for this; it is ignored.', 'surecart' ),
					$estimate['cards'],
					$estimate['unbounded'],
					self::DEFAULT_PER_PAGE,
					self::CARD_BUDGET
				),
				ContentVocabulary::TAG_PREFIX . 'product-list'
			),
		);
	}
}
