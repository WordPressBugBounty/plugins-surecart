<?php

namespace SureCart\AIBuilder;

use SureCart\AIBuilder\Rules\ListBudgetRule;

/**
 * The one place a document is read, changed and written.
 */
class ContentService {
	/**
	 * Post meta holding the authored document.
	 *
	 * @var string
	 */
	const META_KEY = '_surecart_ai_content';

	/**
	 * Post meta holding the caller's stable document id.
	 *
	 * @var string
	 */
	const ID_META_KEY = '_surecart_ai_content_id';

	/**
	 * Post meta holding where the document renders (one of `ContentCompiler::destinations()`), for later validation.
	 *
	 * @var string
	 */
	const DESTINATION_META_KEY = '_surecart_ai_content_destination';

	/**
	 * Meta key for the document compiled to block markup on save.
	 *
	 * @var string
	 */
	const COMPILED_META_KEY = '_surecart_ai_content_compiled';

	/**
	 * Set on a carrier once a theme template or part renders it for every visitor.
	 *
	 * @var string
	 */
	const SITE_WIDE_META_KEY = '_surecart_ai_content_site_wide';

	/**
	 * The longest document stored or previewed, in bytes. A full storefront page is around 50 KB.
	 *
	 * @var int
	 */
	const MAX_LENGTH = 500000;

	/**
	 * Option whose change makes every stored compile stale.
	 *
	 * @var string
	 */
	const COMPILE_SALT_OPTION = 'surecart_ai_content_compile_salt';

	/**
	 * Post content for a page whose layout is a document.
	 *
	 * @var string
	 */
	const BLOCK_MARKER = '<!-- wp:surecart/ai-content-builder /-->';

	/**
	 * The pages store settings point at, which a document can be applied to but must not take away.
	 *
	 * @var string[]
	 */
	const STORE_PAGES = array( 'checkout', 'dashboard', 'shop', 'cart' );

	/**
	 * How much rendered HTML an inspection response will carry.
	 *
	 * @var int
	 */
	const MAX_INSPECTION_BYTES = 60000;

	/**
	 * The compiler.
	 *
	 * @var ContentCompiler
	 */
	protected $compiler;

	/**
	 * The structure reader.
	 *
	 * @var ContentStructure
	 */
	protected $structure;

	/**
	 * The vocabulary.
	 *
	 * @var ContentVocabulary
	 */
	protected $vocabulary;

	/**
	 * The preview renderer.
	 *
	 * @var ContentPreview
	 */
	protected $preview;

	/**
	 * The formatter.
	 *
	 * @var ContentFormatter
	 */
	protected $formatter;

	/**
	 * Constructor.
	 *
	 * @param ContentCompiler|null   $compiler   The compiler.
	 * @param ContentStructure|null  $structure  The structure reader.
	 * @param ContentVocabulary|null $vocabulary The vocabulary.
	 * @param ContentPreview|null    $preview    The preview renderer.
	 */
	public function __construct( $compiler = null, $structure = null, $vocabulary = null, $preview = null ) {
		$this->vocabulary = $vocabulary ? $vocabulary : new ContentVocabulary();
		$this->compiler   = $compiler ? $compiler : new ContentCompiler( $this->vocabulary );
		$this->structure  = $structure ? $structure : new ContentStructure( $this->vocabulary );
		$this->preview    = $preview ? $preview : new ContentPreview( $this->compiler );
		$this->formatter  = new ContentFormatter();
	}

	/**
	 * Re-indent a document.
	 *
	 * @param string $document The authored document.
	 * @return string
	 */
	public function format( $document ) {
		return $this->formatter->format( $document );
	}

	/**
	 * Stage a document for preview and return the URL that renders it.
	 *
	 * @param string $document    The authored document.
	 * @param int    $post_id     The post whose page should render it.
	 * @param string $destination Where the document will live: one of ContentCompiler::destinations().
	 * @param int    $ttl         How long the staged document stays available, in seconds.
	 * @param string $product     Which product to preview a product template on.
	 * @param string $document_id The stored document this stands in for; empty for a page's own.
	 * @param string $template    The site editor template or part being edited, when there is no post.
	 * @return array|\WP_Error
	 */
	public function preview( $document, $post_id = 0, $destination = 'page', $ttl = ContentPreview::TTL, $product = '', $document_id = '', $template = '' ) {
		return $this->preview->stage( $document, $post_id, $destination, $ttl, $product, $document_id, $template );
	}

