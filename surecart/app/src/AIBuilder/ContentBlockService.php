<?php

namespace SureCart\AIBuilder;

/**
 * Server side of the `surecart/ai-content-builder` block: document meta, render and editor settings.
 */
class ContentBlockService {
	/**
	 * Block name.
	 *
	 * @var string
	 */
	const BLOCK_NAME = 'surecart/ai-content-builder';

	/**
	 * Script module handle for the document interactivity store, registered by blocks-next.
	 *
	 * @var string
	 */
	const STORE_MODULE = '@surecart/ai-content-builder';

	/**
	 * The handle WordPress generates for the block's `editorScript`.
	 *
	 * @var string
	 */
	const EDITOR_HANDLE = 'surecart-ai-content-builder-editor-script';

	/**
	 * Post types that can carry a document in their meta.
	 *
	 * @var string[]
	 */
	const POST_TYPES = array( 'page', 'post' );

	/**
	 * The service.
	 *
	 * @var ContentService
	 */
	protected $content;

	/**
	 * On-page editing, when an editor has it switched on.
	 *
	 * @var LiveEditService|null
	 */
	protected $live;

	/**
	 * Carriers whose document is rendering right now.
	 *
	 * @var int[]
	 */
	protected $rendering = array();

	/**
	 * Constructor.
	 *
	 * @param ContentService       $content The service.
	 * @param LiveEditService|null $live    On-page editing.
	 */
	public function __construct( ContentService $content, $live = null ) {
		$this->content = $content;
		$this->live    = $live;
	}

	/**
	 * Bootstrap.
	 *
	 * @return void
	 */
	public function bootstrap() {
		add_action( 'init', array( $this, 'registerMeta' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'editorAssets' ) );
		add_action( 'enqueue_block_assets', array( $this, 'editorCanvasAssets' ) );
		add_action( 'added_post_meta', array( $this, 'compileOnSave' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'compileOnSave' ), 10, 3 );
		add_filter( 'surecart/post/blocks', array( $this, 'expandBlocks' ), 10, 2 );

		foreach ( self::POST_TYPES as $post_type ) {
			add_filter( "rest_prepare_{$post_type}", array( $this, 'withholdProtectedDocument' ), 10, 3 );
		}

		foreach ( array( 'created_sc_collection', 'edited_sc_collection', 'delete_sc_collection' ) as $hook ) {
			add_action( $hook, array( $this->content, 'invalidateCompiled' ), 10, 0 );
		}
		add_action( 'wp_insert_post', array( $this, 'invalidateOnNewProduct' ), 10, 3 );
		add_action( 'deleted_post', array( $this, 'invalidateOnDeletedProduct' ), 10, 2 );
	}

	/**
	 * A new product post can resolve a `product-id` that compiled to nothing.
	 *
	 * @param int      $post_id The post id.
	 * @param \WP_Post $post    The post.
	 * @param bool     $update  Whether this updates an existing post.
	 * @return void
	 */
	public function invalidateOnNewProduct( $post_id, $post, $update ) {
		if ( ! $update && 'sc_product' === $post->post_type ) {
			$this->content->invalidateCompiled();
		}
	}

	/**
	 * A deleted product post leaves compiles pointing at a post id that no longer exists.
	 *
	 * @param int      $post_id The post id.
	 * @param \WP_Post $post    The post.
	 * @return void
	 */
	public function invalidateOnDeletedProduct( $post_id, $post ) {
		if ( $post instanceof \WP_Post && 'sc_product' === $post->post_type ) {
			$this->content->invalidateCompiled();
		}
	}

	/**
	 * Compile a document whenever it, or where it renders, is saved — by any path, revisions included.
	 *
	 * @param int    $meta_id  The meta row id.
	 * @param int    $post_id  The post.
	 * @param string $meta_key The meta key written.
	 * @return void
	 */
	public function compileOnSave( $meta_id, $post_id, $meta_key ) {
		// Revisions keep the document for rollback; restoring one writes the parent, which compiles.
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( in_array( $meta_key, array( ContentService::META_KEY, ContentService::DESTINATION_META_KEY ), true ) ) {
			$this->content->storeCompiled( (int) $post_id );
		}
	}

	/**
	 * Load CodeMirror's styles into the iframed editor canvas, where the source pane renders.
	 *
	 * @return void
	 */
	public function editorCanvasAssets() {
		if ( is_admin() ) {
			wp_enqueue_style( 'wp-codemirror' );
		}
	}

