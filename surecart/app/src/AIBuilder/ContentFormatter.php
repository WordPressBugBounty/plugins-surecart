<?php

namespace SureCart\AIBuilder;

/**
 * Re-indents a document so a person can read it.
 *
 * Never breaks around inline elements (a newline there renders as a space) and returns the
 * original untouched if the result's content differs from it in any way.
 */
class ContentFormatter {
	/**
	 * Elements whose contents must be emitted exactly as written.
	 *
	 * @var array
	 */
	const VERBATIM = array( 'PRE' );

	/**
	 * Atomic elements whose contents the tag processor decodes, so they must be re-escaped.
	 *
	 * @var array
	 */
	const ESCAPABLE_TEXT = array( 'TEXTAREA', 'TITLE' );

	/**
	 * Elements kept on one line with their neighbours, since a break beside them renders a space.
	 *
	 * @var array
	 */
	const INLINE = array(
		'A',
		'ABBR',
		'B',
		'BDI',
		'BDO',
		'BR',
		'BUTTON',
		'CITE',
		'CODE',
		'DEL',
		'EM',
		'I',
		'IMG',
		'INS',
		'KBD',
		'LABEL',
		'MARK',
		'PICTURE',
		'Q',
		'S',
		'SAMP',
		'SMALL',
		'SPAN',
		'STRONG',
		'SUB',
		'SUP',
		'SVG',
		'TIME',
		'U',
		'VAR',
		'WBR',
	);

	/**
	 * One indent level.
	 *
	 * @var string
	 */
	const INDENT = "\t";

	/**
	 * Format a document, or return it unchanged if the result would not be identical content.
	 *
	 * @param string $document The authored document.
	 *
	 * @return string
	 */
	public function format( $document ) {
		$document = (string) $document;

		if ( '' === trim( $document ) ) {
			return $document;
		}

		$formatted = $this->rebuild( $document );

		if ( null === $formatted || ! $this->sameContent( $document, $formatted ) ) {
			return $document;
		}

		return $formatted;
	}

	/**
	 * Walk the document and re-emit it with indentation.
	 *
	 * @param string $document The authored document.
	 *
	 * @return string|null Null when the document could not be walked.
	 */
	protected function rebuild( $document ) {
		$processor = new \WP_HTML_Tag_Processor( $document );

		$out      = '';
		$depth    = 0;
		$verbatim = 0;
		$inline   = 0;
		$at_line  = true;
		$in_flow  = false;
		$opened   = array();
		$space    = false;

		while ( $processor->next_token() ) {
			$type = (string) $processor->get_token_type();

			if ( '#tag' === $type ) {
				$tag    = (string) $processor->get_tag();
				$closer = $processor->is_tag_closer();
				$void   = in_array( $tag, ContentStructure::VOID_ELEMENTS, true ) || $processor->has_self_closing_flag();

				if ( $verbatim > 0 ) {
					if ( $closer && in_array( $tag, self::VERBATIM, true ) ) {
						--$verbatim;
						$out .= $this->tag( $processor, $tag, true, false );
						$out .= "\n";
						$at_line = true;
						continue;
					}

					$out .= $this->tag( $processor, $tag, $closer, $void );
					continue;
				}

				$breaks = ! in_array( $tag, self::INLINE, true ) && 0 === $inline;

				if ( $closer ) {
					$depth = max( 0, $depth - 1 );

					if ( in_array( $tag, self::INLINE, true ) ) {
						--$inline;
					}

					// An element that never broke its line closes on it: `<h2>Hi</h2>`.
					$start = (int) array_pop( $opened );

					if ( $breaks && ! $at_line && false !== strpos( $out, "\n", $start ) ) {
						$out    .= "\n";
						$at_line = true;
					}

					if ( $at_line ) {
						$out .= $this->pad( $depth );
					}

					$out  .= ( $space && ! $breaks ? ' ' : '' ) . $this->tag( $processor, $tag, true, false );
					$space = false;

					if ( $breaks ) {
						$out    .= "\n";
						$at_line = true;
						$in_flow = false;
					} else {
						$at_line = false;
						$in_flow = true;
					}

					continue;
				}

				if ( $breaks && ! $at_line ) {
					$out    .= "\n";
					$at_line = true;
				}

				if ( $at_line ) {
					$out .= $this->pad( $depth );
				}

				$out    .= ( $space && ! $breaks ? ' ' : '' ) . $this->tag( $processor, $tag, false, $void );
				$space   = false;
				$in_flow = ! $breaks;

				if ( in_array( $tag, ContentStructure::ATOMIC_ELEMENTS, true ) ) {
					$text = (string) $processor->get_modifiable_text();

					$out    .= ( in_array( $tag, self::ESCAPABLE_TEXT, true ) ? esc_html( $text ) : $text )
						. $this->tag( $processor, $tag, true, false ) . "\n";
					$at_line = true;
					continue;
				}

				if ( in_array( $tag, self::VERBATIM, true ) && ! $void ) {
					++$verbatim;
					$at_line = false;
					continue;
				}

				if ( ! $void ) {
					++$depth;
					$opened[] = strlen( $out );

					if ( in_array( $tag, self::INLINE, true ) ) {
						++$inline;
					}
				}

				if ( $breaks && $void ) {
					$out    .= "\n";
					$at_line = true;
				} else {
					$at_line = false;
				}

				continue;
			}

			if ( '#text' === $type ) {
				$text = (string) $processor->get_modifiable_text();

				if ( $verbatim > 0 ) {
					$out    .= $text;
					$at_line = false;
					continue;
				}

				// Whitespace beside inline content renders as one space; it is held until the next inline
				// token, so it never trails a line or leads one.
				$text  = preg_replace( '/\s+/', ' ', $text );
				$core  = trim( $text );
				$space = $space || ( $in_flow && ! $at_line && ' ' === substr( $text, 0, 1 ) );

				if ( '' === $core ) {
					continue;
				}

				if ( $at_line ) {
					$out .= $this->pad( $depth );
				}

				$out    .= ( $space ? ' ' : '' ) . $core;
				$space   = ' ' === substr( $text, -1 );
				$at_line = false;
				$in_flow = true;
				continue;
			}

			if ( '#comment' === $type ) {
				if ( ! $at_line ) {
					$out .= "\n";
				}

				$out    .= $this->pad( $depth ) . '<!--' . $processor->get_modifiable_text() . "-->\n";
				$at_line = true;
				$in_flow = false;
				$space   = false;
			}
		}

		return $this->closeEmptyElements( $out );
	}

