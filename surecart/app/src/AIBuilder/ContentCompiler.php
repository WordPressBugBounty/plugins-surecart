<?php

namespace SureCart\AIBuilder;

use SureCart\AIBuilder\Rules\ListBudgetRule;
use SureCart\AIBuilder\Rules\RuleSet;
use SureCart\AIBuilder\Rules\ScriptSanitizer;
use SureCart\Models\Blocks\ProductListBlock;

/**
 * Compiles an AI Content Builder document into a single block tree.
 *
 * @see ContentVocabulary For the element catalogue and the format's grammar.
 */
class ContentCompiler {
	/**
	 * Authored attributes that expand into `surecart/product-list`'s nested `query` object, so
	 * a document can say `per-page="12"` instead of carrying a JSON blob.
	 *
	 * @var array
	 */
	const QUERY_KEYS = array(
		'per-page' => 'perPage',
		'order'    => 'order',
		'order-by' => 'orderBy',
		'search'   => 'search',
		'offset'   => 'offset',
		'pages'    => 'pages',
		'inherit'  => 'inherit',
		'include'  => 'include',
	);

	/**
	 * Query keys whose value is a list rather than a scalar.
	 *
	 * @var array
	 */
	const QUERY_ARRAY_KEYS = array( 'include' );

	/**
	 * Authored attributes that expand into the query's `taxQuery`, mapped to their taxonomy.
	 *
	 * @var array
	 */
	const QUERY_TAXONOMIES = array(
		'collection' => 'sc_collection',
	);

	/**
	 * Elements a destination already has open around the document. The customer dashboard opens
	 * nothing, but its blocks only render inside its template parts.
	 *
	 * @var array
	 */
	const ASSUMED_ANCESTORS = array(
		'product-template'   => array( 'product-page' ),
		'instant-checkout'   => array( 'instant-checkout-form' ),
		'customer-dashboard' => array(),
	);

	/**
	 * Destinations whose template supplies the product, so an unpinned sc-product-page is correct.
	 *
	 * @var array
	 */
	const PRODUCT_BOUND = array( 'product-template', 'instant-checkout' );

	/**
	 * Markup compile() deletes rather than emits. sanitize() deletes it first, so that script is
	 * looked for in the markup that reaches the page, not in what was typed around a deletion.
	 *
	 * @var string[]
	 */
	const DELETED = array(
		'quick_view'      => '#<sc-product-quick-view\b[^>]*>.*?</sc-product-quick-view\s*>|<sc-product-quick-view\b[^>]*/>#is',
		'block_delimiter' => '#<!--\s*/?wp:.*?-->#s',
	);

	/**
	 * Every destination a document can be stored for.
	 *
	 * @return array
	 */
	public static function destinations() {
		return array_merge( array( 'page' ), array_keys( self::ASSUMED_ANCESTORS ) );
	}

	/**
	 * Where the compiled document will be rendered.
	 *
	 * @var string
	 */
	protected $destination = 'page';

	/**
	 * The vocabulary.
	 *
	 * @var ContentVocabulary
	 */
	protected $vocabulary;

	/**
	 * Problems found during the last compile.
	 *
	 * @var array
	 */
	protected $errors = array();

	/**
	 * Problems from the last compile, with the element each concerns.
	 *
	 * @var \SureCart\AIBuilder\Rules\Problem[]
	 */
	protected $problems = array();

	/**
	 * The document rules.
	 *
	 * @var RuleSet
	 */
	protected $rules;

	/**
	 * Constructor.
	 *
	 * @param ContentVocabulary|null $vocabulary The vocabulary to validate against.
	 * @param RuleSet|null           $rules      The document rules, for tests.
	 */
	public function __construct( $vocabulary = null, $rules = null ) {
		$this->vocabulary = $vocabulary ? $vocabulary : new ContentVocabulary();
		$this->rules      = $rules ? $rules : new RuleSet();
	}

	/**
	 * Render a document to HTML.
	 *
	 * @param string $document The authored document.
	 *
	 * @return string
	 */
	public function render( $document ) {
		$markup = $this->compile( $document );

		if ( '' === trim( $markup ) ) {
			return '';
		}

		return sc_pre_render_blocks( $markup );
	}

