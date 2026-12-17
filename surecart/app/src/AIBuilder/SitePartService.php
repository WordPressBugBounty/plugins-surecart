<?php

namespace SureCart\AIBuilder;

use SureCart\AIBuilder\SiteParts\CustomerDashboard;

/**
 * Put an AI Content Builder document in a part of the site no single page owns: the theme's
 * header or footer, the page every product collection renders with, the cart drawer, or the
 * customer dashboard's layout and screens.
 *
 * Headers and footers need a block theme, whose template parts a plugin can write; a classic
 * theme draws its own. The collection page, the cart drawer and the dashboard are SureCart's own
 * templates, so they work on both.
 */
class SitePartService {
	/**
	 * The parts a document may fill.
	 *
	 * @var array
	 */
	const PARTS = array( 'header', 'footer', 'collection', 'cart', 'dashboard' );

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
	 * Point a part of the site at a document.
	 *
	 * @param string $document_id The document to render.
	 * @param string $part        `header`, `footer`, `collection` or `cart`.
	 * @param bool   $confirm     False reports what would be replaced and writes nothing.
	 *
	 * @return array|\WP_Error
	 */
	public function apply( $document_id, $part, $confirm = false, $screen = '' ) {
		$document_id = sanitize_key( $document_id );
		$screen      = sanitize_key( $screen );

		if ( ! in_array( $part, self::PARTS, true ) ) {
			return new \WP_Error( 'unknown_part', __( 'part must be "header", "footer", "collection", "cart" or "dashboard".', 'surecart' ), array( 'status' => 400 ) );
		}

		if ( 'dashboard' === $part ) {
			$refused = $this->dashboard()->refuse( $screen );
			if ( $refused ) {
				return $refused;
			}
		}

		if ( in_array( $part, array( 'header', 'footer' ), true ) && ! wp_is_block_theme() ) {
			return new \WP_Error(
				'classic_theme',
				__( 'This theme draws its own header and footer, so a document cannot replace them. Change them in the theme\'s Customizer, or switch to a block theme to design them here.', 'surecart' ),
				array( 'status' => 409 )
			);
		}

		$carrier = $this->content->findPage( $document_id );

		if ( empty( $carrier ) ) {
			return new \WP_Error( 'unknown_document', __( 'No document has that id. Call apply-content first to store the document, then apply it here.', 'surecart' ), array( 'status' => 404 ) );
		}

		// Every add to cart opens this drawer; without it the shopper's click does nothing.
		if ( 'cart' === $part && empty( wp_get_first_block( $this->content->compiledBlocks( $carrier ), 'surecart/slide-out-cart' ) ) ) {
			return new \WP_Error( 'cart_needs_drawer', __( 'A cart document must be built inside <sc-slide-out-cart>, which is the drawer the add-to-cart buttons open. Wrap the design in it, with sc-slide-out-cart-line-items and sc-slide-out-cart-items-submit inside, and apply-content again.', 'surecart' ), array( 'status' => 400 ) );
		}

		if ( 'dashboard' === $part ) {
			$refused = $this->dashboard()->refuseDocument( $this->content->destination( $carrier ), $this->content->compiledBlocks( $carrier ), $screen );
			if ( $refused ) {
				return $refused;
			}
		}

		$target   = $this->target( $part, $screen );
		$existing = $this->find( $target );

		// Every page showing this part changes at once, and what is there now is about to go.
		if ( ! $confirm ) {
			return array_merge(
				array(
					'applied'  => false,
					'part'     => $part,
					'theme'    => $target['theme'],
					'replaces' => $existing
						? __( 'A version customised in the Site Editor. It is kept as a revision.', 'surecart' )
						: __( 'The default design, which "Reset" in the Site Editor brings back.', 'surecart' ),
				),
				'dashboard' === $part ? $this->dashboard()->facts( $screen ) : array()
			);
		}

		$postarr = array(
			'post_name'    => $target['slug'],
			'post_title'   => $target['title'],
			'post_type'    => $target['type'],
			'post_status'  => 'publish',
			'post_content' => $this->markup( $document_id, 'collection' === $part && wp_is_block_theme(), $this->content->destination( $carrier ) ),
			'tax_input'    => array_filter(
				array(
					'wp_theme'              => $target['theme'],
					'wp_template_part_area' => $target['area'],
				)
			),
		);

		if ( $existing ) {
			$postarr['ID'] = $existing;
		}

		// wp_slash because wp_insert_post unslashes, and the block attributes carry quotes.
		$result = $existing ? wp_update_post( wp_slash( $postarr ), true ) : wp_insert_post( wp_slash( $postarr ), true );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$this->content->markSiteWide( $carrier );

		return array_merge(
			array(
				'applied'     => true,
				'document_id' => $document_id,
				'part'        => $part,
				'theme'       => $target['theme'],
				'revert'      => __( 'In the Site Editor, find this template or template part and use "Reset" (or "Clear customizations") to bring back the default.', 'surecart' ),
			),
			'dashboard' === $part ? $this->dashboard()->facts( $screen ) : array()
		);
	}

