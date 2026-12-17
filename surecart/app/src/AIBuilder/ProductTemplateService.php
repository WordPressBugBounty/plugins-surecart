<?php

namespace SureCart\AIBuilder;

use SureCart\Integrations\Elementor\ElementorTemplatesService;
use SureCart\Models\Product;

/**
 * Put an AI Content Builder document behind a product page.
 */
class ProductTemplateService {
	/**
	 * The theme term that makes a database row override SureCart's own file-based template.
	 *
	 * @var string
	 */
	const THEME = 'surecart/surecart';

	/**
	 * Slug of the global template a block theme renders for a single product.
	 *
	 * @var string
	 */
	const GLOBAL_TEMPLATE = 'single-sc_product';

	/**
	 * Slug of the global template part a classic theme renders for a single product.
	 *
	 * @var string
	 */
	const GLOBAL_PART = 'product-info';

	/**
	 * Document storage.
	 *
	 * @var ContentService
	 */
	protected $content;

	/**
	 * Constructor.
	 *
	 * @param ContentService|null $content Document storage.
	 */
	public function __construct( $content = null ) {
		$this->content = $content ? $content : new ContentService();
	}

	/**
	 * The service for a storefront page: `instant-checkout`, or the product page for anything else.
	 *
	 * The instant checkout's page name and destination are the same string, so either selects it.
	 *
	 * @param string $page `product` or `instant-checkout`.
	 * @return ProductTemplateService
	 */
	public static function forPage( $page ) {
		return 'instant-checkout' === $page ? new InstantCheckoutTemplateService() : new self();
	}

	/**
	 * Whether the active theme resolves block templates.
	 *
	 * @return bool
	 */
	public function isBlockTheme() {
		return function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();
	}

	/**
	 * The post type this site's product page is built from.
	 *
	 * @return string
	 */
	public function postType() {
		return $this->isBlockTheme() ? 'wp_template' : 'wp_template_part';
	}

	/**
	 * What is currently behind the product page, and behind one product if asked.
	 *
	 * @param string $product Optional product name, platform id or post id.
	 *
	 * @return array|\WP_Error
	 */
	public function describe( $product = '' ) {
		$post_type = $this->postType();
		$global    = $this->globalSlug();
		$row       = $this->find( $global );

		$described = array(
			'page'            => $this->page(),
			'theme'           => $this->isBlockTheme() ? 'block' : 'classic',
			'edits'           => $post_type,
			'global_slug'     => $global,
			'global_source'   => $row ? 'database' : 'plugin-file',
			'global_document' => $this->documentOf( $row ),
			'drawn_by'        => $this->drawnBy(),
		);

		if ( '' === $product ) {
			return $described;
		}

		$resolved = $this->resolve( $product );

		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		$override = $this->overrideOf( $resolved['product'] );
		$post     = $override ? $this->find( $override ) : null;

		$described['product'] = array_merge(
			array(
				'name'          => $resolved['product']->name,
				'id'            => $resolved['product']->id,
				'post_id'       => $resolved['post_id'],
				'url'           => $this->urlFor( $resolved['product'], $resolved['post_id'] ),
				'override_slug' => $override ? $override : null,
				'document'      => $this->documentOf( $post ),
			),
			$this->productFacts( $resolved['product'] )
		);

		return $described;
	}

