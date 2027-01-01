<?php

namespace SureCart\Rest;

use SureCart\Rest\RestServiceInterface;
use SureCart\Controllers\Rest\BatchesController;

/**
 * Batches REST service provider.
 */
class BatchesRestServiceProvider extends RestServiceProvider implements RestServiceInterface {
	/**
	 * Endpoint.
	 *
	 * @var string
	 */
	protected $endpoint = 'batches';

	/**
	 * Rest Controller.
	 *
	 * @var string
	 */
	protected $controller = BatchesController::class;

	/**
	 * Batches are append-only — submit, then poll for status.
	 *
	 * @var array
	 */
	protected $methods = [ 'index', 'create', 'find' ];

	/**
	 * Schema callback.
	 *
	 * @return array
	 */
	public function get_item_schema() {
		if ( $this->schema ) {
			return $this->schema;
		}

		$this->schema = [
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => $this->endpoint,
			'type'       => 'object',
			'properties' => [
				'id'                              => [
					'description' => __( 'UUID of the batch.', 'surecart' ),
					'type'        => 'string',
					'context'     => [ 'view', 'edit', 'embed' ],
					'readonly'    => true,
				],
				'status'                          => [
					'description' => __( 'pending | in_progress | completed', 'surecart' ),
					'type'        => 'string',
					'readonly'    => true,
				],
				'batch_operations_count'          => [
					'description' => __( 'Total operations in this batch.', 'surecart' ),
					'type'        => 'integer',
					'readonly'    => true,
				],
				'finished_batch_operations_count' => [
					'description' => __( 'Operations that have finished (completed, failed, or timed out).', 'surecart' ),
					'type'        => 'integer',
					'readonly'    => true,
				],
				'batch_operations'                => [
					'description' => __( 'Operations to execute as part of this batch.', 'surecart' ),
					'type'        => 'array',
					'items'       => [
						'type'       => 'object',
						'properties' => [
							'http_method'  => [ 'type' => 'string' ],
							'path'         => [ 'type' => 'string' ],
							'body'         => [ 'type' => 'object' ],
							'query_params' => [ 'type' => 'object' ],
						],
					],
				],
			],
		];

		return $this->schema;
	}

	/**
	 * Collection params.
	 *
	 * @return array
	 */
	public function get_collection_params() {
		return [
			'page'     => [
				'description' => __( 'Page of items returned.', 'surecart' ),
				'type'        => 'integer',
			],
			'per_page' => [
				'description' => __( 'Items per page (1-100).', 'surecart' ),
				'type'        => 'integer',
				// Matches the page size every shipped caller sends (see
				// util/batches.js) so an omitted per_page still yields a
				// correct X-WP-TotalPages instead of guessing from the
				// current page's row count.
				'default'     => 100,
			],
		];
	}

	/**
	 * Resource segment → capability suffix. New resources must be listed here
	 * before they can be batched; unknown paths are rejected.
	 *
	 * @var array<string, string>
	 */
	private const RESOURCE_CAP_SUFFIX = [
		'products'             => 'sc_products',
		'product_collections'  => 'sc_products',
		'product_groups'       => 'sc_products',
		'prices'               => 'sc_prices',
		'bumps'                => 'sc_prices',
		'auto_fees'            => 'sc_prices',
		'upsell_funnels'       => 'sc_prices',
		'reviews'              => 'sc_reviews',
		'orders'               => 'sc_orders',
		'fulfillments'         => 'sc_orders',
		'shipments'            => 'sc_orders',
		'customers'            => 'sc_customers',
		'subscriptions'        => 'sc_subscriptions',
		'invoices'             => 'sc_invoices',
		'coupons'              => 'sc_coupons',
		'promotions'           => 'sc_promotions',
		'affiliations'         => 'sc_affiliates',
		'referrals'            => 'sc_affiliates',
		'payouts'              => 'sc_affiliates',
		'affiliation_requests' => 'sc_affiliates',
		'licenses'             => 'sc_licenses',
		'webhooks'             => 'sc_webhooks',
		'medias'               => 'sc_medias',
	];

	/**
	 * The fields of an operation that are sent to the platform.
	 *
	 * @var string[]
	 */
	private const OPERATION_FIELDS = [ 'http_method', 'path', 'body', 'query_params' ];

	/**
	 * Index permissions.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return bool
	 */
	public function get_items_permissions_check( $request ) {
		return $this->userCanUseBatches();
	}

	/**
	 * Find permissions.
	 *
	 * Coarse gate only — no platform call here, the client polls this route on
	 * an interval. BatchesController::find() redacts the operations the caller
	 * may not read.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return bool
	 */
	public function get_item_permissions_check( $request ) {
		return $this->userCanUseBatches();
	}