	/**
	 * Compile a document into serialized block markup.
	 *
	 * @param string $document The authored document.
	 *
	 * @return string
	 */
	public function compile( $document ) {
		$this->errors   = array();
		$this->problems = array();

		if ( ! is_string( $document ) || '' === trim( $document ) ) {
			return '';
		}

		// The quick-view button adds the store's dialog once by itself; a copy, above all one per card in a
		// loop, would open alongside it. The rules still report it, so the author learns why it went.
		// Every removal leaves a space, so the text either side can never join into a new tag.
		$tokens = $this->tokenize( (string) preg_replace( self::DELETED['quick_view'], ' ', $document ) );

		if ( null === $tokens ) {
			$this->error( __( 'The document could not be read. Check for an unterminated tag.', 'surecart' ) );
			return '';
		}

		$out   = '';
		$stack = array();

		foreach ( $tokens as $token ) {
			$text = $token[0];

			if ( '' === $text ) {
				continue;
			}

			$close = $this->matchClose( $text );
			if ( null !== $close ) {
				$out .= $this->closeTag( $close, $stack );
				continue;
			}

			$open = $this->matchOpen( $text );
			if ( null !== $open ) {
				$out .= $this->openTag( $open['tag'], $open['attrs'], $open['self_closing'], $stack );
				continue;
			}

			// Plain HTML becomes innerContent. A block delimiter in it would bypass the vocabulary,
			// and one naming this block would render the document inside itself forever.
			$plain = preg_replace( self::DELETED['block_delimiter'], ' ', $text );

			if ( $plain !== $text ) {
				$this->error( __( 'Block markup (<!-- wp:… -->) is not allowed in a document and was removed. Use sc-* elements instead.', 'surecart' ) );
			}

			// A tag left open before a store element (`<scr` + element + `ipt>`) would close around
			// whatever that element renders, so it stays text.
			$out .= preg_replace( '#<(?![^>]*>)#', '&lt;', (string) $plain );
		}

		$this->checkDocument( $document );

		foreach ( array_reverse( $stack ) as $unclosed ) {
			if ( false !== $unclosed ) {
				/* translators: %s: element tag name. */
				$this->error( sprintf( __( '<%s> was never closed. It was closed at the end of the document.', 'surecart' ), $this->vocabulary->tagName( $unclosed ) ) );
				$out .= '<!-- /wp:' . $unclosed . ' -->';
			}
		}

		return $out;
	}

	/**
	 * Whole-document checks that no single element can make.
	 *
	 * @param string $document The authored document.
	 * @return void
	 */
	protected function checkDocument( $document ) {
		foreach ( $this->rules->run( $document, $this->destination ) as $problem ) {
			$this->problems[] = $problem;
			$this->errors[]   = $problem->message();
		}
	}

	/**
	 * Problems found during the last compile.
	 *
	 * @return array
	 */
	public function getErrors() {
		return $this->errors;
	}

	/**
	 * Problems from the last compile, each carrying the element it concerns.
	 *
	 * @return \SureCart\AIBuilder\Rules\Problem[]
	 */
	public function getProblems() {
		return $this->problems;
	}

	/**
	 * How many product cards a document asks for.
	 *
	 * @param string $document The authored document.
	 * @return array
	 */
	public function estimatedCards( $document ) {
		$rule = new ListBudgetRule();

		return $rule->estimate( $document );
	}

	/**
	 * Whether the last compile found no problems.
	 *
	 * @return bool
	 */
	public function isValid() {
		return empty( $this->errors );
	}

	/**
	 * Validate a document without keeping its markup.
	 *
	 * @param string $document The authored document.
	 *
	 * @return array The problems found.
	 */
	public function validate( $document ) {
		$this->compile( $document );

		return $this->errors;
	}

	/**
	 * Describe every element in a document, for the editor and for read-back.
	 *
	 * @param string $document The authored document.
	 * @return array
	 */
	public function outline( $document ) {
		$tokens = $this->tokenize( (string) $document );

		if ( null === $tokens ) {
			return array();
		}

		$elements = array();
		$depth    = 0;

		foreach ( $tokens as $token ) {
			list( $text, $offset ) = $token;

			if ( '' === $text ) {
				continue;
			}

			if ( null !== $this->matchClose( $text ) ) {
				$depth = max( 0, $depth - 1 );
				continue;
			}

			$open = $this->matchOpen( $text );

			if ( null === $open ) {
				continue;
			}

			$tag     = strtolower( $open['tag'] );
			$element = $this->vocabulary->get( $tag );

			$elements[] = array(
				'index'       => count( $elements ),
				'tag'         => $tag,
				'block'       => $this->vocabulary->blockName( $tag ),
				'title'       => $element['title'] ?? '',
				'description' => $element['description'] ?? '',
				'known'       => (bool) $element,
				'repeats'     => (bool) ( $element['repeats'] ?? false ),
				'depth'       => $depth,
				'start'       => $offset,
				'end'         => $offset + strlen( $text ),
				'selfClosing' => $open['self_closing'],
				'attrs'       => $this->authoredAttributes( $open['attrs'] ),
				'fields'      => $element ? array_values( $element['attributes'] ) : array(),
			);

			if ( ! $open['self_closing'] ) {
				++$depth;
			}
		}

		return $elements;
	}

