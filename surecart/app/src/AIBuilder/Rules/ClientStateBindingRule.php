<?php

namespace SureCart\AIBuilder\Rules;

/**
 * `hidden` bound to browser-side state hides everything until the first interaction.
 */
class ClientStateBindingRule implements Rule {
	/**
	 * {@inheritDoc}
	 *
	 * The server cannot resolve a browser-store getter, and an unresolved `!state.x` is truthy.
	 *
	 * @param string $document    The authored document.
	 * @param string $destination Where it will render.
	 * @return Problem[]
	 */
	public function check( $document, $destination ) {
		$processor = new \WP_HTML_Tag_Processor( $document );
		$found     = false;

		while ( $processor->next_tag() ) {
			$bound = $processor->get_attribute( 'data-wp-bind--hidden' );

			if ( is_string( $bound ) && false !== strpos( $bound, 'state.' ) ) {
				$found = true;
				break;
			}
		}

		if ( ! $found ) {
			return array();
		}

		return array(
			new Problem(
				__( 'data-wp-bind--hidden is bound to state, which is computed in the browser. The server cannot resolve it, treats the value as true and puts hidden on every element carrying the binding — so the section ships blank and only appears after the first click. Bind a class instead, with data-wp-class--is-on, and use CSS for what shows before anything is selected: .tabs:not(:has(.panel.is-on)) .panel.is-default{display:block}.', 'surecart' )
			),
		);
	}
}
