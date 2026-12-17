<?php

namespace SureCart\AIBuilder\Rules;

/**
 * Directives without a declared namespace resolve against the enclosing SureCart block.
 */
class InteractivityNamespaceRule implements Rule {
	/**
	 * {@inheritDoc}
	 *
	 * @param string $document    The authored document.
	 * @param string $destination Where it will render.
	 * @return Problem[]
	 */
	public function check( $document, $destination ) {
		if ( ! preg_match( '#data-wp-(on|bind|class|text|init|watch)#i', $document ) ) {
			return array();
		}

		if ( false !== strpos( $document, 'surecart/ai-content' ) ) {
			return array();
		}

		return array(
			new Problem(
				__( 'This document uses data-wp-* directives but never declares a namespace, so they resolve against whichever SureCart block encloses them rather than the document store. Put data-wp-interactive=\'{"namespace":"surecart/ai-content"}\' on the element that owns the behaviour, alongside its data-wp-context.', 'surecart' )
			),
		);
	}
}