	/**
	 * Mark a document so a click on its render resolves to the node that made it.
	 *
	 * @param string $document The authored document.
	 *
	 * @return string
	 */
	public function annotate( $document ) {
		return $this->structure->annotate( $document );
	}

	/**
	 * The document staged for preview on this request, if any.
	 *
	 * @param int    $post_id     The post being rendered.
	 * @param string $document_id The document the block references; empty for the page's own.
	 *
	 * @return string|null
	 */
	public function stagedPreview( $post_id, $document_id = '' ) {
		return $this->preview->staged( $post_id, $document_id );
	}

	/**
	 * The compiler, for callers that need to render.
	 *
	 * @return ContentCompiler
	 */
	public function compiler() {
		return $this->compiler;
	}

	/**
	 * Describe a document without writing anything.
	 *
	 * @param string $document    The authored document.
	 * @param string $destination one of `ContentCompiler::destinations()`.
	 * @param bool   $validate    False skips the validation pass and reports no problems.
	 * @return array
	 */
	public function describe( $document, $destination = 'page', $validate = true ) {
		$document = (string) $document;

		$compiler = $this->compiler->for( $destination );
		$problems = $validate ? $compiler->validate( $document ) : array();

		return array(
			'document'     => $document,
			'bytes'        => strlen( $document ),
			'elements'     => $compiler->outline( $document ),
			'nodes'        => $this->structure->nodes( $document ),
			// Plain sentences: a documented contract the abilities and REST routes return untouched.
			'problems'     => $problems,
			'problem_tags' => $validate ? $this->problemTags( $compiler->getProblems() ) : array(),
		);
	}

	/**
	 * Which element each problem is about, as tag => messages, so the editor can mark its row.
	 *
	 * @param array $problems The problems, as objects.
	 *
	 * @return array
	 */
	protected function problemTags( array $problems ) {
		$map = array();

		foreach ( $problems as $problem ) {
			$tag = $problem->tag();

			if ( '' === $tag ) {
				continue;
			}

			$map[ $tag ][] = $problem->message();
		}

		return $map;
	}

	/**
	 * Render a document to HTML without writing anything, for an agent to inspect.
	 *
	 * @param string $document    The authored document.
	 * @param int    $post_id     Optional post for loop context.
	 * @param bool   $full        Whether to return the raw render rather than the outline.
	 * @param string $destination Where the document will live: one of ContentCompiler::destinations().
	 * @return string
	 */
	public function renderForInspection( $document, $post_id = 0, $full = false, $destination = 'page' ) {
		// Running out of memory is uncatchable, so refuse a render predicted to exhaust the request.
		$estimate = $this->compiler->estimatedCards( $document );

		if ( $estimate['cards'] > ListBudgetRule::CARD_BUDGET ) {
			return sprintf(
				/* translators: 1: estimated product cards, 2: the budget. */
				__( '[Not rendered: this document asks for about %1$d product cards, past the %2$d a single request can render. The problems above are still complete — they do not need the render. Set per-page on every sc-product-list and ask again.]', 'surecart' ),
				$estimate['cards'],
				ListBudgetRule::CARD_BUDGET
			);
		}

		$html = $this->preview->renderHtml( $document, $post_id, $destination );

		return $this->cap( $full ? $html : $this->outline( $html ) );
	}

	/**
	 * Keep the rendered HTML inside a size a caller can actually receive.
	 *
	 * @param string $html Rendered HTML.
	 * @return string
	 */
	protected function cap( $html ) {
		if ( strlen( $html ) <= self::MAX_INSPECTION_BYTES ) {
			return $html;
		}

		return substr( $html, 0, self::MAX_INSPECTION_BYTES )
			. sprintf(
				/* translators: 1: bytes shown, 2: total bytes. */
				"\n<!-- " . __( 'Truncated: showing the first %1$s of %2$s bytes. Preview a section at a time to see the rest.', 'surecart' ) . ' -->',
				number_format_i18n( self::MAX_INSPECTION_BYTES ),
				number_format_i18n( strlen( $html ) )
			);
	}

	/**
	 * How many times each repeater actually rendered.
	 *
	 * @param string $html Rendered HTML.
	 * @return array
	 */
	public function renderedCounts( $html ) {
		return array(
			'product_items' => preg_match_all( '/data-wp-key="post-template-item-/', $html ),
		);
	}