	/**
	 * Validates every operation against the cap the caller would have needed
	 * to perform it directly — otherwise a user with `edit_sc_products` could
	 * smuggle `DELETE /v1/customers/{id}` through the batch proxy.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return true|\WP_Error
	 */
	public function create_item_permissions_check( $request ) {
		if ( ! $this->userCanUseBatches() ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'You are not allowed to use the batch endpoint.', 'surecart' ),
				[ 'status' => 403 ]
			);
		}

		$operations = self::operationsFrom( $request );
		if ( empty( $operations ) ) {
			return new \WP_Error(
				'rest_invalid_param',
				__( 'A batch must contain at least one operation, sent as JSON.', 'surecart' ),
				[ 'status' => 400 ]
			);
		}

		foreach ( $operations as $op ) {
			$http_method = $op['http_method'] ?? '';
			$path        = $op['path'] ?? '';
			// Anything but a string is refused here, as requiredCapabilityFor() would throw on it.
			$cap = is_string( $http_method ) && is_string( $path ) ? self::requiredCapabilityFor( $http_method, $path ) : null;
			if ( ! $cap ) {
				return new \WP_Error(
					'rest_forbidden',
					__( 'Unsupported operation in batch.', 'surecart' ),
					[ 'status' => 403 ]
				);
			}
			if ( ! current_user_can( $cap ) ) {
				return new \WP_Error(
					'rest_forbidden',
					__( 'You are not allowed to perform one or more operations in this batch.', 'surecart' ),
					[ 'status' => 403 ]
				);
			}
		}

		return true;
	}

	/**
	 * The operations of a create request, each reduced to the fields the
	 * platform accepts.
	 *
	 * The permission check and the controller both read this, so what gets
	 * checked is exactly what gets sent. Only the JSON body counts, as that is
	 * the only body the controller forwards.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return array[]
	 */
	public static function operationsFrom( \WP_REST_Request $request ): array {
		$params     = (array) $request->get_json_params();
		$operations = $params['batch_operations'] ?? [];
		if ( ! is_array( $operations ) ) {
			return [];
		}

		return array_map(
			function ( $operation ) {
				// A non-array entry comes out empty, which the permission check refuses.
				return array_intersect_key( (array) $operation, array_flip( self::OPERATION_FIELDS ) );
			},
			array_values( $operations )
		);
	}

	/**
	 * Coarse gate for read-side endpoints; create_item enforces per-op auth.
	 *
	 * @return bool
	 */
	private function userCanUseBatches(): bool {
		foreach ( self::RESOURCE_CAP_SUFFIX as $suffix ) {
			if ( current_user_can( 'edit_' . $suffix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Returns null for unknown paths — callers treat null as deny.
	 *
	 * @param string $http_method GET, POST, PATCH, PUT, DELETE.
	 * @param string $path        e.g. `/v1/products/abc`.
	 * @return string|null
	 */
	public static function requiredCapabilityFor( string $http_method, string $path ): ?string {
		$path = self::routedPath( $path );
		// A `.` or `..` segment could resolve to another resource than the one checked.
		if ( preg_match( '#(^|/)(\.|%2e){1,2}(/|$)#i', $path ) ) {
			return null;
		}
		if ( ! preg_match( '#^/v1/([a-z_]+)#i', $path, $matches ) ) {
			return null;
		}
		$resource = strtolower( $matches[1] );
		$suffix   = self::RESOURCE_CAP_SUFFIX[ $resource ] ?? null;
		if ( ! $suffix ) {
			return null;
		}

		$verb = strtoupper( $http_method );
		if ( 'GET' === $verb ) {
			// Price-family resources (prices, bumps, auto_fees, upsell_funnels)
			// gate GET with edit_, not read_ — see e.g.
			// BumpRestServiceProvider::get_items_permissions_check().
			if ( 'sc_prices' === $suffix ) {
				return 'edit_' . $suffix;
			}
			return 'read_' . $suffix;
		}
		if ( 'DELETE' === $verb ) {
			return 'delete_' . $suffix;
		}
		// A collection-level POST is a create, which the direct endpoints gate
		// with publish_ (e.g. FulfillmentRestServiceProvider). POST on an item
		// sub-action such as /shipments/{id}/purchase is still an edit.
		if ( 'POST' === $verb && preg_match( '#^/v1/[a-z_]+/?$#i', $path ) ) {
			return 'publish_' . $suffix;
		}
		// Duplicating creates a copy, which RestServiceProvider gates with create_item_permissions_check.
		if ( 'POST' === $verb && preg_match( '#^/v1/[a-z_]+/[^/]+/duplicate$#i', $path ) ) {
			return 'publish_' . $suffix;
		}

		return 'edit_' . $suffix;
	}

	/**
	 * The path as the platform routes it, so `/v1//products/` and
	 * `/v1/products.json` are judged as the collection they create on.
	 *
	 * Rails ignores repeated and trailing slashes and reads a trailing
	 * `.{format}`; a query or fragment is not part of the route. Only used to
	 * pick the capability; the forwarded path is left alone.
	 *
	 * @param string $path Operation path.
	 * @return string
	 */
	private static function routedPath( string $path ): string {
		$path = preg_replace( '#[?\#].*$#s', '', $path );
		$path = rtrim( preg_replace( '#/{2,}#', '/', $path ), '/' );
		$path = preg_replace( '#\.[^/.]+$#', '', $path );

		return rtrim( $path, '/' );
	}
}
