<?php

namespace SureCart\AIBuilder\Rules;

use SureCart\AIBuilder\ContentVocabulary;

/**
 * Containers that render their own label and need a child to fill them.
 */
class RequiredChildRule implements Rule {
	/**
	 * Container => array( required children (any one will do), what they render ).
	 *
	 * The checkout rows render a bare, empty row around their children, so an order summary
	 * built from them alone shows a heading and two thin lines.
	 *
	 * @var array
	 */
	const REQUIRED = array(
		'product-buy-buttons'          => array( array( 'product-buy-button' ), 'the add-to-cart control' ),
		'product-price-chooser'        => array( array( 'product-price-choice-template' ), 'the price options' ),
		'product-variant-pills'        => array( array( 'product-variant-pill' ), 'the variant options' ),
		'checkout-line-items'          => array( array( 'checkout-line-item-title', 'checkout-line-item-image', 'checkout-line-item-amount', 'checkout-line-item-quantity', 'checkout-line-item-variant' ), 'the products in the order' ),
		'checkout-subtotal'            => array( array( 'checkout-subtotal-label', 'checkout-subtotal-amount' ), 'the subtotal' ),
		'checkout-tax'                 => array( array( 'checkout-tax-label', 'checkout-tax-amount' ), 'the tax' ),
		'checkout-total'               => array( array( 'checkout-total-label', 'checkout-total-amount' ), 'the total' ),
		// The card loop renders nothing without a card, leaving the label over an empty list.
		'checkout-order-bumps'         => array( array( 'checkout-order-bump-template' ), 'each order bump card' ),
		'checkout-order-bump-template' => array( array( 'checkout-order-bump-title' ), 'the name of what the bump adds' ),
	);

	/**
	 * {@inheritDoc}
	 *
	 * @param string $document    The authored document.
	 * @param string $destination Where it will render.
	 * @return Problem[]
	 */
	public function check( $document, $destination ) {
		$problems = array();

		foreach ( self::REQUIRED as $container => $expected ) {
			list( $children, $describes ) = $expected;

			// A boundary, or sc-checkout-total would match sc-checkout-totals.
			if ( ! $this->has( $document, $container ) ) {
				continue;
			}

			if ( array_filter( $children, fn( $child ) => $this->has( $document, $child ) ) ) {
				continue;
			}

			$problems[] = new Problem(
				sprintf(
					/* translators: 1: container element, 2: required child element(s), 3: what the children render. */
					__( '<%1$s> has no %2$s inside it. It still renders its own container, so the page shows an empty space where %3$s should be.', 'surecart' ),
					ContentVocabulary::TAG_PREFIX . $container,
					implode( ' or ', array_map( fn( $child ) => '<' . ContentVocabulary::TAG_PREFIX . $child . '>', $children ) ),
					$describes
				),
				ContentVocabulary::TAG_PREFIX . $container
			);
		}

		return $problems;
	}

	/**
	 * Whether the document opens an element.
	 *
	 * @param string $document The authored document.
	 * @param string $name     The element name without the tag prefix.
	 * @return bool
	 */
	protected function has( $document, $name ) {
		return (bool) preg_match( '#<' . preg_quote( ContentVocabulary::TAG_PREFIX . $name, '#' ) . '[\s>/]#i', $document );
	}
}
