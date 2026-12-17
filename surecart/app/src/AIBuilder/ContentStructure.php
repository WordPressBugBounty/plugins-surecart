<?php

namespace SureCart\AIBuilder;

/**
 * Reads a document's whole structure (sc-* elements, plain HTML and copy) and edits it in place.
 *
 * Uses `WP_HTML_Tag_Processor` rather than `WP_HTML_Processor`, because the lexer never rejects
 * markup the full parser does not model.
 */
class ContentStructure {
	/**
	 * Elements that never have children, so they must not open a depth level.
	 *
	 * @var array
	 */
	const VOID_ELEMENTS = array(
		'AREA',
		'BASE',
		'BR',
		'COL',
		'EMBED',
		'HR',
		'IMG',
		'INPUT',
		'LINK',
		'META',
		'SOURCE',
		'TRACK',
		'WBR',
	);

	/**
	 * Elements whose text is offered as editable copy.
	 *
	 * @var array
	 */
	const TEXT_ELEMENTS = array(
		'H1',
		'H2',
		'H3',
		'H4',
		'H5',
		'H6',
		'P',
		'A',
		'BUTTON',
		'SPAN',
		'STRONG',
		'EM',
		'LI',
		'FIGCAPTION',
		'LABEL',
		'SMALL',
	);

	/**
	 * Containers whose text is never copy.
	 *
	 * @var array
	 */
	const OPAQUE_ELEMENTS = array( 'STYLE', 'SCRIPT', 'TEMPLATE' );

	/**
	 * Elements the tag processor returns as one token, contents included, without visiting a closer.
	 *
	 * @var array
	 */
	const ATOMIC_ELEMENTS = array( 'IFRAME', 'NOEMBED', 'NOFRAMES', 'SCRIPT', 'STYLE', 'TEXTAREA', 'TITLE', 'XMP' );

	/**
	 * The vocabulary.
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
		$this->vocabulary = $vocabulary ? $vocabulary : new ContentVocabulary();
	}

	/**
	 * Walk a document into a flat, depth-tagged node list whose indexes the edit methods address.
	 *
	 * @param string $document The authored document.
	 *
	 * @return array
	 */
	public function nodes( $document ) {
		$document = (string) $document;

		if ( '' === trim( $document ) ) {
			return array();
		}

		$processor  = new \WP_HTML_Tag_Processor( $document );
		$nodes      = array();
		$depth      = 0;
		$sc_index   = 0;
		$text_index = 0;

		while ( $processor->next_token() ) {
			$type = $processor->get_token_type();

			if ( '#tag' === $type ) {
				$tag = (string) $processor->get_tag();

				if ( $processor->is_tag_closer() ) {
					$depth = max( 0, $depth - 1 );
					continue;
				}

				$is_sc  = 0 === strpos( strtolower( $tag ), ContentVocabulary::TAG_PREFIX );
				$nodes[] = $this->tagNode( $processor, $tag, $depth, $is_sc, $sc_index );

				if ( $is_sc ) {
					++$sc_index;
				}

				$childless = in_array( $tag, self::VOID_ELEMENTS, true )
					|| in_array( $tag, self::ATOMIC_ELEMENTS, true );

				if ( ! $childless && ! $processor->has_self_closing_flag() ) {
					++$depth;
				}

				continue;
			}

			if ( '#text' === $type ) {
				$node = $this->textNode( $processor, $depth, $text_index, $nodes );

				if ( $node ) {
					$nodes[] = $node;
					++$text_index;
				}
			}
		}

		return $nodes;
	}

	/**
	 * Tags a line of copy can be changed between: prose that never nests inside itself.
	 *
	 * @var array
	 */
	const PROSE_TAGS = array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p' );

	/**
	 * Marks the element being retagged, for the length of one rewrite.
	 *
	 * @var string
	 */
	const RETAG_ATTRIBUTE = 'data-sc-retag';