	/**
	 * Put an element with no content back on one line, as most sc-* elements are.
	 *
	 * @param string $html The formatted document.
	 *
	 * @return string
	 */
	protected function closeEmptyElements( $html ) {
		return (string) preg_replace(
			'#(<([a-z][a-z0-9-]*)\b[^>]*[^/]>)\n[ \t]*(</\2>)#',
			'$1$3',
			$html
		);
	}

	/**
	 * Rebuild one tag from the processor's view of it.
	 *
	 * @param \WP_HTML_Tag_Processor $processor The processor, positioned on the tag.
	 * @param string                 $tag       The tag name.
	 * @param bool                   $closer    Whether this is a closing tag.
	 * @param bool                   $void      Whether the element is void or self-closed.
	 *
	 * @return string
	 */
	protected function tag( $processor, $tag, $closer, $void ) {
		$name = strtolower( $tag );

		if ( $closer ) {
			return '</' . $name . '>';
		}

		$out = '<' . $name;

		foreach ( (array) $processor->get_attribute_names_with_prefix( '' ) as $attribute ) {
			$value = $processor->get_attribute( $attribute );

			// A valueless attribute stays valueless.
			$out .= true === $value
				? ' ' . $attribute
				: ' ' . $attribute . '="' . esc_attr( (string) $value ) . '"';
		}

		return $out . ( $void && ! in_array( $tag, ContentStructure::VOID_ELEMENTS, true ) ? ' />' : '>' );
	}

	/**
	 * Indentation for a depth.
	 *
	 * @param int $depth The depth.
	 *
	 * @return string
	 */
	protected function pad( $depth ) {
		return str_repeat( self::INDENT, max( 0, $depth ) );
	}

	/**
	 * Whether two documents carry the same content, ignoring whitespace between tags.
	 *
	 * @param string $before The original.
	 * @param string $after  The formatted version.
	 *
	 * @return bool
	 */
	protected function sameContent( $before, $after ) {
		return $this->fingerprint( $before ) === $this->fingerprint( $after );
	}

	/**
	 * A fingerprint of what a document renders, blind to whitespace that never renders.
	 *
	 * @param string $document The document.
	 *
	 * @return string
	 */
	protected function fingerprint( $document ) {
		$processor = new \WP_HTML_Tag_Processor( (string) $document );
		$parts     = array();
		$verbatim  = 0;

		while ( $processor->next_token() ) {
			$type = (string) $processor->get_token_type();

			if ( '#tag' === $type ) {
				$tag = (string) $processor->get_tag();

				if ( in_array( $tag, self::VERBATIM, true ) ) {
					$verbatim = $processor->is_tag_closer() ? max( 0, $verbatim - 1 ) : $verbatim + 1;
				}

				$parts[] = array(
					'flow'  => in_array( $tag, self::INLINE, true ),
					'value' => ( $processor->is_tag_closer() ? '/' : '' ) . strtolower( $tag ) . ':' . $this->attributeFingerprint( $processor ),
				);

				if ( in_array( $tag, ContentStructure::ATOMIC_ELEMENTS, true ) ) {
					$parts[] = array(
						'flow'  => false,
						'value' => 't:' . $processor->get_modifiable_text(),
					);
				}

				continue;
			}

			if ( '#text' === $type ) {
				$text = (string) $processor->get_modifiable_text();

				$parts[] = array(
					'text'  => true,
					'flow'  => true,
					'value' => $verbatim > 0 ? $text : preg_replace( '/\s+/', ' ', $text ),
					'pre'   => $verbatim > 0,
				);

				continue;
			}

			if ( '#comment' === $type ) {
				$parts[] = array(
					'flow'  => false,
					'value' => 'c:' . trim( (string) $processor->get_modifiable_text() ),
				);
			}
		}

		$values = array();

		foreach ( $parts as $i => $part ) {
			if ( empty( $part['text'] ) ) {
				$values[] = $part['value'];
				continue;
			}

			$text = $part['value'];

			// Whitespace against a block boundary never renders; beside inline content it does.
			if ( empty( $part['pre'] ) ) {
				$text = empty( $parts[ $i - 1 ]['flow'] ) ? ltrim( $text ) : $text;
				$text = empty( $parts[ $i + 1 ]['flow'] ) ? rtrim( $text ) : $text;
			}

			if ( '' !== $text ) {
				$values[] = 't:' . $text;
			}
		}

		return implode( '|', $values );
	}

	/**
	 * A stable fingerprint of a tag's attributes.
	 *
	 * @param \WP_HTML_Tag_Processor $processor The processor, positioned on the tag.
	 *
	 * @return string
	 */
	protected function attributeFingerprint( $processor ) {
		$attributes = array();

		foreach ( (array) $processor->get_attribute_names_with_prefix( '' ) as $attribute ) {
			$value                    = $processor->get_attribute( $attribute );
			$attributes[ $attribute ] = true === $value ? '' : (string) $value;
		}

		ksort( $attributes );

		return wp_json_encode( $attributes );
	}
}
