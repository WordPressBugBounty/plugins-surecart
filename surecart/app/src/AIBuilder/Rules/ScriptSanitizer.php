<?php

namespace SureCart\AIBuilder\Rules;

/**
 * Removes script from a document; shared with `ScriptRule` so the warning and removal agree.
 */
class ScriptSanitizer {
	/**
	 * URL attributes that can carry a script scheme.
	 *
	 * @var array
	 */
	const URL_ATTRIBUTES = array( 'href', 'xlink:href', 'src', 'data', 'formaction', 'action' );

	/**
	 * Attributes checked for a script URL anywhere in the value: SVG animation values, which can write
	 * one into another attribute, and inline style, where it can sit inside url().
	 *
	 * @var array
	 */
	const ANIMATION_ATTRIBUTES = array( 'values', 'to', 'from', 'by', 'style' );

	/**
	 * Attributes `data-wp-bind--` may set. Bindings take their value from context the author also
	 * wrote, so binding `href`, `srcdoc` or `innerHTML` would smuggle back what this class removes.
	 *
	 * @var array
	 */
	const BINDABLE_ATTRIBUTES = array( 'hidden', 'disabled', 'checked', 'selected', 'open', 'inert', 'value', 'title', 'alt', 'role', 'tabindex', 'placeholder', 'readonly', 'required', 'width', 'height' );

	/**
	 * A script scheme, once whitespace and control characters are gone.
	 *
	 * @var string
	 */
	const SCRIPT_SCHEME = '(javascript:|vbscript:|data:text/html)';

	/**
	 * The one store a document's directives may use.
	 *
	 * @var string
	 */
	const NAMESPACE = 'surecart/ai-content';

	/**
	 * The document with script removed. `data-wp-*` survives, as the Interactivity API interprets it,
	 * except bindings to attributes that can load or run something.
	 *
	 * @param string $document The authored document.
	 *
	 * @return string
	 */
	public function clean( $document ) {
		// Repeat until stable, so removing one tag cannot splice a new one together (`<scr<script>ipt>`).
		do {
			$before   = (string) $document;
			$document = preg_replace( '#<script\b[^>]*>.*?</script\s*>#is', '', $before );
			$document = (string) preg_replace( '#<script\b[^>]*/?>#i', '', (string) $document );
		} while ( $document !== $before );

		// The tag reader below and a browser disagree inside the first group (foreign content,
		// scripting-on raw text); the rest embed other documents, which WordPress withholds from these
		// authors in posts too. Either way they are shown as text.
		$document = (string) preg_replace( '#<(?=(?:svg|math|noscript|template|xmp|noembed|noframes|plaintext|iframe|frame|frameset|object|embed|applet|portal|link)[\s/>])#i', '&lt;', $document );

		$processor = new \WP_HTML_Tag_Processor( $document );

		while ( $processor->next_tag() ) {
			foreach ( (array) $processor->get_attribute_names_with_prefix( 'on' ) as $handler ) {
				$processor->remove_attribute( $handler );
			}

			foreach ( (array) $processor->get_attribute_names_with_prefix( 'data-wp-bind--' ) as $binding ) {
				if ( ! $this->bindable( $binding ) ) {
					$processor->remove_attribute( $binding );
				}
			}

			// An inline document is never script-free by inspection.
			$processor->remove_attribute( 'srcdoc' );

			// A base URL re-points every relative script; a refresh can navigate to a script URL.
			if ( 'BASE' === $processor->get_tag() ) {
				$processor->remove_attribute( 'href' );
			}

			if ( 'META' === $processor->get_tag() ) {
				$processor->remove_attribute( 'http-equiv' );
			}

			foreach ( self::URL_ATTRIBUTES as $attribute ) {
				if ( $this->carriesScript( $processor->get_attribute( $attribute ), '^' ) ) {
					$processor->remove_attribute( $attribute );
				}
			}

			foreach ( self::ANIMATION_ATTRIBUTES as $attribute ) {
				if ( $this->carriesScript( $processor->get_attribute( $attribute ), '' ) ) {
					$processor->remove_attribute( $attribute );
				}
			}
		}

		return $processor->get_updated_html();
	}

	/**
	 * Clean one stretch of markup that is emitted on its own, between two elements. clean() reads a
	 * whole document, which is not how it reaches the page: what an element renders sits in between.
	 *
	 * @param string $html The markup between two elements.
	 * @return string
	 */
	public function fragment( $html ) {
		return $this->scope( $this->clean( $this->escapeUnfinished( (string) $html ) ) );
	}