	/**
	 * Change the element a line of copy sits in, keeping the copy and its attributes.
	 *
	 * @param string $document   The authored document.
	 * @param int    $text_index The copy node's index.
	 * @param string $tag        The tag to change to.
	 *
	 * @return string|\WP_Error
	 */
	public function setTag( $document, $text_index, $tag ) {
		$document = (string) $document;
		$tag      = strtolower( trim( (string) $tag ) );

		if ( ! in_array( $tag, self::PROSE_TAGS, true ) ) {
			return new \WP_Error(
				'unsupported_tag',
				sprintf(
					// translators: %s is the list of tags that can be used.
					__( 'Copy can be changed to %s only.', 'surecart' ),
					implode( ', ', self::PROSE_TAGS )
				),
				array( 'status' => 400 )
			);
		}

		$parent = $this->parentOfText( $document, (int) $text_index );

		if ( null === $parent ) {
			return new \WP_Error( 'unknown_copy', __( 'That line of copy is not in the document.', 'surecart' ), array( 'status' => 404 ) );
		}

		$from = strtolower( $parent['tag'] );

		if ( ! in_array( $from, self::PROSE_TAGS, true ) ) {
			return new \WP_Error(
				'unsupported_source',
				sprintf(
					// translators: %s is the element the copy currently sits in.
					__( 'This copy is inside a <%s>, which is not a heading or a paragraph. Only those can be changed.', 'surecart' ),
					$from
				),
				array( 'status' => 400 )
			);
		}

		if ( $from === $tag ) {
			return $document;
		}

		$marked = $this->markElement( $document, (int) $text_index );

		if ( is_wp_error( $marked ) ) {
			return $marked;
		}

		return $this->rename( $marked['html'], $from, $tag );
	}

	/**
	 * Inline markup a line of copy may carry; styling belongs to the document's stylesheet.
	 *
	 * @var array
	 */
	const COPY_HTML = array(
		'strong' => array(),
		'em'     => array(),
		'a'      => array(
			'href'   => true,
			'title'  => true,
			'target' => true,
			'rel'    => true,
		),
		'br'     => array(),
	);

	/**
	 * Replace a line of copy, keeping only inline markup.
	 *
	 * @param string $document   The authored document.
	 * @param int    $text_index The copy node's index.
	 * @param string $html       The replacement copy.
	 *
	 * @return string|\WP_Error
	 */
	public function setCopy( $document, $text_index, $html ) {
		$marked = $this->markElement( (string) $document, (int) $text_index );

		if ( is_wp_error( $marked ) ) {
			return $marked;
		}

		$bounds = $this->bounds( $marked['html'], $marked['tag'] );

		if ( is_wp_error( $bounds ) ) {
			return $bounds;
		}

		// Untrusted input from any editor-level user: keep only the inline set.
		$html = wp_kses( (string) $html, self::COPY_HTML );

		// Inner content first: replacing the start tag would move the end tag this measured.
		$document = substr_replace(
			$marked['html'],
			$html,
			$bounds['open_end'],
			$bounds['close_start'] - $bounds['open_end']
		);

		$bounds = $this->bounds( $document, $marked['tag'] );

		if ( is_wp_error( $bounds ) ) {
			return $bounds;
		}

		return substr_replace(
			$document,
			$this->unmark( $bounds['open_text'] ),
			$bounds['open_start'],
			strlen( $bounds['open_text'] )
		);
	}