	/**
	 * The dashboard's part of applying site parts.
	 *
	 * @return CustomerDashboard
	 */
	protected function dashboard() {
		return new CustomerDashboard();
	}

	/**
	 * Where a part lives: a theme template part, or SureCart's own collection template, which a row
	 * under SureCart's theme term overrides.
	 *
	 * @param string $part   The part.
	 * @param string $screen The dashboard screen, or '' for its layout.
	 * @return array { type, slug, title, theme, area }
	 */
	protected function target( $part, $screen = '' ) {
		if ( 'cart' === $part || 'dashboard' === $part ) {
			$named = 'cart' === $part
				? array(
					'slug'  => 'cart',
					'title' => __( 'Cart', 'surecart' ),
				)
				: $this->dashboard()->part( $screen );

			return array(
				'type'  => 'wp_template_part',
				'slug'  => $named['slug'],
				'title' => $named['title'],
				'theme' => ProductTemplateService::THEME,
				'area'  => defined( 'WP_TEMPLATE_PART_AREA_UNCATEGORIZED' ) ? WP_TEMPLATE_PART_AREA_UNCATEGORIZED : 'uncategorized',
			);
		}

		if ( 'collection' === $part ) {
			$block = wp_is_block_theme();

			return array(
				'type'  => $block ? 'wp_template' : 'wp_template_part',
				'slug'  => $block ? 'taxonomy-sc_collection' : 'product-collection-part',
				'title' => __( 'Product Collections', 'surecart' ),
				'theme' => ProductTemplateService::THEME,
				'area'  => $block ? '' : ( defined( 'WP_TEMPLATE_PART_AREA_UNCATEGORIZED' ) ? WP_TEMPLATE_PART_AREA_UNCATEGORIZED : 'uncategorized' ),
			);
		}

		return array(
			'type'  => 'wp_template_part',
			'slug'  => $part,
			'title' => 'header' === $part ? __( 'Header', 'surecart' ) : __( 'Footer', 'surecart' ),
			'theme' => get_stylesheet(),
			'area'  => $part,
		);
	}

	/**
	 * The block markup naming the document. A whole-page template keeps the theme's header and footer.
	 *
	 * @param string $document_id The document.
	 * @param bool   $whole_page  Whether the markup is an entire page template.
	 * @param string $destination The document's stored destination, which the block renders it under.
	 * @return string
	 */
	protected function markup( $document_id, $whole_page, $destination = 'page' ) {
		$attributes = array_filter(
			array(
				'document'    => $document_id,
				'destination' => 'page' === $destination ? '' : $destination,
			)
		);
		$block      = '<!-- wp:' . ContentBlockService::BLOCK_NAME . ' ' . serialize_block_attributes( $attributes ) . ' /-->';

		return $whole_page ? $this->content->inThemeChrome( $block ) : $block;
	}

	/**
	 * The customised copy of a part, if there is one.
	 *
	 * @param array $target The part's location, from target().
	 * @return int
	 */
	protected function find( $target ) {
		// The copy WordPress renders, so a stray duplicate (`cart-2`) is never the one written.
		$template = get_block_template( $target['theme'] . '//' . $target['slug'], $target['type'] );

		if ( $template && ! empty( $template->wp_id ) ) {
			return (int) $template->wp_id;
		}

		$posts = get_posts(
			array(
				'post_type'        => $target['type'],
				'post_status'      => array( 'publish', 'draft', 'auto-draft' ),
				'name'             => $target['slug'],
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'tax_query'        => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => 'wp_theme',
						'field'    => 'name',
						'terms'    => $target['theme'],
					),
				),
			)
		);

		return $posts ? (int) $posts[0] : 0;
	}
}