	/**
	 * Rewrite one attribute on one element, leaving the rest of the document byte-identical.
	 *
	 * @param string $document The authored document.
	 * @param int    $index    The element's index in `outline()`.
	 * @param string $name     The authored attribute name.
	 * @param string $value    The new value. An empty string removes the attribute.
	 * @return string
	 */
	public function setAttribute( $document, $index, $name, $value ) {
		$elements = $this->outline( $document );

		if ( ! isset( $elements[ $index ] ) || ! preg_match( '#^[a-z][a-z0-9-]*$#', (string) $name ) ) {
			return $document;
		}

		$element    = $elements[ $index ];
		$attributes = $element['attrs'];

		if ( '' === $value || null === $value ) {
			unset( $attributes[ $name ] );
		} else {
			$attributes[ $name ] = (string) $value;
		}

		$tag = '<' . $element['tag'];

		foreach ( $attributes as $attribute => $attribute_value ) {
			$tag .= ' ' . $attribute . '="' . esc_attr( $attribute_value ) . '"';
		}

		$tag .= $element['selfClosing'] ? ' />' : '>';

		return substr( $document, 0, $element['start'] ) . $tag . substr( $document, $element['end'] );
	}

	/**
	 * Split a document into tokens, keeping each token's byte offset.
	 *
	 * @param string $document The authored document.
	 * @return array|null Array of [ text, offset ] pairs, or null if it could not be split.
	 */
	protected function tokenize( $document ) {
		$pattern = '#(</?' . ContentVocabulary::TAG_PREFIX . '[a-z0-9-]+(?:\s[^>]*?)?\s*/?>)#i';
		$tokens  = preg_split( $pattern, $document, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_OFFSET_CAPTURE );

		return is_array( $tokens ) ? $tokens : null;
	}

	/**
	 * Match an opening element token.
	 *
	 * @param string $token The token text.
	 *
	 * @return array|null
	 */
	protected function matchOpen( $token ) {
		if ( ! preg_match( '#^<(' . ContentVocabulary::TAG_PREFIX . '[a-z0-9-]+)((?:\s[^>]*?)?)\s*(/?)>$#i', $token, $matches ) ) {
			return null;
		}

		return array(
			'tag'          => $matches[1],
			'attrs'        => $matches[2],
			'self_closing' => '/' === $matches[3],
		);
	}

	/**
	 * Match a closing element token.
	 *
	 * @param string $token The token text.
	 *
	 * @return string|null The tag name.
	 */
	protected function matchClose( $token ) {
		if ( ! preg_match( '#^</(' . ContentVocabulary::TAG_PREFIX . '[a-z0-9-]+)\s*>$#i', $token, $matches ) ) {
			return null;
		}

		return $matches[1];
	}

	/**
	 * Handle an opening element.
	 *
	 * @param string $tag          The authored tag name.
	 * @param string $raw_attrs    The raw attribute string.
	 * @param bool   $self_closing Whether the tag closed itself.
	 * @param array  $stack        Open element stack, by reference.
	 *
	 * @return string
	 */
	protected function openTag( $tag, $raw_attrs, $self_closing, &$stack ) {
		$tag        = strtolower( $tag );
		$block_name = $this->vocabulary->blockName( $tag );
		$element    = $this->vocabulary->get( $tag );

		if ( ! $element ) {
			$this->error(
				sprintf(
					/* translators: 1: element tag name, 2: comma-separated list of similar tag names. */
					__( '<%1$s> is not an element you can use. Its contents were kept and the element dropped. Closest available: %2$s.', 'surecart' ),
					$tag,
					implode( ', ', $this->vocabulary->nearestTags( $tag ) )
				)
			);
			if ( ! $self_closing ) {
				$stack[] = false;
			}
			return '';
		}

		$this->checkPlacement( $element, $stack );

		$attributes = $this->attributes( $tag, $element, $raw_attrs );

		$this->checkSemantics( $tag, $attributes, $stack );

		// Core's serializer escapes `--`, `<` and `>`, so a value like `} -->` cannot close the comment and inject blocks.
		$json = empty( $attributes ) ? '' : ' ' . serialize_block_attributes( $attributes );

		if ( $self_closing ) {
			/* translators: %s: element tag name. */
			$this->error( sprintf( __( '<%s /> needs an explicit end tag. Self-closing custom elements are not valid HTML.', 'surecart' ), $tag ) );
			return '<!-- wp:' . $block_name . $json . ' /-->';
		}

		$stack[] = $block_name;

		return '<!-- wp:' . $block_name . $json . ' -->';
	}