	/**
	 * Mark the element holding a line of copy, so a rewrite can find exactly it.
	 *
	 * @param string $document   The authored document.
	 * @param int    $text_index The copy node's index.
	 *
	 * @return array|\WP_Error `html` with the element marked, and its `tag`.
	 */
	protected function markElement( $document, $text_index ) {
		$parent = $this->parentOfText( $document, $text_index );

		if ( null === $parent ) {
			return new \WP_Error( 'unknown_copy', __( 'That line of copy is not in the document.', 'surecart' ), array( 'status' => 404 ) );
		}

		$processor = new \WP_HTML_Tag_Processor( $document );
		$ordinal   = -1;

		while ( $processor->next_token() ) {
			if ( '#tag' !== $processor->get_token_type() || $processor->is_tag_closer() ) {
				continue;
			}

			++$ordinal;

			if ( $ordinal === $parent['ordinal'] ) {
				$processor->set_attribute( self::RETAG_ATTRIBUTE, '1' );

				return array(
					'html' => $processor->get_updated_html(),
					'tag'  => strtolower( (string) $parent['tag'] ),
				);
			}
		}

		return new \WP_Error( 'unknown_copy', __( 'That line of copy is not in the document.', 'surecart' ), array( 'status' => 404 ) );
	}

	/**
	 * The element a line of copy sits in, derived from `nodes()` so indexes agree.
	 *
	 * @param string $document   The authored document.
	 * @param int    $text_index The copy node's index.
	 *
	 * @return array|null `ordinal` among open tags, and `tag`.
	 */
	protected function parentOfText( $document, $text_index ) {
		$ordinal = -1;
		$element = null;

		foreach ( $this->nodes( $document ) as $node ) {
			if ( 'text' !== $node['kind'] ) {
				++$ordinal;
				$element = array(
					'ordinal' => $ordinal,
					'tag'     => (string) $node['tag'],
				);

				continue;
			}

			if ( (int) $node['textIndex'] === (int) $text_index ) {
				return $element;
			}
		}

		return null;
	}

	/**
	 * Where the marked element begins and ends; the tag processor exposes no byte offsets.
	 *
	 * @param string $html The document, with one element marked.
	 * @param string $tag  The marked element's tag.
	 *
	 * @return array|\WP_Error Offsets: `open_start`, `open_text`, `open_end`, `close_start`, `close_len`.
	 */
	protected function bounds( $html, $tag ) {
		$marker = '#<' . preg_quote( $tag, '#' ) . '\b[^>]*\s' . preg_quote( self::RETAG_ATTRIBUTE, '#' ) . '="1"[^>]*>#i';

		if ( ! preg_match( $marker, $html, $open, PREG_OFFSET_CAPTURE ) ) {
			return new \WP_Error( 'copy_not_found', __( 'That line of copy could not be found to change.', 'surecart' ), array( 'status' => 404 ) );
		}

		$open_text  = $open[0][0];
		$open_start = (int) $open[0][1];
		$open_end   = $open_start + strlen( $open_text );

		// Counted, so a malformed document is left alone rather than half rewritten.
		$depth  = 1;
		$cursor = $open_end;

		while ( $depth > 0 ) {
			if ( ! preg_match( '#</?' . preg_quote( $tag, '#' ) . '\b[^>]*>#i', $html, $next, PREG_OFFSET_CAPTURE, $cursor ) ) {
				return new \WP_Error( 'unbalanced_copy', __( 'That line of copy has no matching end tag, so it was left as it is.', 'surecart' ), array( 'status' => 400 ) );
			}

			$at = (int) $next[0][1];

			if ( '/' === substr( $html, $at + 1, 1 ) ) {
				--$depth;

				if ( 0 === $depth ) {
					return array(
						'open_start'  => $open_start,
						'open_text'   => $open_text,
						'open_end'    => $open_end,
						'close_start' => $at,
						'close_len'   => strlen( $next[0][0] ),
					);
				}
			} else {
				++$depth;
			}

			$cursor = $at + strlen( $next[0][0] );
		}

		return new \WP_Error( 'unbalanced_copy', __( 'That line of copy has no matching end tag, so it was left as it is.', 'surecart' ), array( 'status' => 400 ) );
	}

	/**
	 * The start tag without its mark.
	 *
	 * @param string $open_text The marked start tag.
	 * @param string $tag       The tag to use, or '' to keep the current one.
	 *
	 * @return string
	 */
	protected function unmark( $open_text, $tag = '' ) {
		$open = '' === $tag
			? $open_text
			: (string) preg_replace( '#^<[a-z0-9-]+#i', '<' . $tag, $open_text );

		return (string) preg_replace( '#\s' . preg_quote( self::RETAG_ATTRIBUTE, '#' ) . '="1"#i', '', $open );
	}

