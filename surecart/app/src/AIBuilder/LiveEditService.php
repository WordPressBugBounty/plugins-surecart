<?php

namespace SureCart\AIBuilder;

use SureCart\CustomerDashboard\CustomerDashboardService;
use SureCart\CustomerDashboard\Router;

/**
 * Click-to-edit on the published page, switched on per request by a nonce'd "Edit with AI" link.
 */
class LiveEditService {
	/**
	 * The query argument that turns edit mode on. Its value is the nonce.
	 *
	 * @var string
	 */
	const QUERY_VAR = 'sc_live_edit';

	/**
	 * Nonce action for the edit-mode link.
	 *
	 * @var string
	 */
	const NONCE_ACTION = 'sc_live_edit';

	/**
	 * Script and style handle.
	 *
	 * @var string
	 */
	const HANDLE = 'surecart-ai-content-live';

	/**
	 * The service.
	 *
	 * @var ContentService
	 */
	protected $content;

	/**
	 * Documents rendered on this request that the current user may edit.
	 *
	 * @var array
	 */
	protected $documents = array();

	/**
	 * Whether edit mode is on for this request, once worked out.
	 *
	 * @var bool|null
	 */
	protected $active = null;

	/**
	 * Constructor.
	 *
	 * @param ContentService $content The service.
	 */
	public function __construct( ContentService $content ) {
		$this->content = $content;
	}

	/**
	 * Bootstrap.
	 *
	 * @return void
	 */
	public function bootstrap() {
		add_action( 'template_redirect', array( $this, 'preventCaching' ) );
		add_action( 'admin_bar_menu', array( $this, 'adminBar' ), 100 );
		// Before print_footer_scripts (20), so the editor's script can still be enqueued.
		add_action( 'wp_footer', array( $this, 'footer' ), 5 );
	}

	/**
	 * Whether this request is in edit mode.
	 *
	 * @return bool
	 */
	public function isActive() {
		if ( null === $this->active ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- this is the nonce check.
			$nonce        = isset( $_GET[ self::QUERY_VAR ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::QUERY_VAR ] ) ) : '';
			$this->active = '' !== $nonce && is_user_logged_in() && false !== wp_verify_nonce( $nonce, self::NONCE_ACTION );
		}

