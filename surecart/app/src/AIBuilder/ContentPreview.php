<?php

namespace SureCart\AIBuilder;

use SureCart\CustomerDashboard\Router;
use SureCart\Models\BuyLink;

/**
 * Previews an unsaved document through the real page URL, so it renders with the theme's styles.
 */
class ContentPreview {
	/**
	 * Query argument carrying the preview key.
	 *
	 * @var string
	 */
	const QUERY_ARG = 'sc_ai_preview';

	/**
	 * Transient prefix.
	 *
	 * @var string
	 */
	const TRANSIENT_PREFIX = 'surecart_ai_preview_';

	/**
	 * How long a staged document stays available.
	 *
	 * @var int
	 */
	const TTL = 60;

	/**
	 * How long a staged document stays available when someone has to approve it.
	 *
	 * @var int
	 */
	const APPROVAL_TTL = 900;

	/**
	 * The compiler, for the problem report that accompanies a preview.
	 *
	 * @var ContentCompiler
	 */
	protected $compiler;

	/**
	 * Whether a stored template is being looked up on this preview's behalf.
	 *
	 * @var bool
	 */
	protected $resolving = false;

	/**
	 * Constructor.
	 *
	 * @param ContentCompiler $compiler The compiler.
	 */
	public function __construct( ContentCompiler $compiler ) {
		$this->compiler = $compiler;
	}

	/**
	 * Bootstrap.
	 *
	 * @return void
	 */
	public function bootstrap() {
		add_filter( 'show_admin_bar', array( $this, 'hideAdminBar' ) );
		add_filter( 'the_content', array( $this, 'stagedContent' ), 1 );
		add_filter( 'get_block_templates', array( $this, 'stagedTemplates' ), 20, 3 );
		add_filter( 'get_block_template', array( $this, 'stagedTemplate' ), 20, 3 );
		add_filter( 'pre_get_block_template', array( $this, 'stagedStoredTemplate' ), 20, 3 );
		add_filter( 'surecart/customer_dashboard/show_sign_in', array( $this, 'stagedSignIn' ) );
	}

	/**
	 * Swap a template that is stored in the database too. Core returns a stored row from
	 * get_block_template() without running the `get_block_template` filter, and the buy page
	 * looks its template up by id, so a customised template would otherwise never be swapped.
	 *
	 * @param \WP_Block_Template|null $template Short-circuit value; null to let core resolve it.
	 * @param string                  $id       The template id.
	 * @param string                  $type     wp_template or wp_template_part.
	 * @return \WP_Block_Template|null
	 */
	public function stagedStoredTemplate( $template, $id, $type = 'wp_template' ) {
		if ( null !== $template || $this->resolving || ! $this->stagedForThisPage() ) {
			return $template;
		}

		$this->resolving = true;

		try {
			$resolved = get_block_template( $id, $type );
		} finally {
			$this->resolving = false;
		}

		// Null lets core resolve it again, so a missing template stays missing.
		return $resolved ? $this->stagedTemplate( $resolved, $id, $type ) : null;
	}

	/**
	 * Give a page being taken over a block to preview in, since its content has none yet.
	 *
	 * @param string $content The post content.
	 * @return string
	 */
	public function stagedContent( $content ) {
		$staged = $this->entry();

		if ( ! $staged || '' !== $staged['document_id'] || (int) get_the_ID() !== $staged['post_id'] || has_block( ContentBlockService::BLOCK_NAME, $content ) ) {
			return $content;
		}

		return ContentService::BLOCK_MARKER;
	}

	/**
	 * Show a product or instant checkout template that is not written yet: the product being
	 * previewed renders the staged template wherever that page would render its template.
	 *
	 * @param \WP_Block_Template[] $templates The resolved templates.
	 * @param array                $query     The query.
	 * @param string               $type      wp_template or wp_template_part.
	 * @return \WP_Block_Template[]
	 */
	public function stagedTemplates( $templates, $query = array(), $type = 'wp_template' ) {
		return array_map( fn( $template ) => $this->stagedTemplate( $template, '', $type ), (array) $templates );
	}

	/**
	 * One template, swapped for the staged product template when it is the product's own.
	 *
	 * @param \WP_Block_Template|null $template The template.
	 * @param string                  $id       The template id.
	 * @param string                  $type     wp_template or wp_template_part.
	 * @return \WP_Block_Template|null
	 */
	public function stagedTemplate( $template, $id = '', $type = 'wp_template' ) {
		$staged = $template ? $this->stagedForThisPage() : null;

		if ( ! $staged ) {
			return $template;
		}

		$templates = ProductTemplateService::forPage( $staged['destination'] );

		if ( $templates->postType() === $type && $templates->owns( $template->slug ) ) {
			$template          = clone $template;
			$template->content = $templates->markup( $staged['document_id'] );
		}

		return $template;
	}