	/**
	 * Handle a closing element.
	 *
	 * @param string $tag   The authored tag name.
	 * @param array  $stack Open element stack, by reference.
	 *
	 * @return string
	 */
	protected function closeTag( $tag, &$stack ) {
		$tag        = strtolower( $tag );
		$block_name = $this->vocabulary->blockName( $tag );

		if ( empty( $stack ) ) {
			/* translators: %s: element tag name. */
			$this->error( sprintf( __( '</%s> closes an element that was never opened.', 'surecart' ), $tag ) );
			return '';
		}

		$open = array_pop( $stack );

		if ( false === $open ) {
			// Matched an unknown element we already dropped.
			return '';
		}

		if ( $open !== $block_name ) {
			$this->error(
				sprintf(
					/* translators: 1: closing tag name, 2: the tag actually open. */
					__( '</%1$s> does not match the open <%2$s>. Elements must nest.', 'surecart' ),
					$tag,
					$this->vocabulary->tagName( $open )
				)
			);
			return '<!-- /wp:' . $open . ' -->';
		}

		return '<!-- /wp:' . $block_name . ' -->';
	}

	/**
	 * A compiler scoped to a particular destination.
	 *
	 * @param string $destination One of destinations().
	 * @return self
	 */
	public function for( $destination ) {
		$scoped              = clone $this;
		$scoped->destination = isset( self::ASSUMED_ANCESTORS[ $destination ] ) ? $destination : 'page';

		return $scoped;
	}

	/**
	 * The document wrapped in what its destination supplies, for an inspection render.
	 *
	 * @param string $document The authored document.
	 * @param int    $post_id  A product post to resolve data against.
	 * @return string
	 */
	public function hosted( $document, $post_id = 0 ) {
		$wrappers = self::ASSUMED_ANCESTORS[ $this->destination ] ?? array();

		foreach ( array_reverse( (array) $wrappers ) as $name ) {
			$tag = ContentVocabulary::TAG_PREFIX . $name;
			// The checkout form reads its product from the request, not from an attribute.
			$attribute = $post_id && 'product-page' === $name ? ' product-post-id="' . (int) $post_id . '"' : '';
			$document  = '<' . $tag . $attribute . '>' . $document . '</' . $tag . '>';
		}

		return $document;
	}

	/**
	 * Tags the destination already has open around the document.
	 *
	 * @return array
	 */
	protected function assumed() {
		return array_map(
			function ( $name ) {
				return ContentVocabulary::TAG_PREFIX . $name;
			},
			(array) ( self::ASSUMED_ANCESTORS[ $this->destination ] ?? array() )
		);
	}

	/**
	 * Check the `parent` and `ancestor` constraints from the vocabulary.
	 *
	 * @param array $element The vocabulary entry.
	 * @param array $stack   Open element stack.
	 * @return void
	 */
	protected function checkPlacement( $element, $stack ) {
		$open = array_merge(
			$this->assumed(),
			array_map(
				array( $this->vocabulary, 'tagName' ),
				array_values( array_filter( $stack ) )
			)
		);

		if ( ! empty( $element['parent'] ) ) {
			$parent = end( $open );
			if ( ! in_array( $parent, $element['parent'], true ) ) {
				$this->error(
					sprintf(
						/* translators: 1: element tag name, 2: list of allowed parents. */
						__( '<%1$s> must be a direct child of %2$s.', 'surecart' ),
						$element['tag'],
						implode( ' or ', $element['parent'] )
					)
				);
			}
		}

		if ( ! empty( $element['ancestors'] ) && ! array_intersect( $element['ancestors'], $open ) ) {
			$this->error(
				sprintf(
					/* translators: 1: element tag name, 2: list of allowed ancestors. */
					__( '<%1$s> must be inside %2$s, or it will render empty or read the wrong data.', 'surecart' ),
					$element['tag'],
					implode( ' or ', $element['ancestors'] )
				)
			);
		}
	}

