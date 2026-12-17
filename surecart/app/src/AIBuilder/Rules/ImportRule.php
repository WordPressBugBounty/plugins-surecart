<?php

namespace SureCart\AIBuilder\Rules;

/**
 * A stylesheet that pulls in another one, which is fetched from elsewhere and never validated.
 */
class ImportRule implements Rule {
	/**
	 * {@inheritDoc}
	 *
	 * @param string $document    The authored document.
	 * @param string $destination Where it will render.
	 * @return Problem[]
	 */
	public function check( $document, $destination ) {
		// A browser also ends a style at `</style ` or `</style/`, and runs an unclosed one to the end.
		if ( ! preg_match_all( '#<style\b[^>]*>(.*?)(?:</style[\s/>]|$)#is', (string) $document, $blocks ) ) {
			return array();
		}

		$imports = false;

		// Each style element is its own stylesheet, so a comment cannot span two of them.
		foreach ( $blocks[1] as $css ) {
			if ( preg_match( '#@import\b#i', $this->normalize( $css ) ) ) {
				$imports = true;
				break;
			}
		}

		if ( ! $imports ) {
			return array();
		}

		return array(
			new Problem( __( 'Remove @import from the stylesheet. It loads CSS from another address for every visitor, which can change after this check and restyle or hide anything on the page, and it sends each visitor\'s address to that server. Write the CSS into the document. For a font, use a family from design.font_families, which the site already serves, or a system stack with the same feel (ui-serif, Georgia, serif; system-ui, sans-serif).', 'surecart' ) ),
		);
	}

	/**
	 * The stylesheet as a browser reads its keywords: comments and string contents gone, escapes decoded,
	 * so `@\69mport` or `@imp\ort` read as `@import`.
	 *
	 * @param string $css One style element's contents.
	 * @return string
	 */
	protected function normalize( $css ) {
		// Strings are matched alongside comments so a `/*` inside a string does not hide what follows.
		$css = (string) preg_replace_callback(
			'#/\*.*?(?:\*/|$)|"(?:[^"\\\\\n]|\\\\.)*"?|\'(?:[^\'\\\\\n]|\\\\.)*\'?#s',
			function ( $token ) {
				return '/' === $token[0][0] ? ' ' : '""';
			},
			(string) $css
		);

		return (string) preg_replace_callback(
			'#\\\\(?:([0-9a-f]{1,6})\s?|(.))#is',
			function ( $escape ) {
				if ( isset( $escape[2] ) && '' !== $escape[2] ) {
					return $escape[2];
				}

				$code = hexdec( $escape[1] );

				return $code < 128 ? chr( $code ) : '?';
			},
			$css
		);
	}
}