	/**
	 * Give each builder block the blocks its document compiled to, so the store still finds the
	 * checkout form or dashboard on a designed page — the default checkout form is read from the
	 * checkout page's blocks, and cache and cart rules look for them too.
	 *
	 * @param array    $blocks Parsed blocks.
	 * @param \WP_Post $post   The post they belong to.
	 * @return array
	 */
	public function expandBlocks( $blocks, $post ) {
		return array_map(
			function ( $block ) use ( $post ) {
				if ( self::BLOCK_NAME !== ( $block['blockName'] ?? '' ) ) {
					$block['innerBlocks'] = $this->expandBlocks( (array) ( $block['innerBlocks'] ?? array() ), $post );
					return $block;
				}

				$document_id = sanitize_key( $block['attrs']['document'] ?? '' );
				$carrier     = '' === $document_id ? (int) $post->ID : $this->content->findPage( $document_id );

				// Compiled documents never contain the builder block, so this cannot recurse.
				$block['innerBlocks'] = $carrier ? $this->content->compiledBlocks( $carrier ) : array();

				return $block;
			},
			(array) $blocks
		);
	}

	/**
	 * Every document a block tree renders, in order.
	 *
	 * @param array $blocks Parsed blocks.
	 *
	 * @return array Each block's `document` attribute — '' for one rendering its post's own document.
	 */
	public static function documentsIn( array $blocks ) {
		$found = array();

		foreach ( $blocks as $block ) {
			if ( self::BLOCK_NAME === ( $block['blockName'] ?? '' ) ) {
				$found[] = (string) ( $block['attrs']['document'] ?? '' );
				continue;
			}

			$found = array_merge( $found, self::documentsIn( (array) ( $block['innerBlocks'] ?? array() ) ) );
		}

		return $found;
	}

	/**
	 * Strip script from a document unless its author may write script.
	 *
	 * @param string $document The incoming document.
	 * @return string
	 */
	public function sanitizeDocument( $document ) {
		if ( current_user_can( 'unfiltered_html' ) ) {
			return $document;
		}

		return $this->content->compiler()->sanitize( (string) $document );
	}