	/**
	 * Rename the marked element and its matching end tag.
	 *
	 * @param string $html The document, with one element marked.
	 * @param string $from The current tag.
	 * @param string $to   The tag to use.
	 *
	 * @return string|\WP_Error
	 */
	protected function rename( $html, $from, $to ) {
		$bounds = $this->bounds( $html, $from );

		if ( is_wp_error( $bounds ) ) {
			return $bounds;
		}

		// End tag first: rewriting the start tag would move everything after it.
		$html = substr_replace( $html, '</' . $to . '>', $bounds['close_start'], $bounds['close_len'] );

		return substr_replace( $html, $this->unmark( $bounds['open_text'], $to ), $bounds['open_start'], strlen( $bounds['open_text'] ) );
	}

	/**
	 * Add `sc-doc-*` marker classes so a click in the rendered preview maps back to its node.
	 *
	 * Classes, because `class` is the only attribute an `sc-*` element carries through compilation.
	 *
	 * @param string $document The authored document.
	 *
	 * @return string
	 */
	public function annotate( $document ) {
		$document = (string) $document;
		$nodes    = $this->nodes( $document );

		if ( empty( $nodes ) ) {
			return $document;
		}

		$markers   = array();
		$ordinal   = -1;
		$element   = null;
		$svg_depth = null;

		foreach ( $nodes as $node ) {
			if ( 'text' !== $node['kind'] ) {
				++$ordinal;
				$element = $ordinal;

				// An icon is one thing to point at; the paths inside it are not.
				if ( null !== $svg_depth && $node['depth'] <= $svg_depth ) {
					$svg_depth = null;
				}

				$in_svg = null !== $svg_depth;

				if ( ! $in_svg && 'svg' === strtolower( (string) $node['tag'] ) ) {
					$svg_depth = $node['depth'];
				}

				if ( 0 === strpos( strtolower( (string) $node['tag'] ), ContentVocabulary::TAG_PREFIX ) ) {
					$markers[ $ordinal ][] = 'sc-doc-el-' . (int) $node['scIndex'];
				} elseif ( ! $in_svg && $this->isBox( $node['tag'] ) ) {
					// Layout has no settings to edit, but it is what an AI note is usually about.
					$markers[ $ordinal ][] = 'sc-doc-box-' . $ordinal;
				}

				continue;
			}

			// Copy belongs to the element that contains it. Only the first run of an element is
			// marked: a click has to resolve to one node, and the outline still reaches the rest.
			if ( empty( $node['editable'] ) || null === $element ) {
				continue;
			}

			$already = implode( ' ', $markers[ $element ] ?? array() );

			if ( false === strpos( $already, 'sc-doc-text-' ) ) {
				$markers[ $element ][] = 'sc-doc-text-' . (int) $node['textIndex'];
			}
		}

		if ( empty( $markers ) ) {
			return $document;
		}

		$processor = new \WP_HTML_Tag_Processor( $document );
		$ordinal   = -1;

		while ( $processor->next_token() ) {
			if ( '#tag' !== $processor->get_token_type() || $processor->is_tag_closer() ) {
				continue;
			}

			++$ordinal;

			foreach ( $markers[ $ordinal ] ?? array() as $class ) {
				$processor->add_class( $class );
			}
		}

		return $processor->get_updated_html();
	}

	/**
	 * Inline elements, never box-marked so a click inside a line resolves to the line.
	 *
	 * @var array
	 */
	const INLINE_ELEMENTS = array( 'A', 'ABBR', 'B', 'CODE', 'EM', 'I', 'LABEL', 'MARK', 'S', 'SMALL', 'SPAN', 'STRONG', 'SUB', 'SUP', 'TIME', 'U' );