	/**
	 * Point the product page at a document.
	 *
	 * @param string $document_id The document to render.
	 * @param string $scope       `global` for every product, `product` for one.
	 * @param string $product     Product name, platform id or post id. Required for `product`.
	 *
	 * @return array|\WP_Error
	 */
	public function apply( $document_id, $scope, $product = '' ) {
		$document_id = sanitize_key( $document_id );

		$page = $this->content->findPage( $document_id );

		if ( empty( $page ) ) {
			return new \WP_Error(
				'unknown_document',
				__( 'No document has that id. Call apply-content first to store the document, then point this page at it.', 'surecart' ),
				array( 'status' => 404 )
			);
		}

		$mismatch = $this->wrongDestination( $page );

		if ( $mismatch ) {
			return $mismatch;
		}

		if ( 'global' === $scope ) {
			$slug = $this->globalSlug();
			$post = $this->write( $slug, $document_id, $this->globalTitle() );

			if ( is_wp_error( $post ) ) {
				return $post;
			}

			$this->content->markSiteWide( $page );

			return array(
				'scope'       => 'global',
				'document_id' => $document_id,
				'edits'       => $this->postType(),
				'slug'        => $slug,
				'applies_to'  => __( 'Every product without its own template.', 'surecart' ),
				'replaced'    => $this->globalReplaces(),
				'revert'      => $this->revertHint( $slug ),
			);
		}

		$resolved = $this->resolve( $product );

		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		$model = $resolved['product'];
		$slug  = $this->slugFor( $model );
		$post  = $this->write( $slug, $document_id, $model->name );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$this->content->markSiteWide( $page );

		$assigned = $this->assign( $model, $slug );

		if ( is_wp_error( $assigned ) ) {
			return $assigned;
		}

		return array(
			'scope'       => 'product',
			'document_id' => $document_id,
			'edits'       => $this->postType(),
			'slug'        => $slug,
			'product'     => $model->name,
			'product_id'  => $model->id,
			'url'         => $this->urlFor( $model, $resolved['post_id'] ),
			'applies_to'  => $model->name,
		);
	}

	/**
	 * Why a stored document cannot back this template, if it cannot. A document is validated against
	 * the wrapper its template supplies, so it only fits that template.
	 *
	 * @param int $page The document's carrier.
	 * @return \WP_Error|null
	 */
	public function wrongDestination( $page ) {
		$stored = $this->content->destination( $page );

		if ( $this->destination() === $stored ) {
			return null;
		}

		return new \WP_Error(
			'wrong_destination',
			sprintf(
				/* translators: 1: the destination the document was stored for, 2: the destination this page needs. */
				__( 'That document was stored for destination "%1$s". Apply it again with destination "%2$s", then point this page at it.', 'surecart' ),
				$stored,
				$this->destination()
			),
			array( 'status' => 400 )
		);
	}

	/**
	 * What renders product pages instead of the theme, if anything: a page builder's own product
	 * template wins over every theme template, so a document applied here would never show.
	 *
	 * @return string `elementor`, or empty when the theme's template is used.
	 */
	public function drawnBy() {
		return defined( 'ELEMENTOR_PRO_VERSION' ) && ( new ElementorTemplatesService() )->hasActiveSureCartElementorTemplate() ? 'elementor' : '';
	}

	/**
	 * How to put the shipped template back.
	 *
	 * @param string $slug The template slug that was written.
	 * @return string
	 */
	protected function revertHint( $slug ) {
		return sprintf(
			/* translators: 1: post type, 2: template slug. */
			__( 'Delete the %1$s named "%2$s" to restore SureCart\'s own layout — its version is a file, so removing the database row brings it back. In the Site Editor that is the template\'s "Clear customizations" action.', 'surecart' ),
			'wp_template' === $this->postType() ? __( 'template', 'surecart' ) : __( 'template part', 'surecart' ),
			$slug
		);
	}

	/**
	 * Which storefront page this service writes the template for.
	 *
	 * @return string
	 */
	public function page() {
		return 'product';
	}

	/**
	 * The document destination this template renders, which decides the wrapper it supplies.
	 *
	 * @return string
	 */
	public function destination() {
		return 'product-template';
	}

	/**
	 * Slug of the template every product renders without its own.
	 *
	 * @return string
	 */
	public function globalSlug() {
		return $this->isBlockTheme() ? self::GLOBAL_TEMPLATE : self::GLOBAL_PART;
	}

	/**
	 * Slug prefix of a per-product template, following the convention the product admin writes.
	 *
	 * @return string
	 */
	protected function slugPrefix() {
		return $this->isBlockTheme() ? 'sc-products-' : 'sc-part-products-info-';
	}

	/**
	 * Product metadata key naming a per-product template.
	 *
	 * @return string
	 */
	protected function metaKey() {
		return $this->isBlockTheme() ? 'wp_template_id' : 'wp_template_part_id';
	}

	/**
	 * Human name for the global template.
	 *
	 * @return string
	 */
	protected function globalTitle() {
		return __( 'Product', 'surecart' );
	}

	/**
	 * What a global template takes away, for the merchant to hear before confirming.
	 *
	 * @return string
	 */
	public function globalReplaces() {
		return __( 'SureCart\'s own product layout, including the slot that renders each product\'s own page content. A document has no equivalent of that slot, so any per-product body content stops appearing until this is reverted.', 'surecart' );
	}