	/**
	 * Strip directive payloads from rendered HTML, keeping the structure.
	 *
	 * @param string $html Rendered HTML.
	 *
	 * @return string
	 */
	protected function outline( $html ) {
		$processor = new \WP_HTML_Tag_Processor( $html );

		while ( $processor->next_tag() ) {
			foreach ( (array) $processor->get_attribute_names_with_prefix( 'data-wp-' ) as $name ) {
				$value = $processor->get_attribute( $name );

				// Short directives are the useful ones — `data-wp-bind--hidden="!state.loading"`
				// tells the agent the binding is there. The long ones are serialised state.
				if ( is_string( $value ) && strlen( $value ) > 120 ) {
					$processor->set_attribute( $name, '…' . strlen( $value ) . ' bytes of state…' );
				}
			}
		}

		return $processor->get_updated_html();
	}

	/**
	 * Delete the page a document renders on.
	 *
	 * @param string $document_id The caller's stable id.
	 * @param bool   $force       Whether to bypass the trash.
	 *
	 * @return array|\WP_Error
	 */
	public function delete( $document_id, $force = false ) {
		$document_id = sanitize_key( $document_id );
		$page_id     = $this->findPage( $document_id );

		if ( empty( $page_id ) ) {
			return new \WP_Error( 'not_found', __( 'No page carries that document_id.', 'surecart' ), array( 'status' => 404 ) );
		}

		$dependents = array_merge( $this->storePages( $page_id ), $this->templatesShowing( $page_id ) );

		// Deleting the checkout page, or the document behind the header, breaks the store for everyone.
		if ( $dependents ) {
			return new \WP_Error(
				'document_in_use',
				sprintf(
					/* translators: %s: comma-separated list of what shows the document. */
					__( 'Nothing was deleted: this page is live as %s. Point that at another document or reset it first. The merchant can still delete the page in WordPress.', 'surecart' ),
					implode( ', ', $dependents )
				),
				array( 'status' => 409 )
			);
		}

		$result = wp_delete_post( $page_id, (bool) $force );

		if ( empty( $result ) ) {
			return new \WP_Error( 'delete_failed', __( 'The page could not be deleted.', 'surecart' ) );
		}

		return array(
			'document_id' => $document_id,
			'page_id'     => $page_id,
			'trashed'     => ! $force,
		);
	}

	/**
	 * The store pages a carrier is.
	 *
	 * @param int $page_id The carrier.
	 * @return string[] Each described for an error message.
	 */
	protected function storePages( $page_id ) {
		$names = array_filter( self::STORE_PAGES, fn( $name ) => (int) $page_id === \SureCart::pages()->getId( $name ) );

		/* translators: %s: the store page setting, e.g. checkout. */
		return array_values( array_map( fn( $name ) => sprintf( __( 'the store\'s %s page', 'surecart' ), $name ), $names ) );
	}