	/**
	 * The staged entry, when it is a product-bound template staged for the product page being viewed.
	 *
	 * @return array|null
	 */
	protected function stagedForThisPage() {
		$staged = $this->entry();

		if ( ! $staged || '' === $staged['document_id'] || ! $this->isProductBound( $staged['destination'] )
			|| ! is_singular( 'sc_product' ) || (int) get_queried_object_id() !== $staged['post_id'] ) {
			return null;
		}

		// The buy page is a singular product too, so the staged destination decides which page it is for.
		return ( 'instant-checkout' === $staged['destination'] ) === BuyLink::isBuyPageRequest() ? $staged : null;
	}

	/**
	 * Hide the admin bar inside a preview.
	 *
	 * @param bool $show Whether to show the admin bar.
	 * @return bool
	 */
	public function hideAdminBar( $show ) {
		return $this->requestKey() ? false : $show;
	}

	/**
	 * The preview key on this request, if the current user may use one.
	 *
	 * @return string
	 */
	protected function requestKey() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$key = isset( $_GET[ self::QUERY_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::QUERY_ARG ] ) ) : '';

		if ( '' === $key || ! current_user_can( 'edit_posts' ) ) {
			return '';
		}

		return $key;
	}

	/**
	 * Compile and render a document to HTML, for inspection rather than display.
	 *
	 * @param string $document    The authored document.
	 * @param int    $post_id     Optional post for loop context.
	 * @param string $destination Where the document will live: one of ContentCompiler::destinations().
	 * @param string $product     Which product to resolve data against.
	 * @return string
	 */
	public function renderHtml( $document, $post_id = 0, $destination = 'page', $product = '' ) {
		$document = (string) $document;

		if ( '' === trim( $document ) ) {
			return '';
		}

		$compiler = $this->compiler->for( $destination );
		$post_id  = (int) $post_id;

		if ( $this->isProductBound( $destination ) && 'sc_product' !== get_post_type( $post_id ) ) {
			$post_id = $this->productPostId( $product, $destination );
		}

		// Put the destination's wrapper back for this render only, so product data resolves.
		$document = $compiler->hosted( $document, $post_id );

		// The checkout form seeds itself from the buy page's product, which only a buy page request sets.
		$buy_product = 'instant-checkout' === $destination && $post_id ? sc_get_product( $post_id ) : null;
		$buy_product = ! empty( $buy_product->id ) && ! is_wp_error( $buy_product ) ? $buy_product : null;

		return $this->withPostContext(
			$post_id,
			function () use ( $document, $compiler, $buy_product, $post_id ) {
				$html = $this->asBuyPage( $buy_product, $post_id, fn() => $compiler->render( $document ) );

				if ( function_exists( 'wp_interactivity_process_directives' ) ) {
					$html = wp_interactivity_process_directives( $html );
				}

				return $html;
			}
		);
	}

	/**
	 * Run a render with the request state the buy page sets for its product, then put it back.
	 *
	 * @param object|null $product  The buy product; null runs the render untouched.
	 * @param int         $post_id  Its synced post.
	 * @param callable    $callback The render.
	 * @return string
	 */
	public function asBuyPage( $product, $post_id, $callback ) {
		if ( ! $product ) {
			return (string) $callback();
		}

		$previous = get_query_var( 'surecart_current_product' );
		// Only the buy product's own lookup, so a document cannot reach other unpublished products.
		$widen = static function ( $args ) use ( $post_id ) {
			return BuyLink::widenProductPageQuery( $args, $post_id );
		};

		set_query_var( 'surecart_current_product', $product );
		add_filter( 'surecart_product_page_query_args', $widen );

		try {
			return (string) $callback();
		} finally {
			set_query_var( 'surecart_current_product', $previous );
			remove_filter( 'surecart_product_page_query_args', $widen );
		}
	}

	/**
	 * Run a callback inside a post's loop context, then put the globals back.
	 *
	 * @param int      $post_id  The post ID.
	 * @param callable $callback The callback.
	 * @return string
	 */
	protected function withPostContext( $post_id, $callback ) {
		if ( empty( $post_id ) ) {
			return (string) $callback();
		}

		$post = get_post( $post_id );

		if ( ! $post ) {
			return (string) $callback();
		}

		global $wp_query;

		$original_post  = $GLOBALS['post'] ?? null;
		$original_query = $wp_query;

		$wp_query                    = new \WP_Query(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$wp_query->post              = $post;
		$wp_query->posts             = array( $post );
		$wp_query->queried_object    = $post;
		$wp_query->queried_object_id = $post->ID;
		$wp_query->post_count        = 1;
		$wp_query->found_posts       = 1;
		$wp_query->is_singular       = true;
		$wp_query->is_page           = 'page' === $post->post_type;
		$wp_query->is_single         = 'page' !== $post->post_type;

		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $post );

		try {
			$html = (string) $callback();
		} finally {
			wp_reset_postdata();

			$wp_query        = $original_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$GLOBALS['post'] = $original_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		return $html;
	}

	/**
	 * A product to preview a product template on.
	 *
	 * @param string $destination Where the document will live.
	 * @return int
	 */
	protected function sampleProductPostId( $destination = 'product-template' ) {
		// A buy link works on a draft product, and buy-link-only stores have nothing else.
		$statuses = 'instant-checkout' === $destination ? array( 'publish', 'draft' ) : array( 'publish' );

		foreach ( $statuses as $status ) {
			$posts = get_posts(
				array(
					'post_type'        => 'sc_product',
					'post_status'      => $status,
					'posts_per_page'   => 1,
					'fields'           => 'ids',
					'no_found_rows'    => true,
					'suppress_filters' => false,
					'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'     => 'sc_id',
							'compare' => 'EXISTS',
						),
					),
				)
			);

			if ( ! empty( $posts ) && current_user_can( 'read_post', $posts[0] ) ) {
				return (int) $posts[0];
			}
		}

		return 0;
	}

	/**
	 * The product post to preview a product template on: the named one, else any published product.
	 *
	 * @param string $product     A product slug, name, platform id or post id. May be ''.
	 * @param string $destination Where the document will live.
	 *
	 * @return int
	 */
	protected function productPostId( $product, $destination = 'product-template' ) {
		$product = trim( (string) $product );

		if ( '' !== $product ) {
			$resolved = ( new ProductTemplateService() )->resolve( $product );

			if ( ! is_wp_error( $resolved ) && ! empty( $resolved['post_id'] ) && current_user_can( 'read_post', $resolved['post_id'] ) ) {
				return (int) $resolved['post_id'];
			}
		}

		return $this->sampleProductPostId( $destination );
	}

	/**
	 * Stage a document and return the URL that renders it.
	 *
	 * @param string $document    The authored document.
	 * @param int    $post_id     The post whose page should render it.
	 * @param string $destination Where the document will live: one of ContentCompiler::destinations().
	 * @param int    $ttl         How long the staged document stays available, in seconds.
	 * @param string $product     Which product to preview a product template on.
	 * @param string $document_id The stored document this stands in for; empty for a page's own.
	 * @param string $template    The site editor template or part being edited, when there is no post.
	 *
	 * @return array|\WP_Error
	 */
	public function stage( $document, $post_id, $destination = 'page', $ttl = self::TTL, $product = '', $document_id = '', $template = '' ) {
		$document = (string) $document;
		$post_id  = (int) $post_id;

		if ( '' === trim( $document ) ) {
			return new \WP_Error( 'missing_document', __( 'There is nothing to preview yet.', 'surecart' ), array( 'status' => 400 ) );
		}

		// The site editor's post is the template itself, which has no permalink; stage on a product.
		if ( $this->isProductBound( $destination ) && 'sc_product' !== get_post_type( $post_id ) ) {
			$post_id = $this->productPostId( $product, $destination );

			if ( empty( $post_id ) ) {
				return new \WP_Error( 'no_products', __( 'A preview needs at least one product to render on.', 'surecart' ), array( 'status' => 409 ) );
			}
		}

		// The page a template renders on knows where it is viewed and whether it can be previewed.
		$url = $this->isProductBound( $destination ) ? ProductTemplateService::forPage( $destination )->previewUrl( $post_id ) : '';

		if ( is_wp_error( $url ) ) {
			return $url;
		}

		// A dashboard part has no page of its own: it renders on the dashboard page, at its screen.
		$screen = '';

		if ( 'customer-dashboard' === $destination && empty( $post_id ) ) {
			$target = $this->dashboardTarget( $template );

			if ( is_wp_error( $target ) ) {
				return $target;
			}

			list( $post_id, $url, $screen ) = $target;
		}

		if ( empty( $post_id ) || ! get_post( $post_id ) ) {
			return new \WP_Error( 'missing_post', __( 'A preview needs the page it belongs to. Save the page once first.', 'surecart' ), array( 'status' => 400 ) );
		}

		// The staged render bypasses the meta sanitize_callback, and any editor holding the key can open it.
		$staged = current_user_can( 'unfiltered_html' ) ? $document : $this->compiler->sanitize( $document );

		$key = wp_generate_password( 24, false, false );
		$ttl = max( 1, (int) $ttl );

		set_transient(
			self::TRANSIENT_PREFIX . $key,
			array(
				'post_id'     => $post_id,
				'document'    => $staged,
				'document_id' => sanitize_key( $document_id ),
				'destination' => (string) $destination,
				'screen'      => $screen,
			),
			$ttl
		);

		return array(
			'url'      => add_query_arg( self::QUERY_ARG, $key, $url ? $url : get_permalink( $post_id ) ),
			'expires'  => $ttl,
			'problems' => $this->compiler->for( $destination )->validate( $document ),
		);
	}

	/**
	 * The staged document for one builder block on this request, if it stands in for that block.
	 *
	 * Matching the document id keeps a preview to the block it is for: the header and footer, or
	 * another referenced document on the same page, still render their own.
	 *
	 * @param int    $post_id     The post being rendered.
	 * @param string $document_id The document the block references; empty for the page's own.
	 *
	 * @return string|null
	 */
	public function staged( $post_id, $document_id = '' ) {
		$staged = $this->entry();

		if ( ! $staged || (int) $post_id !== $staged['post_id'] || sanitize_key( $document_id ) !== $staged['document_id'] ) {
			return null;
		}

		return $staged['document'];
	}

	/**
	 * This request's staged preview, if the user may see one.
	 *
	 * @return array|null { post_id, document, document_id, destination, screen }
	 */
	protected function entry() {
		$key    = $this->requestKey();
		$staged = '' === $key ? null : get_transient( self::TRANSIENT_PREFIX . $key );

		if ( empty( $staged['document'] ) ) {
			return null;
		}

		return array(
			'post_id'     => (int) ( $staged['post_id'] ?? 0 ),
			'document'    => (string) $staged['document'],
			'document_id' => (string) ( $staged['document_id'] ?? '' ),
			'destination' => (string) ( $staged['destination'] ?? 'page' ),
			'screen'      => (string) ( $staged['screen'] ?? '' ),
		);
	}

	/**
	 * Show the sign-in screen while previewing it, though the admin previewing is signed in.
	 *
	 * @param bool $show Whether the dashboard shows its sign-in screen.
	 * @return bool
	 */
	public function stagedSignIn( $show ) {
		return $show || $this->previewsSignIn();
	}

	/**
	 * Whether this request is a staged preview of the dashboard's sign-in screen, on the dashboard page.
	 *
	 * @return bool
	 */
	protected function previewsSignIn() {
		$staged = $this->entry();

		return $staged && 'login' === $staged['screen'] && (int) get_queried_object_id() === $staged['post_id'];
	}

	/**
	 * Whether a destination's template supplies the product, so it previews on a product post.
	 *
	 * @param string $destination The destination.
	 * @return bool
	 */
	protected function isProductBound( $destination ) {
		return in_array( $destination, ContentCompiler::PRODUCT_BOUND, true );
	}

	/**
	 * The dashboard page and screen URL a dashboard template part previews on.
	 *
	 * @param string $template The part's site editor id, e.g. `surecart/surecart//customer-dashboard-orders`.
	 * @return array|\WP_Error [ page id, url, screen ].
	 */
	protected function dashboardTarget( $template ) {
		$dashboard = \SureCart::customerDashboard();
		$page_id   = (int) \SureCart::pages()->getId( 'dashboard' );

		// Its template parts only render while the block dashboard is on, or this admin previews it.
		if ( ! $page_id || ! $dashboard->usesBlocks() ) {
			return new \WP_Error( 'dashboard_unavailable', __( 'A dashboard preview needs the customizable customer dashboard. Turn it on, or preview it from the dashboard page, then try again.', 'surecart' ), array( 'status' => 409 ) );
		}

		$parts  = explode( '//', (string) $template );
		$slug   = (string) end( $parts );
		$prefix = Router::slug() . '-';
		// The layout, or an unknown part, previews on the overview.
		$screen = 0 === strpos( $slug, $prefix ) ? substr( $slug, strlen( $prefix ) ) : '';
		$screen = in_array( $screen, Router::screens(), true ) ? $screen : '';

		return array( $page_id, $dashboard->url( Router::args( $screen ) ), $screen );
	}
}