	/**
	 * Check the things a name-and-type schema cannot express.
	 *
	 * @param string $tag        The authored tag name.
	 * @param array  $attributes The mapped block attributes.
	 * @param array  $stack      Open element stack.
	 * @return void
	 */
	protected function checkSemantics( $tag, $attributes, $stack ) {
		// On a page the queried post is never an `sc_product`, so without an explicit product the
		// product-page loop matches nothing and silently drops its whole subtree.
		if ( ContentVocabulary::TAG_PREFIX . 'product-page' === $tag
			&& ! in_array( $this->destination, self::PRODUCT_BOUND, true )
			&& empty( $attributes['product_post_id'] ) ) {
			$this->error(
				__( '<sc-product-page> on a page needs product-id or product-post-id to say which product it is for. Without one it matches no product, renders nothing, and silently discards everything inside it — including your own HTML. On a product template you do not need it at all, because the template supplies the product; build with destination="product-template" instead.', 'surecart' )
			);
		}

		if ( ContentVocabulary::TAG_PREFIX . 'product-template' === $tag && empty( $attributes['className'] ) ) {
			$this->error(
				__( '<sc-product-template> has no class. It renders the list element the cards sit in, so without one there is nothing to put a grid on and every card stacks at full width — a product image alone can be over 1000px tall. Give it a class and lay the grid out there.', 'surecart' )
			);
		}

		if ( ContentVocabulary::TAG_PREFIX . 'product-list' === $tag ) {
			$type    = $attributes['type'] ?? 'all';
			$include = $attributes['query']['include'] ?? array();

			if ( ! empty( $include ) && 'custom' !== $type ) {
				$this->error( __( '<sc-product-list> ignores include unless type="custom" is also set, so this list returns the whole catalogue.', 'surecart' ) );
			}

			if ( 'custom' === $type && empty( $include ) ) {
				$this->error( __( '<sc-product-list type="custom"> needs include, or it has nothing to select.', 'surecart' ) );
			}

			$unmatched = 'custom' === $type ? ProductListBlock::unmatchedIds( (array) $include ) : array();

			if ( $unmatched ) {
				$this->error(
					sprintf(
						/* translators: %s: comma-separated ids. */
						__( '<sc-product-list> include names no published product for: %s. Use a product\'s id (the SureCart id) or its post id, from list-products; an id that matches nothing is left out, and a list where none match is empty.', 'surecart' ),
						implode( ', ', array_map( 'strval', $unmatched ) )
					)
				);
			}
		}

		// Icon names are files on disk, not a declared enum, so `checkEnum()` cannot catch a typo.
		if ( ContentVocabulary::TAG_PREFIX . 'icon' === $tag && isset( $attributes['icon_name'] ) ) {
			$icons = $this->vocabulary->icons();

			if ( ! empty( $icons ) && ! in_array( $attributes['icon_name'], $icons, true ) ) {
				$this->error(
					sprintf(
						/* translators: 1: the icon name given, 2: comma-separated suggestions. */
						__( 'There is no icon called "%1$s", so <sc-icon> renders an empty box at the size you asked for and nothing else. Closest matches: %2$s.', 'surecart' ),
						$attributes['icon_name'],
						implode( ', ', $this->vocabulary->nearestIcons( $attributes['icon_name'] ) )
					)
				);
			}
		}

		// The default level 1 inside a repeater means one h1 per product card.
		if ( ContentVocabulary::TAG_PREFIX . 'product-title' === $tag
			&& ! isset( $attributes['level'] )
			&& $this->insideRepeater( $stack ) ) {
			$this->error( __( '<sc-product-title> defaults to level 1, so a card gets an h1 at the theme\'s h1 size. Set level explicitly — 3 or 4 for a card.', 'surecart' ) );
		}
	}