	/**
	 * Whether a plain element can be selected as a layout box: a block that holds content.
	 *
	 * @param string $tag The tag name.
	 *
	 * @return bool
	 */
	protected function isBox( $tag ) {
		$tag = strtoupper( (string) $tag );

		return ! in_array( $tag, self::VOID_ELEMENTS, true )
			&& ! in_array( $tag, self::OPAQUE_ELEMENTS, true )
			&& ! in_array( $tag, self::INLINE_ELEMENTS, true );
	}

	/**
	 * The ordinals of the elements enclosing one element, nearest first.
	 *
	 * @param string $document The authored document.
	 * @param int    $ordinal  The element's position among start tags, as `nodes()` counts them.
	 *
	 * @return int[]
	 */
	public function ancestors( $document, $ordinal ) {
		$processor = new \WP_HTML_Tag_Processor( (string) $document );
		$open      = array();
		$seen      = -1;

		while ( $processor->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tag = (string) $processor->get_tag();

			if ( $processor->is_tag_closer() ) {
				array_pop( $open );
				continue;
			}

			if ( ++$seen === (int) $ordinal ) {
				return array_reverse( $open );
			}

			$childless = in_array( $tag, self::VOID_ELEMENTS, true )
				|| in_array( $tag, self::ATOMIC_ELEMENTS, true )
				|| $processor->has_self_closing_flag();

			if ( ! $childless ) {
				$open[] = $seen;
			}
		}

		return array();
	}

	/**
	 * The longest an anchor may grow before an element counts as indistinguishable.
	 *
	 * @var int
	 */
	const ANCHOR_MAX = 600;

	/**
	 * A snippet starting at one element that occurs exactly once, for `patch-content` to target.
	 *
	 * @param string $document The authored document.
	 * @param int    $ordinal  The element's position among start tags, as `nodes()` counts them.
	 *
	 * @return string|null Null when the element repeats identically, which no snippet can tell apart.
	 */
	public function anchor( $document, $ordinal ) {
		$document  = (string) $document;
		$processor = new \WP_HTML_Tag_Processor( $document );
		$seen      = -1;
		$tag       = '';

		while ( $processor->next_token() ) {
			if ( '#tag' !== $processor->get_token_type() || $processor->is_tag_closer() ) {
				continue;
			}

			if ( ++$seen === (int) $ordinal ) {
				$tag = strtolower( (string) $processor->get_tag() );
				$processor->set_attribute( self::RETAG_ATTRIBUTE, '1' );
				break;
			}
		}

		if ( '' === $tag ) {
			return null;
		}

		$marked = $processor->get_updated_html();

		if ( in_array( strtoupper( $tag ), self::VOID_ELEMENTS, true ) ) {
			$pattern = '#<' . preg_quote( $tag, '#' ) . '\b[^>]*\s' . preg_quote( self::RETAG_ATTRIBUTE, '#' ) . '="1"[^>]*>#i';
			$open    = preg_match( $pattern, $marked, $found ) ? $this->unmark( $found[0] ) : '';
			$outer   = $open;
		} else {
			$bounds = $this->bounds( $marked, $tag );
			$open   = is_wp_error( $bounds ) ? '' : $this->unmark( $bounds['open_text'] );
			$outer  = is_wp_error( $bounds )
				? ''
				: $open . substr( $marked, $bounds['open_end'], $bounds['close_start'] + $bounds['close_len'] - $bounds['open_end'] );
		}

		// Rebuilt from a marked copy, so confirm it is really the author's text before trusting it.
		if ( '' === $outer || false === strpos( $document, $outer ) ) {
			return null;
		}

		$length = strlen( $open );
		$size   = strlen( $outer );

		while ( true ) {
			// Back off to a character boundary, so a snippet never ends inside a multibyte
			// character. By hand: WordPress does not polyfill mb_strcut().
			$cut = $length;

			while ( $cut < $size && 0x80 === ( ord( $outer[ $cut ] ) & 0xC0 ) ) {
				--$cut;
			}

			$snippet = substr( $outer, 0, $cut );

			if ( 1 === substr_count( $document, $snippet ) ) {
				// Finish the line, so the prompt does not show a word cut in half. A longer
				// string from the same start is still unique.
				$line_end = strpos( $outer, "\n", strlen( $snippet ) );

				return false !== $line_end && $line_end - strlen( $snippet ) <= 120
					? substr( $outer, 0, $line_end )
					: $snippet;
			}

			if ( $length >= strlen( $outer ) || $length >= self::ANCHOR_MAX ) {
				return null;
			}

			$length = min( strlen( $outer ), $length + 40 );
		}
	}