		return $this->active;
	}

	/**
	 * An edit-mode page is personal to its editor; no cache may keep or serve it.
	 *
	 * @return void
	 */
	public function preventCaching() {
		if ( $this->isActive() ) {
			nocache_headers();
		}
	}

	/**
	 * Remember an editable document for the entry link, and annotate it in edit mode.
	 *
	 * @param string $document    The stored document.
	 * @param int    $carrier     The page that stores it.
	 * @param string $destination one of `ContentCompiler::destinations()`.
	 *
	 * @return array `document` to render and `attributes` for the wrapper.
	 */
	public function prepare( $document, $carrier, $destination ) {
		$unchanged = array(
			'document'   => $document,
			'attributes' => '',
		);

		if ( ! $carrier || ! current_user_can( 'edit_post', $carrier ) ) {
			return $unchanged;
		}

		$index             = count( $this->documents );
		$this->documents[] = array(
			'page'        => (int) $carrier,
			'restPath'    => rest_get_route_for_post( $carrier ),
			'documentId'  => (string) get_post_meta( $carrier, ContentService::ID_META_KEY, true ),
			'destination' => (string) $destination,
			'title'       => get_the_title( $carrier ),
			'editUrl'     => (int) get_queried_object_id() === (int) $carrier ? (string) get_edit_post_link( $carrier, 'raw' ) : '',
		);

		if ( ! $this->isActive() ) {
			return $unchanged;
		}

		// Handed to the editor so it starts without fetching and describing each document again.
		$described                             = $this->content->describe( $document, $destination, false );
		$this->documents[ $index ]['document'] = $document;
		$this->documents[ $index ]['nodes']    = $described['nodes'];
		$this->documents[ $index ]['elements'] = $described['elements'];

		return array(
			'document'   => $this->content->annotate( $document ),
			'attributes' => ' data-sc-live="' . esc_attr( (string) $index ) . '"',
		);
	}

	/**
	 * The link that turns edit mode on for this page.
	 *
	 * @return string
	 */
	public function enterUrl() {
		return $this->urlFor( '' );
	}

	/**
	 * A URL with edit mode turned on.
	 *
	 * @param string $url The page URL; empty for the current one.
	 * @return string
	 */
	public function urlFor( $url ) {
		$nonce = wp_create_nonce( self::NONCE_ACTION );

		// Empty means this page, query included, so a draft preview (?p=…&preview=true) stays a preview.
		return add_query_arg( self::QUERY_VAR, $nonce, '' === $url ? $this->currentUri() : $url );
	}

	/**
	 * This request's path and query. A leading `//` would make it a link to another host.
	 *
	 * @return string
	 */
	protected function currentUri() {
		$uri = (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		// The buy page rewrites REQUEST_URI to the absolute URL; keep only its path and query.
		if ( preg_match( '#^[a-z][a-z0-9+.-]*://#i', $uri ) ) {
			$parts = wp_parse_url( $uri );
			$uri   = ( $parts['path'] ?? '' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
		}

		return '/' . ltrim( $uri, '/' );
	}

	/**
	 * Where the block editor's "Edit on page" goes: the edited page, or a product for a product template.
	 *
	 * @param \WP_Post|null $post The post being edited, if any.
	 * @return string Empty when there is nowhere to go.
	 */
	public function editorUrl( $post ) {
		if ( $post instanceof \WP_Post && 'sc_product' !== $post->post_type && is_post_type_viewable( $post->post_type ) ) {
			return $this->urlFor( 'publish' === $post->post_status ? get_permalink( $post ) : get_preview_post_link( $post ) );
		}

		$products = get_posts(
			array(
				'post_type'      => 'sc_product',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);

		return $products ? $this->urlFor( get_permalink( $products[0] ) ) : '';
	}

	/**
	 * Where "Edit on page" goes for each customer dashboard part: the dashboard, at a screen that renders it.
	 *
	 * @return array Edit-mode URLs keyed by template part slug. A part with no such screen is left out:
	 *               the sign-in screen (the editor is signed in) and a record's screen (it needs an id).
	 */
	public function dashboardUrls() {
		$dashboard = \SureCart::customerDashboard();

		if ( ! $dashboard->usesBlocks() ) {
			return array();
		}

		$urls = array();

		foreach ( Router::screens() as $screen ) {
			$args = Router::args( $screen );

			if ( 'home' === $screen || ( $args && Router::ROUTES[ $args['model'] ][ $args['action'] ] === $screen ) ) {
				$urls[ Router::slug( $screen ) ] = $this->urlFor( $dashboard->url( $args ) );
			}
		}

		// The layout renders around every screen.
		$urls[ Router::slug() ] = $urls[ Router::slug( 'home' ) ];

		return $urls;
	}

	/**
	 * Editable pages carrying the viewed page's documents, read from blocks since the toolbar prints before render.
	 *
	 * @return int[] Page ids.
	 */
	public function editablePages() {
		// Runs on every front-end view with the toolbar; skip the block parsing for non-editors.
		if ( ! current_user_can( 'edit_posts' ) ) {
			return array();
		}

		$post = is_singular() ? get_queried_object() : null;

		if ( ! $post instanceof \WP_Post ) {
			return array();
		}

		// The block dashboard renders its template parts, never the page's own content. The page
		// template check first keeps every other page off the dashboard service.
		$dashboard = is_page_template( CustomerDashboardService::PAGE_TEMPLATE ) ? \SureCart::customerDashboard()->templates() : null;
		$blocks    = $dashboard && $dashboard->isActive()
			? parse_blocks( implode( '', array_map( array( $dashboard, 'content' ), $dashboard->renderedSlugs() ) ) )
			: parse_blocks( (string) $post->post_content );

		if ( is_singular( 'sc_product' ) ) {
			$blocks = array_merge( $blocks, $this->productTemplateBlocks() );
		}

		$pages = array();

		foreach ( ContentBlockService::documentsIn( $this->withTemplateParts( $blocks ) ) as $document_id ) {
			$page = '' === $document_id ? (int) $post->ID : (int) $this->content->findPage( $document_id );

			if ( $page && '' !== (string) $this->content->read( $page ) && current_user_can( 'edit_post', $page ) ) {
				$pages[] = $page;
			}
		}

		return array_values( array_unique( $pages ) );
	}

	/**
	 * The blocks of the template a product page, or its instant checkout page, renders through.
	 *
	 * @return array
	 */
	protected function productTemplateBlocks() {
		$product = function_exists( 'sc_get_product' ) ? sc_get_product() : null;

		if ( empty( $product ) ) {
			return array();
		}

		// The buy page is a singular product too; its query var says which template it renders.
		$service  = ProductTemplateService::forPage( \SureCart\Models\BuyLink::isBuyPageRequest() ? 'instant-checkout' : 'product' );
		$template = $service->templateFor( $product );

		return $template ? parse_blocks( (string) $template->content ) : array();
	}

	/**
	 * Inline the parts a template pulls in, so a document inside one is found.
	 *
	 * @param array $blocks Parsed blocks.
	 * @param int   $depth  How deep this is, to stop a part that includes itself.
	 *
	 * @return array
	 */
	protected function withTemplateParts( array $blocks, $depth = 0 ) {
		foreach ( $blocks as &$block ) {
			if ( 'core/template-part' === ( $block['blockName'] ?? '' ) && $depth < 3 && ! empty( $block['attrs']['slug'] ) ) {
				$theme = $block['attrs']['theme'] ?? get_stylesheet();
				$part  = get_block_template( $theme . '//' . $block['attrs']['slug'], 'wp_template_part' );

				$block['innerBlocks'] = $part ? parse_blocks( (string) $part->content ) : array();
			}

			$block['innerBlocks'] = $this->withTemplateParts( (array) ( $block['innerBlocks'] ?? array() ), $depth + 1 );
		}

		return $blocks;
	}

	/**
	 * Add the enter/exit edit-mode item to the toolbar, under SureCart's product menu when present.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar The toolbar.
	 * @return void
	 */
	public function adminBar( $wp_admin_bar ) {
		if ( is_admin() || ! is_admin_bar_showing() ) {
			return;
		}

		$toolbar = \SureCart::adminToolbar();

		if ( ! $toolbar->isEnabled() ) {
			return;
		}

		$pages = $this->editablePages();

		if ( empty( $pages ) ) {
			return;
		}

		$item = array(
			'id'    => 'surecart-ai-edit',
			'title' => $this->isActive() ? __( 'Exit AI editing', 'surecart' ) : __( 'Edit with AI', 'surecart' ),
			'href'  => $this->isActive() ? remove_query_arg( self::QUERY_VAR, $this->currentUri() ) : $this->enterUrl(),
		);

		// Pages that own a SureCart menu (product, customer dashboard) hold it there; not every one has the design group.
		if ( $wp_admin_bar->get_node( 'surecart-toolbar' ) ) {
			$parent = $wp_admin_bar->get_node( 'surecart-design' ) ? 'surecart-design' : 'surecart-toolbar';
			$wp_admin_bar->add_node( array_merge( $item, array( 'parent' => $parent ) ) );
			$this->keepEditingAcrossScreens( $wp_admin_bar );
			return;
		}

		$toolbar->printIconStyle( 'surecart-ai-edit' );
		$wp_admin_bar->add_node( $item );
	}

	/**
	 * While editing the dashboard with AI, its screen links open each screen here, still in edit
	 * mode, instead of in the Site Editor. A screen without a document just shows its default.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar The toolbar, after the dashboard added its menu.
	 * @return void
	 */
	public function keepEditingAcrossScreens( $wp_admin_bar ) {
		if ( ! $this->isActive() ) {
			return;
		}

		// Sign In and a record's screen have no URL here, so they stay in the Site Editor.
		foreach ( $this->dashboardUrls() as $slug => $url ) {
			$id = 'surecart-dashboard-template-' . substr( $slug, strlen( Router::slug() . '-' ) );

			// Only the link of a node the dashboard added changes.
			if ( $wp_admin_bar->get_node( $id ) ) {
				$wp_admin_bar->add_node(
					array(
						'id'   => $id,
						'href' => $url,
					)
				);
			}
		}
	}

	/**
	 * Start the editor in edit mode; otherwise offer a way in when there is no toolbar to hold one.
	 *
	 * @return void
	 */
	public function footer() {
		if ( empty( $this->documents ) ) {
			return;
		}

		if ( $this->isActive() ) {
			$this->enqueueEditor();
			return;
		}

		if ( is_admin_bar_showing() ) {
			return;
		}

		$link = array(
			'url'   => $this->enterUrl(),
			'label' => __( 'Edit with AI', 'surecart' ),
		);

		// Built with DOM calls, never innerHTML, so nothing in the URL or label can become markup.
		// Skipped inside a frame (the block editor's preview, the Customizer): editing happens on
		// the page itself, and those frames hold clicks anyway.
		wp_print_inline_script_tag(
			'(function(l){if(window.self!==window.top){return;}var a=document.createElement("a");a.href=l.url;a.textContent=l.label;a.className="sc-live-entry";'
			. 'a.style.cssText="position:fixed;left:16px;bottom:16px;z-index:99999;padding:10px 16px;border-radius:999px;background:#1e1e1e;color:#fff;font:600 13px/1 system-ui,sans-serif;text-decoration:none;box-shadow:0 4px 16px rgba(0,0,0,.2)";'
			. 'document.body.appendChild(a);})(' . wp_json_encode( $link ) . ');'
		);
	}

	/**
	 * Load the on-page editor and hand it what only the server knows.
	 *
	 * @return void
	 */
	protected function enqueueEditor() {
		$base  = 'packages/blocks-next/build/blocks/ai-content-builder/';
		$asset = sc_get_asset_file( SURECART_PLUGIN_DIR . '/' . $base . 'live.asset.php' );

		wp_enqueue_script(
			self::HANDLE,
			plugins_url( $base . 'live.js', SURECART_PLUGIN_FILE ),
			$asset['dependencies'] ?? array(),
			$asset['version'] ?? \SureCart::plugin()->version(),
			true
		);

		wp_enqueue_style(
			self::HANDLE,
			plugins_url( $base . 'live.css', SURECART_PLUGIN_FILE ),
			array(),
			$asset['version'] ?? \SureCart::plugin()->version()
		);

		wp_style_add_data( self::HANDLE, 'rtl', 'replace' );
		wp_set_script_translations( self::HANDLE, 'surecart' );

		wp_add_inline_script(
			self::HANDLE,
			'window.scAiContentLive = ' . wp_json_encode(
				array(
					'documents'   => $this->documents,
					'restPath'    => '/' . ContentRestController::NAMESPACE_V1 . '/ai-content-builder',
					'metaKey'     => ContentService::META_KEY,
					'proseTags'   => ContentStructure::PROSE_TAGS,
					'exitUrl'     => remove_query_arg( self::QUERY_VAR, $this->currentUri() ),
					'agents'      => array_values(
						array_unique(
							wp_list_pluck( \SureCart::aiConnections()->connections( get_current_user_id() ), 'name' )
						)
					),
					'settingsUrl' => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=sc-settings&tab=mcp' ) : '',
					// Notes are only useful to an assistant that can write back through the abilities.
					'aiNotes'     => (bool) get_option( 'surecart_mcp_abilities_enabled', true )
						&& (bool) get_option( 'surecart_mcp_edit_abilities_enabled', true ),
				)
			) . ';',
			'before'
		);
	}
}
