<?php

namespace SureCart\Abilities\Abilities;

use SureCart\Models\Product;

/**
 * List products with filters.
 */
class ListProducts extends AbstractAbility {

	/**
	 * What a product looks like in a list.
	 *
	 * @var array
	 */
	const COMPACT_FIELDS = array(
		'wp_post_id' => 'post.ID',
		'id',
		'name',
		'slug',
		'status',
		'archived',
		'featured',
		'bundle',
		'recurring',
		'display_amount',
		'range_display_amount',
		'is_on_sale',
		'scratch_display_amount',
		'metrics',
		'has_variants',
		'has_multiple_prices',
		'stock_enabled',
		'in_stock',
		'available_stock',
		'permalink',
		'image'      => 'featured_image.url',
		'created_at',
		'updated_at',
	);

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/list-products';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'List Products', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Retrieve a paginated list of SureCart products. Supports filtering by search query and archived status. Returns product names, IDs, display prices, and metadata; use list-prices for the price records. By default returns only active (non-archived) products, 10 per page.', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_annotations(): array {
		return array(
			'readonly'    => true,
			'destructive' => false,
			'idempotent'  => true,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_instructions(): string {
		return 'Use this to browse or search the product catalog. Pass view="compact" — it returns everything needed to identify, price and link a product at a fraction of the size, and a page of full products is 10-15 KB each. To search by name, use the "query" parameter (not "search" or "name") — e.g. query="T-Shirt". archived=true returns only archived products instead of active ones. Maximum 100 results per page. For full details on a single product, use get-product instead. Only known parameters are accepted: query, archived, page, per_page, view.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function check_permission(): bool {
		return current_user_can( 'read_sc_products' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_input_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'query'    => array(
					'type'        => 'string',
					'description' => __( 'Search products by name. This is the search parameter — there is no "search" or "name" parameter.', 'surecart' ),
				),
				'view'     => $this->view_parameter(),
				'archived' => array(
					'type'        => 'boolean',
					'description' => __( 'true returns only archived products instead of active ones.', 'surecart' ),
					'default'     => false,
				),
				'page'     => array(
					'type'        => 'integer',
					'description' => __( 'Page number for pagination.', 'surecart' ),
					'default'     => 1,
				),
				'per_page' => array(
					'type'        => 'integer',
					'description' => __( 'Number of products per page (max 100).', 'surecart' ),
					'default'     => 10,
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_output_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'success'  => array( 'type' => 'boolean' ),
				'products' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'object' ),
				),
				'pagination' => array(
					'type'       => 'object',
					'properties' => array(
						'count' => array( 'type' => 'integer' ),
						'page'  => array( 'type' => 'integer' ),
						'limit' => array( 'type' => 'integer' ),
					),
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The input data.
	 */
	public function execute( array $input ) {
		$page     = max( 1, absint( $input['page'] ?? 1 ) );
		$per_page = max( 1, min( absint( $input['per_page'] ?? 10 ), 100 ) );
		$view     = 'compact' === ( $input['view'] ?? 'full' ) ? 'compact' : 'full';

		$args = array(
			'archived' => ! empty( $input['archived'] ),
		);

		if ( ! empty( $input['query'] ) ) {
			$args['query'] = sanitize_text_field( $input['query'] );
		}

		// The compact fields derive from prices and variants (display_amount, is_on_sale, has_variants), which read
		// empty unexpanded. The full view is already 10-15 KB a product and does not need them added.
		$query = Product::where( $args );
		if ( 'compact' === $view ) {
			$query->with( array( 'prices', 'variants' ) );
		}

		$products = $query->paginate(
			array(
				'page'     => $page,
				'per_page' => $per_page,
			)
		);
		if ( is_wp_error( $products ) ) {
			return $products;
		}

		return $this->success(
			array(
				'products'   => $this->project_all( $products->data ?? array(), self::COMPACT_FIELDS, $view ),
				'pagination' => array(
					'count' => $products->pagination->count ?? 0,
					'page'  => $page,
					'limit' => $per_page,
				),
			)
		);
	}
}