	/**
	 * Register the document meta.
	 *
	 * @return void
	 */
	public function registerMeta() {
		$auth = function ( $allowed, $meta_key, $post_id ) {
			return current_user_can( 'edit_post', $post_id );
		};

		foreach ( self::POST_TYPES as $post_type ) {
			register_post_meta(
				$post_type,
				ContentService::META_KEY,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => array( $this, 'sanitizeDocument' ),
					'auth_callback'     => $auth,
					// On-page edits have no editor undo history; revisions are their rollback.
					'revisions_enabled' => true,
				)
			);

			register_post_meta(
				$post_type,
				ContentService::ID_META_KEY,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'sanitize_key',
					'auth_callback'     => $auth,
				)
			);
		}
	}

	/**
	 * Keep a password-protected post's document out of REST. Core withholds the content of such a
	 * post until the password is sent, but returns its meta to anyone.
	 *
	 * @param \WP_REST_Response $response The response.
	 * @param \WP_Post          $post     The post.
	 * @param \WP_REST_Request  $request  The request.
	 * @return \WP_REST_Response
	 */
	public function withholdProtectedDocument( $response, $post, $request ) {
		$data = $response->get_data();

		if ( empty( $data['meta'][ ContentService::META_KEY ] )
			|| '' === (string) $post->post_password
			|| current_user_can( 'edit_post', $post->ID )
			|| hash_equals( (string) $post->post_password, (string) $request['password'] ) ) {
			return $response;
		}

		$data['meta'][ ContentService::META_KEY ] = '';
		$response->set_data( $data );

		return $response;
	}

	/**
	 * Render the block's named document (`document` attribute) or, without one, the viewed post's.
	 *
	 * @param array $attributes Block attributes.
	 *
	 * @return string
	 */
	public function render( $attributes = array() ) {
		$document_id = sanitize_key( $attributes['document'] ?? '' );

		// The carrier stores the saved document; a staged preview is keyed to the viewed post,
		// which differs when a template-hosted document renders on a product.
		$viewed  = (int) get_the_ID();
		$carrier = '' !== $document_id ? (int) $this->content->findPage( $document_id ) : $viewed;

		$document    = $this->content->stagedPreview( $viewed, $document_id );
		$previewing  = null !== $document;
		$destination = (string) ( $attributes['destination'] ?? 'page' );
		$live        = '';
		$saved       = null === $document && $carrier;

		// A document can only reach itself through hand-written markup, but it must never loop.
		if ( in_array( $carrier, $this->rendering, true ) ) {
			return '';
		}

		if ( '' !== $document_id && $carrier && ! $this->content->isVisible( $carrier ) ) {
			return '';
		}

		// Viewing a header's or footer's own page, the theme's part would show the document a second
		// time beside the page's copy; the page's copy is the one that is edited, so it stays.
		if ( '' !== $document_id && $carrier && $carrier === $viewed && is_singular()
			&& in_array( '', self::documentsIn( parse_blocks( (string) get_post_field( 'post_content', $viewed ) ) ), true ) ) {
			return '';
		}

		if ( $saved ) {
			$document = $this->content->read( $carrier );

			// Only the saved document is editable on the page; a staged preview is the editor's.
			if ( ! empty( $document ) && $this->live ) {
				$prepared = $this->live->prepare( $document, $carrier, $destination );
				$document = $prepared['document'];
				$live     = $prepared['attributes'];
			}
		}

		if ( empty( $document ) ) {
			return '';
		}

		// The saved document renders its stored compile, recompiled once when stale (a plugin update).
		// A preview or an on-page-editing copy differs from what was saved, so those compile here.
		$stored = $carrier ? $this->content->compiled( $carrier, $document, $destination ) : null;

		if ( ! $stored && $saved && '' === $live && $this->content->destination( $carrier ) === $destination ) {
			$this->content->storeCompiled( $carrier );
			$stored = $this->content->compiled( $carrier, $document, $destination );
		}

		$this->rendering[] = $carrier;

		if ( $stored ) {
			$html   = sc_pre_render_blocks( (string) $stored['markup'] );
			$errors = (array) $stored['errors'];
		} else {
			$compiler = $this->content->compiler()->for( $destination );
			$html     = $compiler->render( $document );
			$errors   = $compiler->getErrors();
		}

		array_pop( $this->rendering );

		$classes = array( 'sc-ai-content' );
		if ( in_array( $attributes['align'] ?? '', array( 'wide', 'full' ), true ) ) {
			$classes[] = 'align' . $attributes['align'];
		}

		$this->enqueueStore( $document );

		// The block editor lists a preview's problems beside it, so the frame does not repeat them.
		return '<div class="' . esc_attr( implode( ' ', $classes ) ) . '"' . $live . '>'
			. ( $previewing ? '' : $this->problemNotice( $errors ) )
			. $html
			. '</div>';
	}

	/**
	 * Load the document interactivity store when the document uses directives.
	 *
	 * The wrapper deliberately gets no `data-wp-interactive`: it would capture unqualified
	 * `state.x` in nested SureCart blocks, so authors declare the namespace on their own region.
	 *
	 * @param string $document The authored document.
	 * @return void
	 */
	protected function enqueueStore( $document ) {
		if ( false !== strpos( $document, 'data-wp-' ) ) {
			wp_enqueue_script_module( self::STORE_MODULE );
		}
	}

	/**
	 * Compile problems, shown only to someone who can act on them.
	 *
	 * @param array $problems The problems.
	 *
	 * @return string
	 */
	protected function problemNotice( $problems ) {
		if ( empty( $problems ) || ! current_user_can( 'edit_posts' ) ) {
			return '';
		}

		$items = '';
		foreach ( $problems as $problem ) {
			$items .= '<li>' . esc_html( $problem ) . '</li>';
		}

		// The detail is written for the document's author, so the lead-in tells a merchant what to do.
		return '<div class="sc-ai-content__problems">'
			. '<strong>' . esc_html(
				sprintf(
					/* translators: %d: number of problems. */
					_n(
						'This page has %d problem that needs fixing.',
						'This page has %d problems that need fixing.',
						count( $problems ),
						'surecart'
					),
					count( $problems )
				)
			) . '</strong>'
			. '<p>' . esc_html__( 'Ask whoever built this page to fix it — the notes below tell them exactly what to change. Shoppers never see this.', 'surecart' ) . '</p>'
			. '<ul>' . $items . '</ul>'
			. '</div>';
	}

	/**
	 * Add server-side settings and translations to the block's `editorScript`.
	 *
	 * @return void
	 */
	public function editorAssets() {
		// False when the user disabled syntax highlighting; the pane then falls back to a textarea.
		$code_editor = wp_enqueue_code_editor(
			array(
				'type'       => 'text/html',
				'codemirror' => array(
					'lineNumbers'    => true,
					'lineWrapping'   => true,
					'autoRefresh'    => true,
					'indentUnit'     => 4,
					'indentWithTabs' => true,
				),
			)
		);

		wp_set_script_translations( self::EDITOR_HANDLE, 'surecart' );

		wp_localize_script(
			self::EDITOR_HANDLE,
			'scAiContentBuilder',
			array(
				'codeEditor'       => $code_editor ? $code_editor : null,
				'metaKey'          => ContentService::META_KEY,
				'restPath'         => '/' . ContentRestController::NAMESPACE_V1 . '/ai-content-builder',
				'liveEditUrl'      => $this->live ? $this->live->editorUrl( get_post() ) : '',
				// The site editor switches parts without a reload, so the block picks its own.
				'dashboardEditUrl' => $this->live ? $this->live->dashboardUrls() : array(),
			)
		);
	}
}