	/**
	 * Where a product's page is viewed.
	 *
	 * @param object $model   The product.
	 * @param int    $post_id Its synced post.
	 * @return string
	 */
	public function urlFor( $model, $post_id ) {
		return (string) get_permalink( $post_id );
	}

	/**
	 * Where a staged preview of this template opens for a product post, or why it cannot.
	 *
	 * @param int $post_id The product post.
	 * @return string|\WP_Error
	 */
	public function previewUrl( $post_id ) {
		return (string) get_permalink( $post_id );
	}

	/**
	 * Anything else about one product that decides whether its page shows the template.
	 *
	 * @param object $model The product.
	 * @return array
	 */
	protected function productFacts( $model ) {
		return array();
	}

	/**
	 * Whether a template slug is one this page renders through: the global one or a per-product one.
	 *
	 * @param string $slug Template slug.
	 * @return bool
	 */
	public function owns( $slug ) {
		return $this->globalSlug() === $slug || 0 === strpos( (string) $slug, $this->slugPrefix() );
	}

	/**
	 * The template a product renders this page through.
	 *
	 * @param object $model The product.
	 * @return \WP_Block_Template|null
	 */
	public function templateFor( $model ) {
		$id = $this->isBlockTheme() ? ( $model->template_id ?? '' ) : ( $model->template_part_id ?? '' );

		return get_block_template( $id ? $id : self::THEME . '//' . $this->globalSlug(), $this->postType() );
	}

	/**
	 * Resolve a name, platform id or post id to one product.
	 *
	 * @param string $product The identifier.
	 *
	 * @return array|\WP_Error
	 */
	public function resolve( $product ) {
		$product = trim( (string) $product );

		if ( '' === $product ) {
			return new \WP_Error( 'missing_product', __( 'A product name, id or post id is required.', 'surecart' ), array( 'status' => 400 ) );
		}

		// A numeric value is a WordPress post id; a platform id is a uuid-shaped string.
		$post_id = ctype_digit( $product ) ? (int) $product : $this->postIdFor( $product );

		if ( empty( $post_id ) ) {
			return new \WP_Error(
				'unknown_product',
				sprintf(
					/* translators: %s: the identifier given. */
					__( 'No product matches "%s". Pass its exact name, its SureCart id, or its WordPress post id — list-products has all three.', 'surecart' ),
					$product
				),
				array( 'status' => 404 )
			);
		}

		$model = sc_get_product( $post_id );

		if ( empty( $model->id ) ) {
			return new \WP_Error(
				'unsynced_product',
				__( 'That post has no SureCart product attached to it yet. Products sync from the platform, so try again once the sync has run.', 'surecart' ),
				array( 'status' => 404 )
			);
		}

		return array(
			'post_id' => $post_id,
			'product' => $model,
		);
	}

	/**
	 * The post id for a platform id or a product name.
	 *
	 * @param string $product Platform id or name.
	 *
	 * @return int
	 */
	protected function postIdFor( $product ) {
		// Platform ids are indexed as post meta, so try that before touching post titles.
		$found = \SureCart::sync()->product()->post()->findByModelId( $product );

		if ( ! empty( $found ) ) {
			return (int) ( is_object( $found ) ? $found->ID : $found );
		}

		// Title, then slug.
		foreach ( array( 'title', 'name' ) as $field ) {
			$posts = get_posts(
				array(
					'post_type'        => 'sc_product',
					'post_status'      => array( 'publish', 'draft', 'private' ),
					'posts_per_page'   => 1,
					'fields'           => 'ids',
					'no_found_rows'    => true,
					'suppress_filters' => false,
					$field             => $product,
				)
			);

			if ( ! empty( $posts ) ) {
				return (int) $posts[0];
			}
		}

		return 0;
	}

	/**
	 * The per-product slug, following the convention the product admin already writes.
	 *
	 * @param object $model The product.
	 * @return string
	 */
	protected function slugFor( $model ) {
		return $this->slugPrefix() . sanitize_title( $model->slug ? $model->slug : $model->name );
	}