	/**
	 * Whether any open element repeats per product.
	 *
	 * @param array $stack Open element stack.
	 *
	 * @return bool
	 */
	protected function insideRepeater( $stack ) {
		foreach ( array_filter( $stack ) as $block_name ) {
			$element = $this->vocabulary->get( $this->vocabulary->tagName( $block_name ) );

			if ( ! empty( $element['repeats'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Map authored attributes onto block attributes, coerced by the vocabulary.
	 *
	 * @param string $tag       The authored tag name.
	 * @param array  $element   The vocabulary entry.
	 * @param string $raw_attrs The raw attribute string.
	 *
	 * @return array
	 */
	protected function attributes( $tag, $element, $raw_attrs ) {
		$raw_attrs = trim( (string) $raw_attrs );

		if ( '' === $raw_attrs ) {
			return $this->defaults( $tag, array() );
		}

		$processor = new \WP_HTML_Tag_Processor( '<sc-element ' . $raw_attrs . '>' );

		if ( ! $processor->next_tag() ) {
			/* translators: %s: element tag name. */
			$this->error( sprintf( __( 'The attributes on <%s> could not be read. Quote every value.', 'surecart' ), $tag ) );
			return $this->defaults( $tag, array() );
		}

		$block_name = $this->vocabulary->blockName( $tag );
		$type       = \WP_Block_Type_Registry::get_instance()->get_registered( $block_name );
		$schema     = (array) ( $type->attributes ?? array() );
		$attributes = array();
		$query      = array();

		foreach ( (array) $processor->get_attribute_names_with_prefix( '' ) as $authored ) {
			$value = $processor->get_attribute( $authored );

			// Styling and directives belong on a wrapper; a block's internal markup is not a contract.
			if ( 'style' === $authored || 0 === strpos( $authored, 'data-' ) ) {
				$this->error(
					sprintf(
						/* translators: 1: attribute name, 2: element tag name. */
						__( '%1$s is not allowed on <%2$s>. Put it on a wrapping element instead, so neither your CSS nor your directives depend on the block\'s internal markup.', 'surecart' ),
						$authored,
						$tag
					)
				);
				continue;
			}

			if ( isset( ContentVocabulary::UNIVERSAL_ATTRIBUTES[ $authored ] ) ) {
				$attributes[ ContentVocabulary::UNIVERSAL_ATTRIBUTES[ $authored ] ] = (string) $value;
				continue;
			}

			// Declared by the block but never read, so it gets its own error rather than "no such attribute".
			if ( isset( ContentVocabulary::DEPRECATED_ATTRIBUTES[ $block_name ][ $authored ] ) ) {
				$dead = ContentVocabulary::DEPRECATED_ATTRIBUTES[ $block_name ][ $authored ];

				$this->error(
					sprintf(
						/* translators: 1: attribute name, 2: element tag name, 3: why it is inert, 4: replacement attribute name. */
						__( '%1$s on <%2$s> %3$s, so the list falls back to its default and returns everything. Use %4$s instead.', 'surecart' ),
						$authored,
						$tag,
						$dead['reason'],
						$dead['use']
					)
				);
				continue;
			}

			// The block's own `id` is the form; `id` is already every element's anchor.
			if ( ContentVocabulary::BLOCK_NAMESPACE . 'checkout-form' === $block_name && 'form' === $authored ) {
				$attributes['id'] = (int) $value;
				continue;
			}

			// The block queries by `post__in`, so a platform product id must become a WP post id.
			if ( ContentVocabulary::BLOCK_NAMESPACE . 'product-page' === $block_name && 'product-id' === $authored ) {
				$post_id = $this->productPostId( $value );

				if ( $post_id ) {
					$attributes['product_post_id'] = $post_id;
				}

				continue;
			}

			if ( ContentVocabulary::BLOCK_NAMESPACE . 'product-list' === $block_name && isset( self::QUERY_TAXONOMIES[ $authored ] ) ) {
				$taxonomy = self::QUERY_TAXONOMIES[ $authored ];
				$terms    = $this->terms( $taxonomy, $this->cast( $value, 'array' ), $authored );

				if ( ! empty( $terms ) ) {
					$query['taxQuery'][ $taxonomy ] = $terms;
				}

				continue;
			}

			if ( ContentVocabulary::BLOCK_NAMESPACE . 'product-list' === $block_name && isset( self::QUERY_KEYS[ $authored ] ) ) {
				$query[ self::QUERY_KEYS[ $authored ] ] = $this->cast( $value, $this->queryKeyType( $authored ) );
				continue;
			}

			$key = $this->vocabulary->resolveAttribute( $authored, $schema );

			if ( null === $key ) {
				$this->error(
					sprintf(
						/* translators: 1: element tag name, 2: attribute name. */
						__( '<%1$s> has no attribute "%2$s". It was ignored.', 'surecart' ),
						$tag,
						$authored
					)
				);
				continue;
			}

			$this->checkEnum( $tag, $block_name, $authored, $key, $value, $schema );

			$attributes[ $key ] = $this->cast( $value, $schema[ $key ]['type'] ?? 'string' );
		}

		return $this->defaults( $tag, $attributes, $query );
	}

	/**
	 * Merge authored values over the registered defaults where a block needs a complete object.
	 *
	 * @param string $tag        The authored tag name.
	 * @param array  $attributes Mapped attributes.
	 * @param array  $query      Flat query overrides.
	 * @return array
	 */
	protected function defaults( $tag, $attributes, $query = array() ) {
		$attributes = array_merge( $attributes, $this->vocabulary->fixedAttributes( $tag ) );

		// Without a form the block renders nothing, so it falls back to the store's checkout form.
		if ( ContentVocabulary::TAG_PREFIX . 'checkout-form' === $tag ) {
			$form = (int) ( $attributes['id'] ?? \SureCart::forms()->getDefaultId() );

			if ( 'publish' === get_post_status( $form ) && 'sc_form' === get_post_type( $form ) ) {
				$attributes['id'] = $form;
			} else {
				$this->error( $this->missingFormProblem( $form ) );
			}

			return $attributes;
		}

		if ( ContentVocabulary::TAG_PREFIX . 'product-list' !== $tag ) {
			return $attributes;
		}

		$authored = array_merge( (array) ( $attributes['query'] ?? array() ), $query );

		// Only authored keys: the block falls back to its own defaults per key.
		if ( empty( $authored ) ) {
			unset( $attributes['query'] );

			return $attributes;
		}

		$attributes['query'] = $authored;

		return $attributes;
	}

	/**
	 * Why a checkout form will render nothing, with the forms that would work.
	 *
	 * @param int $form The form id that was asked for or defaulted to.
	 * @return string
	 */
	protected function missingFormProblem( $form ) {
		$forms = get_posts(
			array(
				'post_type'      => 'sc_form',
				'post_status'    => 'publish',
				'posts_per_page' => 5,
			)
		);

		$usable = $forms ? implode( ', ', array_map( fn( $post ) => $post->ID . ' (' . $post->post_title . ')', $forms ) ) : __( 'none — create a checkout form first', 'surecart' );

		if ( ! $form ) {
			return sprintf(
				/* translators: %s: list of usable forms as "id (title)". */
				__( '<sc-checkout-form> would render nothing: the store has no checkout form set. Pass form="…" with one of: %s. On the store\'s checkout page, pick its cart checkout form, not a single-product form, or the cart will not reach it.', 'surecart' ),
				$usable
			);
		}

		return sprintf(
			/* translators: 1: form id, 2: list of usable forms as "id (title)". */
			__( '<sc-checkout-form> would render nothing: form %1$d is not a published checkout form. Pass form="…" with one of: %2$s.', 'surecart' ),
			$form,
			$usable
		);
	}

	/**
	 * Strip script from a document before it is stored.
	 *
	 * Cleans the markup compile() emits, piece by piece, instead of the document as typed: an element
	 * tag ends at its first `>` here but not in HTML, so the two read a crafted document differently.
	 *
	 * @param string $document The authored document.
	 *
	 * @return string
	 */
	public function sanitize( $document ) {
		$sanitizer = new ScriptSanitizer();

		// Repeat until stable, so nothing removed can splice together markup that was never cleaned.
		do {
			$before = (string) $document;
			$tokens = $this->tokenize( (string) preg_replace( self::DELETED, ' ', $before ) );

			// compile() renders nothing from a document it cannot split.
			if ( null === $tokens ) {
				return '';
			}

			$document = implode( '', array_map( fn( $token ) => $sanitizer->fragment( $token[0] ), $tokens ) );
		} while ( $document !== $before );

		return $document;
	}

	/**
	 * Report a value outside the attribute's declared or semantic enum.
	 *
	 * @param string $tag        The authored tag name.
	 * @param string $block_name The block name.
	 * @param string $authored   The authored attribute name.
	 * @param string $key        The block attribute name.
	 * @param mixed  $value      The authored value.
	 * @param array  $schema     The block's attribute schema.
	 *
	 * @return void
	 */
	protected function checkEnum( $tag, $block_name, $authored, $key, $value, $schema ) {
		$allowed = ContentVocabulary::SEMANTIC_ENUMS[ $block_name ][ $authored ]
			?? $schema[ $key ]['enum']
			?? null;

		if ( empty( $allowed ) || is_null( $value ) ) {
			return;
		}

		$allowed = array_map( 'strval', (array) $allowed );

		if ( in_array( (string) $value, $allowed, true ) ) {
			return;
		}

		$this->error(
			sprintf(
				/* translators: 1: attribute name, 2: element tag, 3: value given, 4: allowed values. */
				__( '%1$s="%3$s" is not a value <%2$s> accepts. Nothing rejects it at render time — the element compares the value to the ones it knows and quietly falls back when none match, which is why the result looks broken rather than wrong. Use one of: %4$s.', 'surecart' ),
				$authored,
				$tag,
				$value,
				implode( ', ', $allowed )
			)
		);
	}

	/**
	 * The WordPress post id for a platform product id.
	 *
	 * @param string $product_id The platform product id.
	 *
	 * @return int
	 */
	protected function productPostId( $product_id ) {
		$product_id = sanitize_text_field( (string) $product_id );

		if ( '' === $product_id ) {
			return 0;
		}

		$posts = get_posts(
			array(
				'post_type'        => 'sc_product',
				'post_status'      => array( 'publish', 'draft', 'private' ),
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'meta_key'         => 'sc_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'       => $product_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		if ( empty( $posts ) ) {
			$this->error(
				sprintf(
					/* translators: %s: the product id given. */
					__( 'No product on this store has the id "%s", so <sc-product-page> has nothing to show and will discard everything inside it. Pass a product id from list-products, or product-post-id with its WordPress post id.', 'surecart' ),
					$product_id
				)
			);

			return 0;
		}

		return (int) $posts[0];
	}

	/**
	 * Resolve authored taxonomy values to the term ids `taxQuery` needs.
	 *
	 * @param string $taxonomy The taxonomy to resolve against.
	 * @param array  $values   Authored slugs, names or ids.
	 * @param string $authored The attribute name, for the error message.
	 * @return array
	 */
	protected function terms( $taxonomy, $values, $authored ) {
		$ids = array();

		foreach ( $values as $value ) {
			if ( is_numeric( $value ) ) {
				$ids[] = (int) $value;
				continue;
			}

			$term = get_term_by( 'slug', $value, $taxonomy );

			if ( ! $term instanceof \WP_Term ) {
				$term = get_term_by( 'name', $value, $taxonomy );
			}

			if ( ! $term instanceof \WP_Term ) {
				$this->error(
					sprintf(
						/* translators: 1: the value given, 2: the attribute name. */
						__( 'There is no collection "%1$s", so %2$s matched nothing and the list returns the whole catalogue. Call list-product-collections for the slugs this store actually has.', 'surecart' ),
						$value,
						$authored
					)
				);
				continue;
			}

			$ids[] = (int) $term->term_id;
		}

		return $ids;
	}

	/**
	 * The authored attributes on a tag, as written.
	 *
	 * @param string $raw_attrs The raw attribute string.
	 *
	 * @return array
	 */
	protected function authoredAttributes( $raw_attrs ) {
		$raw_attrs = trim( (string) $raw_attrs );

		if ( '' === $raw_attrs ) {
			return array();
		}

		$processor = new \WP_HTML_Tag_Processor( '<sc-element ' . $raw_attrs . '>' );

		if ( ! $processor->next_tag() ) {
			return array();
		}

		$attributes = array();

		foreach ( (array) $processor->get_attribute_names_with_prefix( '' ) as $name ) {
			$value               = $processor->get_attribute( $name );
			$attributes[ $name ] = true === $value ? '' : (string) $value;
		}

		return $attributes;
	}

	/**
	 * Expected type for a flat query key.
	 *
	 * @param string $authored The authored name.
	 *
	 * @return string
	 */
	protected function queryKeyType( $authored ) {
		if ( in_array( $authored, self::QUERY_ARRAY_KEYS, true ) ) {
			return 'array';
		}

		if ( in_array( $authored, array( 'per-page', 'offset', 'pages' ), true ) ) {
			return 'number';
		}

		if ( 'inherit' === $authored ) {
			return 'boolean';
		}

		return 'string';
	}

	/**
	 * Coerce an authored string into the type the block expects.
	 *
	 * @param mixed  $value The authored value. `true` for a valueless attribute.
	 * @param string $type  The schema type.
	 *
	 * @return mixed
	 */
	protected function cast( $value, $type ) {
		if ( true === $value ) {
			return 'string' === $type ? '' : true;
		}

		$value = (string) $value;

		switch ( $type ) {
			case 'boolean':
				return ! in_array( strtolower( $value ), array( 'false', '0', 'no', '' ), true );

			case 'number':
				return is_numeric( $value ) ? 0 + $value : null;

			case 'integer':
				return (int) $value;

			case 'array':
				$decoded = json_decode( $value, true );

				if ( is_array( $decoded ) ) {
					return $decoded;
				}

				// Not JSON, so treat it as the comma-separated list a person would write.
				return array_values( array_filter( array_map( 'trim', explode( ',', $value ) ) ) );

			case 'object':
				$decoded = json_decode( $value, true );
				return is_array( $decoded ) ? $decoded : array();

			default:
				return $value;
		}
	}

	/**
	 * Record a problem.
	 *
	 * @param string $message The message.
	 *
	 * @return void
	 */
	protected function error( $message ) {
		$this->errors[] = $message;
	}
}
