<?php

namespace SureCart\AIBuilder\Rules;

use SureCart\AIBuilder\ContentVocabulary;

/**
 * What an instant checkout document must hold to take an order, and what it must not.
 */
class CheckoutEssentialsRule implements Rule {
	/**
	 * {@inheritDoc}
	 *
	 * @param string $document    The authored document.
	 * @param string $destination Where it will render.
	 * @return Problem[]
	 */
	public function check( $document, $destination ) {
		if ( 'instant-checkout' !== $destination ) {
			return array();
		}

		// A commented-out element renders nothing, so it neither satisfies nor breaks the checkout.
		$document = (string) preg_replace( '/<!--.*?-->/s', '', (string) $document );
		$problems = array();

		foreach ( $this->essential() as $element => $lost ) {
			if ( ! $this->has( $document, $element ) ) {
				$problems[] = new Problem(
					sprintf(
						/* translators: 1: element tag, 2: what breaks without it. */
						__( 'An instant checkout needs <%1$s>. Without it %2$s.', 'surecart' ),
						ContentVocabulary::TAG_PREFIX . $element,
						$lost
					),
					ContentVocabulary::TAG_PREFIX . $element
				);
			}
		}

		foreach ( $this->misplaced() as $element => $why ) {
			if ( $this->has( $document, $element ) ) {
				$problems[] = new Problem(
					sprintf(
						/* translators: 1: element tag, 2: why it does not work here. */
						__( 'Remove <%1$s> from an instant checkout: %2$s', 'surecart' ),
						ContentVocabulary::TAG_PREFIX . $element,
						$why
					),
					ContentVocabulary::TAG_PREFIX . $element
				);
			}
		}

		// The checkout only sends its own fields (submit is JS), so a raw field collects nothing.
		if ( preg_match( '#<(form|input|select|textarea)[\s>/]#i', $document, $raw ) ) {
			$problems[] = new Problem(
				sprintf(
					/* translators: %s: the raw HTML tag. */
					__( 'Remove <%s> from an instant checkout: the checkout sends only its own fields, so whatever a shopper types here is never received, and a <form> nested inside the checkout form is dropped by the browser. Collect extra details with <sc-checkout-input>, <sc-checkout-textarea> or <sc-checkout-checkbox>, which are saved on the order.', 'surecart' ),
					strtolower( $raw[1] )
				),
				strtolower( $raw[1] )
			);
		}

		$redirect = $this->form_override( $document );

		if ( $redirect ) {
			$problems[] = new Problem(
				sprintf(
					/* translators: %s: the attribute name. */
					__( 'Remove the %s attribute from an instant checkout: it changes where the checkout form submits, so before the page\'s scripts load a click sends the shopper\'s details to that address instead of placing the order. Use <sc-checkout-submit> for the order button.', 'surecart' ),
					$redirect
				),
				$redirect
			);
		}

		return $problems;
	}

	/**
	 * The first attribute that sends the checkout form elsewhere. The document sits inside the
	 * checkout's real <form>, and a native submit runs until its script cancels it.
	 *
	 * @param string $document The authored document.
	 * @return string|null
	 */
	protected function form_override( $document ) {
		$processor = new \WP_HTML_Tag_Processor( $document );

		while ( $processor->next_tag() ) {
			// An sc-* element's attributes become block settings, not HTML (sc-checkout-form's `form` is its id).
			if ( 0 === stripos( (string) $processor->get_tag(), ContentVocabulary::TAG_PREFIX ) ) {
				continue;
			}

			foreach ( array( 'formaction', 'formmethod', 'formtarget', 'formenctype', 'form' ) as $attribute ) {
				if ( null !== $processor->get_attribute( $attribute ) ) {
					return $attribute;
				}
			}
		}

		return null;
	}

	/**
	 * Element => what is lost without it. The default template's locked blocks, plus the errors
	 * block, without which a declined payment fails with no message.
	 *
	 * @return array
	 */
	protected function essential() {
		return array(
			'checkout-email'       => __( 'the order has no email address, so the platform rejects it', 'surecart' ),
			'checkout-payment'     => __( 'there is nowhere to enter payment details', 'surecart' ),
			'checkout-submit'      => __( 'there is no button that places the order', 'surecart' ),
			'checkout-form-errors' => __( 'a declined payment or any other checkout error has nowhere to show, so the shopper clicks the button and nothing appears to happen', 'surecart' ),
		);
	}

	/**
	 * Element => why it breaks inside the buy page's checkout form.
	 *
	 * @return array
	 */
	protected function misplaced() {
		$cart  = __( 'it adds to a cart the shopper never sees; the checkout already holds the product.', 'surecart' );
		$lists = __( 'on the buy page every product element reads the product being bought, so each card would show that product instead of its own.', 'surecart' );

		return array(
			'checkout-form'        => __( 'it is a second checkout with its own form, nested inside this one.', 'surecart' ),
			'product-buy-buttons'  => $cart,
			'product-buy-button'   => $cart,
			'product-list'         => $lists,
			'product-list-related' => $lists,
		);
	}

	/**
	 * Whether the document opens an element.
	 *
	 * @param string $document The authored document.
	 * @param string $element  The element name without its prefix.
	 * @return bool
	 */
	protected function has( $document, $element ) {
		return (bool) preg_match( '#<' . preg_quote( ContentVocabulary::TAG_PREFIX . $element, '#' ) . '[\s>/]#i', $document );
	}
}