	/**
	 * Create or replace the template holding the marker block.
	 *
	 * @param string $slug        Template slug.
	 * @param string $document_id The document to name.
	 * @param string $label       Human name for the template.
	 *
	 * @return int|\WP_Error
	 */
	protected function write( $slug, $document_id, $label ) {
		$existing = $this->find( $slug );

		$postarr = array(
			'post_name'    => $slug,
			'post_title'   => $label,
			'post_type'    => $this->postType(),
			'post_status'  => 'publish',
			'post_content' => $this->markup( $document_id ),
		);

		if ( $existing ) {
			$postarr['ID'] = $existing->ID;

			return wp_update_post( wp_slash( $postarr ), true );
		}

		$postarr['tax_input']  = $this->terms();
		$postarr['meta_input'] = array( 'origin' => 'plugin' );

		// wp_slash because wp_insert_post unslashes, and the document markup carries quotes.
		return wp_insert_post( wp_slash( $postarr ), true );
	}

	/**
	 * Taxonomy terms a template row needs to be resolvable.
	 *
	 * @return array
	 */
	protected function terms() {
		$terms = array( 'wp_theme' => self::THEME );

		if ( 'wp_template_part' === $this->postType() ) {
			$terms['wp_template_part_area'] = defined( 'WP_TEMPLATE_PART_AREA_UNCATEGORIZED' )
				? WP_TEMPLATE_PART_AREA_UNCATEGORIZED
				: 'uncategorized';
		}

		return $terms;
	}

	/**
	 * The template's block markup. A block theme's template is the whole page, so it keeps the
	 * theme's header and footer around the document; a classic theme's part is only the product.
	 *
	 * @param string $document_id The document to name.
	 * @return string
	 */
	public function markup( $document_id ) {
		$marker = serialize_block_attributes(
			array(
				'document'    => $document_id,
				'destination' => $this->destination(),
			)
		);

		return $this->wrap( '<!-- wp:' . ContentBlockService::BLOCK_NAME . ' ' . $marker . ' /-->' );
	}

	/**
	 * Put the template's own blocks around the document marker.
	 *
	 * @param string $marker The builder block naming the document.
	 * @return string
	 */
	protected function wrap( $marker ) {
		$product = '<!-- wp:surecart/product-page {"align":"wide"} -->' . $marker . '<!-- /wp:surecart/product-page -->';

		return $this->isBlockTheme() ? $this->content->inThemeChrome( $product ) : $product;
	}

	/**
	 * Find a template row by slug.
	 *
	 * @param string $slug Template slug.
	 *
	 * @return \WP_Post|null
	 */
	protected function find( $slug ) {
		$posts = get_posts(
			array(
				'post_type'        => $this->postType(),
				'post_status'      => array( 'publish', 'auto-draft', 'draft' ),
				'posts_per_page'   => 1,
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'name'             => $slug,
				'tax_query'        => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => 'wp_theme',
						'field'    => 'name',
						'terms'    => self::THEME,
					),
				),
			)
		);

		return empty( $posts ) ? null : $posts[0];
	}

	/**
	 * The document a template names, if any.
	 *
	 * @param \WP_Post|null $post The template.
	 * @return string
	 */
	protected function documentOf( $post ) {
		if ( empty( $post->post_content ) ) {
			return '';
		}

		$found = ContentBlockService::documentsIn( parse_blocks( $post->post_content ) );

		return $found ? $found[0] : '';
	}

	/**
	 * The template slug a product overrides with, if any.
	 *
	 * @param object $model The product.
	 *
	 * @return string
	 */
	protected function overrideOf( $model ) {
		// Raw metadata, because the `template_part_id` accessor falls back to the global part.
		$metadata = (array) ( $model->metadata ?? array() );
		$id       = $metadata[ $this->metaKey() ] ?? '';

		// Stored inconsistently upstream — sometimes `theme//slug`, sometimes a bare slug.
		return $id ? substr( strrchr( '//' . $id, '/' ), 1 ) : '';
	}

	/**
	 * Assign a template to one product.
	 *
	 * @param object $model The product.
	 * @param string $slug  Template slug.
	 * @return object|\WP_Error
	 */
	protected function assign( $model, $slug ) {
		$key = $this->metaKey();

		return Product::update(
			array(
				'id'       => $model->id,
				// Merged: metadata is one flat bag shared with other features.
				'metadata' => array_merge(
					(array) ( $model->metadata ?? array() ),
					array( $key => self::THEME . '//' . $slug )
				),
			)
		);
	}
}