	/**
	 * Replace one text node's content, leaving the rest of the document byte-identical.
	 *
	 * @param string $document   The authored document.
	 * @param int    $text_index The text node's `textIndex` in `nodes()`.
	 * @param string $text       The replacement copy.
	 *
	 * @return string
	 */
	public function setText( $document, $text_index, $text ) {
		$document  = (string) $document;
		$processor = new \WP_HTML_Tag_Processor( $document );
		$seen      = 0;

		while ( $processor->next_token() ) {
			if ( '#text' !== $processor->get_token_type() || '' === trim( (string) $processor->get_modifiable_text() ) ) {
				continue;
			}

			if ( $seen === (int) $text_index ) {
				$processor->set_modifiable_text( (string) $text );
				return $processor->get_updated_html();
			}

			++$seen;
		}

		return $document;
	}

	/**
	 * Build a node for an opening tag.
	 *
	 * @param \WP_HTML_Tag_Processor $processor The processor, positioned on the tag.
	 * @param string                 $tag       The tag name.
	 * @param int                    $depth     Current depth.
	 * @param bool                   $is_sc     Whether this is a SureCart element.
	 * @param int                    $sc_index  Index among SureCart elements.
	 *
	 * @return array
	 */
	protected function tagNode( $processor, $tag, $depth, $is_sc, $sc_index ) {
		$lower = strtolower( $tag );

		$node = array(
			'kind'  => $is_sc ? 'sc' : 'html',
			'tag'   => $lower,
			'depth' => $depth,
			'class' => (string) ( $processor->get_attribute( 'class' ) ?? '' ),
		);

		if ( ! $is_sc ) {
			return $node;
		}

		$element = $this->vocabulary->get( $lower );

		$node['scIndex'] = $sc_index;
		$node['known']   = (bool) $element;
		$node['title']   = $element['title'] ?? '';

		return $node;
	}

	/**
	 * Build a node for a text token, or null when it is not copy.
	 *
	 * @param \WP_HTML_Tag_Processor $processor  The processor, positioned on the text.
	 * @param int                    $depth      Current depth.
	 * @param int                    $text_index Index among copy text nodes.
	 * @param array                  $nodes      Nodes so far, to find the containing element.
	 *
	 * @return array|null
	 */
	protected function textNode( $processor, $depth, $text_index, $nodes ) {
		$text = (string) $processor->get_modifiable_text();

		if ( '' === trim( $text ) ) {
			return null;
		}

		$parent   = $this->lastTag( $nodes );
		$editable = $parent && in_array( strtoupper( $parent ), self::TEXT_ELEMENTS, true );

		return array(
			'kind'      => 'text',
			'tag'       => $parent ? $parent : '',
			'depth'     => $depth,
			'text'      => $text,
			'textIndex' => $text_index,
			'editable'  => $editable,
		);
	}

	/**
	 * The tag of the most recent element node.
	 *
	 * @param array $nodes Nodes so far.
	 *
	 * @return string|null
	 */
	protected function lastTag( $nodes ) {
		for ( $i = count( $nodes ) - 1; $i >= 0; $i-- ) {
			if ( 'text' !== $nodes[ $i ]['kind'] ) {
				return $nodes[ $i ]['tag'];
			}
		}

		return null;
	}
}