	/**
	 * The live theme templates and parts whose block names a carrier's document.
	 *
	 * @param int $page_id The carrier.
	 * @return string[] Their titles.
	 */
	protected function templatesShowing( $page_id ) {
		$document_id = (string) get_post_meta( (int) $page_id, self::ID_META_KEY, true );

		$templates = get_posts(
			array(
				'post_type'      => array( 'wp_template', 'wp_template_part' ),
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => 'wp_theme',
						'field'    => 'name',
						'terms'    => array( get_stylesheet(), ProductTemplateService::THEME ),
					),
				),
			)
		);

		$showing = array_filter(
			$templates,
			fn( $template ) => in_array( $document_id, ContentBlockService::documentsIn( parse_blocks( $template->post_content ) ), true )
		);

		return array_values( wp_list_pluck( $showing, 'post_title' ) );
	}

	/**
	 * Refuse a write nobody would see: the merchant took the block off the page, and no template
	 * names the document. Putting the block back would undo their change, so that stays theirs.
	 *
	 * @param int $page_id The carrier.
	 * @return \WP_Error|null
	 */
	protected function unshown( $page_id ) {
		$document_id = (string) get_post_meta( (int) $page_id, self::ID_META_KEY, true );
		$on_page     = ContentBlockService::documentsIn( parse_blocks( (string) get_post_field( 'post_content', $page_id ) ) );

		if ( array_intersect( array( '', $document_id ), $on_page ) || $this->templatesShowing( $page_id ) ) {
			return null;
		}

		return new \WP_Error(
			'document_not_shown',
			__( 'Nothing was changed: the AI Content block was removed from this page, so the document would be saved but never shown. Ask the merchant whether they want the block back, which they can add in the editor.', 'surecart' ),
			array( 'status' => 409 )
		);
	}

	/**
	 * The document stored on a post.
	 *
	 * @param int $post_id The post ID.
	 *
	 * @return string
	 */
	public function read( $post_id ) {
		if ( empty( $post_id ) ) {
			return '';
		}

		return (string) get_post_meta( (int) $post_id, self::META_KEY, true );
	}

	/**
	 * Where a stored document renders; validate stored documents against this, never assume `page`.
	 *
	 * @param int $post_id The carrier post.
	 * @return string one of `ContentCompiler::destinations()`.
	 */
	public function destination( $post_id ) {
		$stored = (string) get_post_meta( (int) $post_id, self::DESTINATION_META_KEY, true );

		return '' === $stored ? 'page' : $stored;
	}

	/**
	 * The stored compile of a document, when it was compiled from exactly this document and destination.
	 *
	 * @param int    $post_id     The carrier post.
	 * @param string $document    The document about to render.
	 * @param string $destination Where it renders.
	 * @return array|null `markup` and `errors`, or null when the document must be compiled now.
	 */
	public function compiled( $post_id, $document, $destination ) {
		$stored = get_post_meta( (int) $post_id, self::COMPILED_META_KEY, true );

		return is_array( $stored ) && $this->compileKey( $document, $destination ) === ( $stored['key'] ?? '' ) ? $stored : null;
	}

	/**
	 * Record that a theme template or part now shows this carrier's document to everyone.
	 *
	 * @param int $post_id The carrier.
	 * @return void
	 */
	public function markSiteWide( $post_id ) {
		update_post_meta( (int) $post_id, self::SITE_WIDE_META_KEY, '1' );
	}

	/**
	 * Whether a block naming this carrier may show its document to the current viewer. The name is
	 * typed by whoever wrote the block, so a draft redesign stays with the people who can read it.
	 *
	 * @param int $post_id The carrier.
	 * @return bool
	 */
	public function isVisible( $post_id ) {
		if ( get_post_meta( (int) $post_id, self::SITE_WIDE_META_KEY, true ) ) {
			return true;
		}

		// A password protects the document wherever a block names it, not only on its own page.
		if ( post_password_required( $post_id ) ) {
			return current_user_can( 'edit_post', $post_id );
		}

		return 'publish' === get_post_status( $post_id ) || current_user_can( 'read_post', $post_id );
	}

	/**
	 * The blocks a carrier's document last compiled to. A stale compile still names the same store
	 * blocks, which is all that lookups such as "the checkout page's form" need.
	 *
	 * @param int $post_id The carrier post.
	 * @return array Parsed blocks.
	 */
	public function compiledBlocks( $post_id ) {
		$stored = get_post_meta( (int) $post_id, self::COMPILED_META_KEY, true );

		return is_array( $stored ) && ! empty( $stored['markup'] ) ? parse_blocks( (string) $stored['markup'] ) : array();
	}

	/**
	 * Compile a carrier's stored document once, so visitors render the result instead of compiling per view.
	 *
	 * @param int $post_id The carrier post.
	 * @return void
	 */
	public function storeCompiled( $post_id ) {
		$document = $this->read( $post_id );

		if ( '' === trim( $document ) ) {
			delete_post_meta( (int) $post_id, self::COMPILED_META_KEY );
			return;
		}

		$destination = $this->destination( $post_id );
		$compiler    = $this->compiler->for( $destination );
		$markup      = $compiler->compile( $document );

		update_post_meta(
			(int) $post_id,
			self::COMPILED_META_KEY,
			wp_slash(
				array(
					'key'    => $this->compileKey( $document, $destination ),
					'markup' => $markup,
					'errors' => $compiler->getErrors(),
				)
			)
		);
	}

	/**
	 * What a compile depends on: the plugin version covers the elements and rules, the salt the
	 * product and collection ids a compile resolved.
	 *
	 * @param string $document    The document.
	 * @param string $destination Where it renders.
	 * @return string
	 */
	protected function compileKey( $document, $destination ) {
		static $version = null;

		// Read from the header directly: this runs from a meta hook, which may fire with no app booted.
		$version = $version ?? get_file_data( SURECART_PLUGIN_FILE, array( 'Version' => 'Version' ) )['Version'];

		return md5( $version . '|' . get_option( self::COMPILE_SALT_OPTION, '' ) . '|' . $destination . '|' . $document );
	}

	/**
	 * Mark every stored compile stale, since compiles resolve product and collection ids.
	 *
	 * @return void
	 */
	public function invalidateCompiled() {
		update_option( self::COMPILE_SALT_OPTION, (string) microtime( true ), true );
	}

	/**
	 * Store a document on its carrier post.
	 *
	 * @param int    $post_id  The carrier post.
	 * @param string $document The authored document.
	 * @return bool|\WP_Error
	 */
	public function write( $post_id, $document ) {
		if ( empty( $post_id ) ) {
			return new \WP_Error( 'missing_post', __( 'A post is required to store a document on.', 'surecart' ), array( 'status' => 400 ) );
		}

		// Script is stripped by the meta's sanitize_callback, which core REST writes also reach.
		// Slashed because update_post_meta() unslashes, which would eat backslashes in CSS or JSON.
		return (bool) update_post_meta(
			(int) $post_id,
			self::META_KEY,
			wp_slash( $this->formatter->format( (string) $document ) )
		);
	}

	/**
	 * Change one attribute on one element.
	 *
	 * @param string $document The authored document.
	 * @param int    $index    The element's index in the outline.
	 * @param string $name     The authored attribute name.
	 * @param string $value    The new value. Empty removes it.
	 *
	 * @return string
	 */
	public function setAttribute( $document, $index, $name, $value ) {
		return $this->compiler->setAttribute( $document, (int) $index, $name, $value );
	}

	/**
	 * Change the element a line of copy sits in.
	 *
	 * @param string $document   The authored document.
	 * @param int    $text_index The copy node's index.
	 * @param string $tag        The tag to change to.
	 *
	 * @return string|\WP_Error
	 */
	public function setTag( $document, $text_index, $tag ) {
		return $this->structure->setTag( $document, (int) $text_index, $tag );
	}

	/**
	 * Where a note on one element points: its own snippet, or, when it repeats identically (a
	 * card in a list), the nearest enclosing element that is unique, with `inside` set.
	 *
	 * @param string $document The authored document.
	 * @param int    $ordinal  The element's position among start tags.
	 *
	 * @return array `anchor` (string|null) and `inside` (whether it points at an enclosing element).
	 */
	public function noteAnchor( $document, $ordinal ) {
		$anchor = $this->structure->anchor( $document, (int) $ordinal );

		if ( null !== $anchor ) {
			return array(
				'anchor' => $anchor,
				'inside' => false,
			);
		}

		foreach ( $this->structure->ancestors( $document, (int) $ordinal ) as $ancestor ) {
			$anchor = $this->structure->anchor( $document, $ancestor );

			if ( null !== $anchor ) {
				return array(
					'anchor' => $anchor,
					'inside' => true,
				);
			}
		}

		return array(
			'anchor' => null,
			'inside' => false,
		);
	}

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
		return $this->structure->setCopy( $document, (int) $text_index, $html );
	}

	/**
	 * Replace one text node's content.
	 *
	 * @param string $document   The authored document.
	 * @param int    $text_index The text node's index.
	 * @param string $text       The new text.
	 *
	 * @return string|\WP_Error
	 */
	public function setText( $document, $text_index, $text ) {
		// An emptied run disappears and shifts every later text index the editor holds.
		if ( '' === trim( (string) $text ) ) {
			return new \WP_Error( 'empty_text', __( 'Wording cannot be empty. Remove the element through your AI instead.', 'surecart' ), array( 'status' => 400 ) );
		}

		return $this->structure->setText( $document, (int) $text_index, $text );
	}

	/**
	 * Create or replace the page a document renders on.
	 *
	 * @param array $args {
	 *     The document and the page it goes on.
	 *
	 *     @type string $document_id A stable id chosen by the caller. Required.
	 *     @type string $document    The authored document. Required.
	 *     @type string $title       The page title. Required on create.
	 *     @type string $status      'draft' or 'publish'. A new page defaults to draft; an existing one keeps its status.
	 *     @type string $slug        Optional page slug, used only on create.
	 *     @type int    $page_id     An existing page to redesign, the first time a document_id is used.
	 * }
	 *
	 * @return array|\WP_Error
	 */
	public function apply( $args ) {
		$document_id = sanitize_key( $args['document_id'] ?? '' );
		$document    = (string) ( $args['document'] ?? '' );

		if ( empty( $document_id ) ) {
			return new \WP_Error( 'missing_document_id', __( 'A document_id is required so the page can be replaced rather than duplicated on a rerun.', 'surecart' ), array( 'status' => 400 ) );
		}

		if ( '' === trim( $document ) ) {
			return new \WP_Error( 'missing_document', __( 'A document is required.', 'surecart' ), array( 'status' => 400 ) );
		}

		if ( strlen( $document ) > self::MAX_LENGTH ) {
			return $this->tooLong();
		}

		$compiler = $this->compiler->for( (string) ( $args['destination'] ?? 'page' ) );

		$status  = (string) ( $args['status'] ?? '' );
		$page_id = $this->findPage( $document_id, true );
		$adopted = $page_id ? 0 : $this->adoptable( (int) ( $args['page_id'] ?? 0 ), $document_id );

		if ( is_wp_error( $adopted ) ) {
			return $adopted;
		}

		$page_id = $page_id ? $page_id : $adopted;
		$postarr = array( 'post_type' => 'page' );

		if ( in_array( $status, array( 'draft', 'publish' ), true ) ) {
			$postarr['post_status'] = $status;
		} elseif ( ! $page_id ) {
			$postarr['post_status'] = 'draft';
		}

		// The block carries the destination so the editor validates against the right tree. A page the
		// merchant has built around the block keeps their content; an adopted page is being redesigned,
		// and its revision keeps what it had.
		if ( ! $page_id || $adopted || $this->onlyMarker( get_post_field( 'post_content', $page_id ) ) ) {
			$postarr['post_content'] = $this->marker( (string) ( $args['destination'] ?? 'page' ) );
		} else {
			$unshown = $this->unshown( $page_id );

			if ( $unshown ) {
				return $unshown;
			}
		}

		if ( ! empty( $args['title'] ) ) {
			$postarr['post_title'] = sanitize_text_field( $args['title'] );
		}

		if ( $page_id ) {
			// Untrash rather than set the status, so the `__trashed` slug suffix is removed.
			if ( 'trash' === get_post_status( $page_id ) ) {
				wp_untrash_post( $page_id );
			}

			// WordPress saves a revision after an update, not before, so a page nobody has edited — the
			// checkout page the plugin created — would lose what it had.
			wp_save_post_revision( $page_id );

			// Compile before the content changes: the checkout page's current form is the store's
			// default, which the compile reads from the page as it is now.
			$this->store( $page_id, $document_id, $document, $args );

			$postarr['ID'] = $page_id;
			$result        = wp_update_post( $postarr, true );
		} else {
			if ( empty( $postarr['post_title'] ) ) {
				return new \WP_Error( 'missing_title', __( 'A title is required to create the page.', 'surecart' ), array( 'status' => 400 ) );
			}

			if ( ! empty( $args['slug'] ) ) {
				$postarr['post_name'] = sanitize_title( $args['slug'] );
			}

			$result = wp_insert_post( $postarr, true );

			if ( ! is_wp_error( $result ) ) {
				$this->store( (int) $result, $document_id, $document, $args );
			}
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$page_id = (int) $result;

		return array(
			'document_id' => $document_id,
			'page_id'     => $page_id,
			'status'      => get_post_status( $page_id ),
			'url'         => (string) get_permalink( $page_id ),
			'edit_url'    => (string) get_edit_post_link( $page_id, 'raw' ),
			'created'     => empty( $postarr['ID'] ),
			'adopted'     => (bool) $adopted,
			'problems'    => $compiler->validate( $document ),
		);
	}

	/**
	 * The error for a document over MAX_LENGTH.
	 *
	 * @return \WP_Error
	 */
	protected function tooLong() {
		return new \WP_Error(
			'document_too_long',
			/* translators: %d: maximum size in kilobytes. */
			sprintf( __( 'The document is larger than %d KB. Split it across pages, or move repeated markup into a product list.', 'surecart' ), (int) ( self::MAX_LENGTH / 1000 ) ),
			array( 'status' => 413 )
		);
	}

	/**
	 * Store a document on its carrier; writing it compiles it.
	 *
	 * @param int    $page_id     The carrier.
	 * @param string $document_id The caller's stable id.
	 * @param string $document    The authored document.
	 * @param array  $args        The apply() arguments.
	 * @return void
	 */
	protected function store( $page_id, $document_id, $document, $args ) {
		// Destination first, so the save-time compile runs once and for the right tree.
		update_post_meta( $page_id, self::DESTINATION_META_KEY, (string) ( $args['destination'] ?? 'page' ) );
		update_post_meta( $page_id, self::ID_META_KEY, $document_id );
		$this->write( $page_id, $document );
	}

	/**
	 * An existing page a new document may take over, such as the store's checkout or About page.
	 *
	 * @param int    $page_id     The page to redesign; 0 for none.
	 * @param string $document_id The document that will live on it.
	 *
	 * @return int|\WP_Error The page id, 0 when none was asked for.
	 */
	protected function adoptable( $page_id, $document_id ) {
		if ( ! $page_id ) {
			return 0;
		}

		if ( 'page' !== get_post_type( $page_id ) ) {
			return new \WP_Error( 'not_a_page', __( 'page_id must be an existing page.', 'surecart' ), array( 'status' => 404 ) );
		}

		$current = (string) get_post_meta( $page_id, self::ID_META_KEY, true );

		if ( '' !== $current && $current !== $document_id ) {
			return new \WP_Error(
				'page_has_document',
				/* translators: %s: the document_id already on the page. */
				sprintf( __( 'That page already carries the document "%s". Reuse that document_id to change it.', 'surecart' ), $current ),
				array( 'status' => 409 )
			);
		}

		return $page_id;
	}

	/**
	 * Block markup as a whole page of a block theme: between the theme's header and footer.
	 *
	 * @param string $markup The page body.
	 * @return string
	 */
	public function inThemeChrome( $markup ) {
		return '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->'
			. '<!-- wp:group {"tagName":"main"} --><main class="wp-block-group">' . $markup . '</main><!-- /wp:group -->'
			. '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
	}

	/**
	 * Whether page content is nothing but the builder block (or empty), so rewriting it loses nothing.
	 *
	 * @param string $content The page's post_content.
	 *
	 * @return bool
	 */
	protected function onlyMarker( $content ) {
		$blocks = array_values( array_filter( parse_blocks( (string) $content ), fn( $block ) => null !== $block['blockName'] || '' !== trim( $block['innerHTML'] ) ) );

		return empty( $blocks ) || ( 1 === count( $blocks ) && ContentBlockService::BLOCK_NAME === $blocks[0]['blockName'] );
	}

	/**
	 * The block markup that renders a document on its page.
	 *
	 * @param string $destination one of `ContentCompiler::destinations()`.
	 *
	 * @return string
	 */
	protected function marker( $destination ) {
		if ( 'page' === $destination ) {
			return self::BLOCK_MARKER;
		}

		return serialize_block(
			array(
				'blockName'    => ContentBlockService::BLOCK_NAME,
				'attrs'        => array( 'destination' => $destination ),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);
	}

	/**
	 * Replace exact strings in a stored document; all or nothing, and each `old_str` must occur once.
	 *
	 * @param string      $document_id The caller's stable id.
	 * @param array       $edits       List of `array( 'old_str' => …, 'new_str' => … )`.
	 * @param string|null $destination Override the stored destination for validation.
	 *
	 * @return array|\WP_Error
	 */
	public function patch( $document_id, $edits, $destination = null ) {
		$page_id = $this->findPage( sanitize_key( $document_id ) );

		if ( empty( $page_id ) ) {
			return new \WP_Error(
				'unknown_document',
				__( 'No document has that id. Call list-content to see what exists, or apply-content to create it.', 'surecart' ),
				array( 'status' => 404 )
			);
		}

		if ( empty( $edits ) || ! is_array( $edits ) ) {
			return new \WP_Error( 'missing_edits', __( 'At least one edit is required.', 'surecart' ), array( 'status' => 400 ) );
		}

		$unshown = $this->unshown( $page_id );

		if ( $unshown ) {
			return $unshown;
		}

		$document = (string) $this->read( $page_id );
		$before   = strlen( $document );
		$applied  = array();

		foreach ( array_values( $edits ) as $position => $edit ) {
			$old = (string) ( $edit['old_str'] ?? '' );
			$new = (string) ( $edit['new_str'] ?? '' );

			if ( '' === $old ) {
				return new \WP_Error(
					'missing_old_str',
					sprintf(
						// translators: %d is the position of the edit in the list.
						__( 'Edit %d has no old_str. To add to a document, anchor the insertion on a string already in it and include that string in new_str.', 'surecart' ),
						$position + 1
					),
					array( 'status' => 400 )
				);
			}

			$found = substr_count( $document, $old );

			if ( 1 !== $found ) {
				return new \WP_Error(
					0 === $found ? 'old_str_not_found' : 'old_str_not_unique',
					0 === $found
						? sprintf(
							// translators: %d is the position of the edit in the list.
							__( 'Edit %d: old_str is not in the document. Read the current document back with list-content and copy from it — a stored document is reformatted on save, so indentation rarely matches what you sent.', 'surecart' ),
							$position + 1
						)
						: sprintf(
							// translators: 1: the position of the edit in the list, 2: how many times the string appears.
							__( 'Edit %1$d: old_str appears %2$d times, so which one to change is ambiguous. Extend it with the surrounding lines until it is unique.', 'surecart' ),
							$position + 1,
							$found
						),
					array( 'status' => 400 )
				);
			}

			$document  = (string) substr_replace( $document, $new, (int) strpos( $document, $old ), strlen( $old ) );
			$applied[] = array(
				'old_bytes' => strlen( $old ),
				'new_bytes' => strlen( $new ),
			);
		}

		if ( strlen( $document ) > self::MAX_LENGTH ) {
			return $this->tooLong();
		}

		// Writing meta saves no revision; without one either side, an edit has no way back.
		wp_save_post_revision( $page_id );

		$saved = $this->write( $page_id, $document );

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		$destination = null === $destination || '' === $destination
			? $this->destination( $page_id )
			: (string) $destination;

		// A page-applied document corrected to another destination needs that destination on its marker.
		if ( 'page' !== $destination && self::BLOCK_MARKER === get_post_field( 'post_content', $page_id ) ) {
			wp_update_post(
				array(
					'ID'           => $page_id,
					'post_content' => $this->marker( $destination ),
				)
			);

			update_post_meta( $page_id, self::DESTINATION_META_KEY, $destination );
		}

		wp_save_post_revision( $page_id );

		$stored = $this->read( $page_id );

		// Saving already compiled it; reuse those errors rather than compiling the same document again.
		$compiled = $this->compiled( $page_id, $stored, $destination );

		return array(
			'document_id'  => sanitize_key( $document_id ),
			'page_id'      => $page_id,
			'edits'        => count( $applied ),
			'bytes_before' => $before,
			// Read back rather than measured, because storing reformats the document.
			'bytes_after'  => strlen( $stored ),
			'url'          => (string) get_permalink( $page_id ),
			'edit_url'     => (string) get_edit_post_link( $page_id, 'raw' ),
			'problems'     => $compiled ? (array) ( $compiled['errors'] ?? array() ) : $this->compiler->for( $destination )->validate( $stored ),
		);
	}

	/**
	 * The page carrying a document id, if one exists.
	 *
	 * @param string $document_id   The caller's stable id.
	 * @param bool   $include_trash Whether a trashed page counts as found.
	 * @return int
	 */
	public function findPage( $document_id, $include_trash = false ) {
		$document_id = sanitize_key( $document_id );

		// WP_Query drops an empty meta_value, which would match the oldest page carrying any document.
		if ( '' === $document_id ) {
			return 0;
		}

		$statuses = array( 'draft', 'publish', 'pending', 'private' );

		if ( $include_trash ) {
			$statuses[] = 'trash';
		}

		$pages = get_posts(
			array(
				'post_type'        => 'page',
				'post_status'      => $statuses,
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => false,
				// The original carrier wins over a duplicate that copied its meta.
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'meta_key'         => self::ID_META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'       => $document_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		return empty( $pages ) ? 0 : (int) $pages[0];
	}

	/**
	 * Every page built from a document.
	 *
	 * @return array
	 */
	public function listPages() {
		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => array( 'draft', 'publish', 'pending', 'private' ),
				'posts_per_page' => 100,
				'meta_key'       => self::ID_META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);

		return array_map(
			function ( $page ) {
				return array(
					'document_id' => (string) get_post_meta( $page->ID, self::ID_META_KEY, true ),
					'page_id'     => $page->ID,
					'title'       => $page->post_title,
					'status'      => $page->post_status,
					'destination' => $this->destination( $page->ID ),
					'url'         => (string) get_permalink( $page ),
					'bytes'       => strlen( $this->read( $page->ID ) ),
				);
			},
			$pages
		);
	}
}