	/**
	 * Escape a tag the markup never finishes. A browser finishes it with whatever follows, handlers
	 * and all, while the tag reader never visits it, so it stays text.
	 *
	 * @param string $html The markup.
	 * @return string
	 */
	protected function escapeUnfinished( $html ) {
		$pieces = explode( '<', $html );
		$count  = count( $pieces );

		// Every `<` from the unfinished tag on is inside it. The tail doubles, so markup that is
		// nothing but `<` costs a handful of parses rather than one each.
		for ( $tail = 1; $tail < 2 * ( $count - 1 ) && $this->unfinished( $html ); $tail *= 2 ) {
			$kept = max( 1, $count - $tail );
			$html = implode( '<', array_slice( $pieces, 0, $kept ) ) . '&lt;' . implode( '&lt;', array_slice( $pieces, $kept ) );
		}

		return $html;
	}

	/**
	 * Whether the markup ends inside a tag, comment or raw-text element.
	 *
	 * @param string $html The markup.
	 * @return bool
	 */
	protected function unfinished( $html ) {
		$processor = new \WP_HTML_Tag_Processor( $html );

		while ( $processor->next_token() ) {
			continue;
		}

		return $processor->paused_at_incomplete_token();
	}

	/**
	 * Keep directives inside the document's own store. An unqualified `actions.x` resolves against the
	 * nearest `data-wp-interactive`, which on a product page is the cart's, so every reference is pinned.
	 * Separate from clean(): pinning is not removal, and must not raise the script warning.
	 *
	 * @param string $document The document.
	 * @return string
	 */
	public function scope( $document ) {
		$processor = new \WP_HTML_Tag_Processor( (string) $document );

		while ( $processor->next_tag() ) {
			$this->scopeDirectives( $processor );
		}

		return $processor->get_updated_html();
	}

	/**
	 * Pin or drop the directives on the current tag.
	 *
	 * @param \WP_HTML_Tag_Processor $processor The processor, on the current tag.
	 * @return void
	 */
	protected function scopeDirectives( $processor ) {
		$interactive = $processor->get_attribute( 'data-wp-interactive' );

		if ( is_string( $interactive ) ) {
			$decoded = json_decode( $interactive, true );

			if ( self::NAMESPACE !== ( is_array( $decoded ) ? ( $decoded['namespace'] ?? '' ) : trim( $interactive ) ) ) {
				$processor->remove_attribute( 'data-wp-interactive' );
			}
		}

		foreach ( (array) $processor->get_attribute_names_with_prefix( 'data-wp-' ) as $name ) {
			$value = $processor->get_attribute( $name );

			// Context and keys hold data, not references.
			if ( ! is_string( $value ) || preg_match( '#^data-wp-(interactive|context|key|each-key|router-region)#', $name ) ) {
				continue;
			}

			if ( false === strpos( $value, '::' ) ) {
				$processor->set_attribute( $name, self::NAMESPACE . '::' . $value );
			} elseif ( 0 !== strpos( $value, self::NAMESPACE . '::' ) ) {
				$processor->remove_attribute( $name );
			}
		}
	}

	/**
	 * Whether a `data-wp-bind--` directive targets a harmless attribute.
	 *
	 * @param string $binding The directive, e.g. `data-wp-bind--aria-expanded` or `data-wp-bind--hidden---menu`.
	 *
	 * @return bool
	 */
	protected function bindable( $binding ) {
		$target = strtolower( explode( '---', substr( $binding, strlen( 'data-wp-bind--' ) ) )[0] );

		// A bound `data-wp-bind--href` is server-rendered as a directive of its own, which binds href.
		if ( 0 === strpos( $target, 'data-wp-' ) ) {
			return false;
		}

		return in_array( $target, self::BINDABLE_ATTRIBUTES, true )
			|| 0 === strpos( $target, 'aria-' )
			|| 0 === strpos( $target, 'data-' );
	}

	/**
	 * Whether an attribute value holds a script URL.
	 *
	 * @param mixed  $value  The attribute value.
	 * @param string $anchor `^` to match only at the start, '' to match anywhere (a `values` list).
	 *
	 * @return bool
	 */
	protected function carriesScript( $value, $anchor ) {
		// Browsers ignore whitespace and control characters inside a scheme (`java&#9;script:`).
		return is_string( $value ) && preg_match( '#' . $anchor . self::SCRIPT_SCHEME . '#i', preg_replace( '#[\x00-\x20]+#', '', $value ) );
	}
}
