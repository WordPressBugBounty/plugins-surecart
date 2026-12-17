<?php

namespace SureCart\Rest;

use SureCart\Controllers\Rest\VariantOptionValuesController;
use SureCart\Rest\RestServiceInterface;

/**
 * Read-only list of the store's variant option names and values.
 *
 * Read from WordPress, not the platform: it is the same table the
 * storefront filters query, so the editor offers exactly what can match.
 */
class VariantOptionValuesRestServiceProvider extends RestServiceProvider implements RestServiceInterface {
	/**
	 * Endpoint.
	 *
	 * @var string
	 */
	protected $endpoint = 'variant_option_values';

	/**
	 * Rest Controller
	 *
	 * @var string
	 */
	protected $controller = VariantOptionValuesController::class;

	/**
	 * Methods allowed for the model.
	 *
	 * @var array
	 */
	protected $methods = [ 'index' ];

	/**
	 * Get the schema.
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
				'name'   => [
					'description' => esc_html__( 'The variant option name, e.g. Color.', 'surecart' ),
					'type'        => 'string',
					'readonly'    => true,
				],
				'values' => [
					'description' => esc_html__( 'The values used by published products.', 'surecart' ),
					'type'        => 'array',
					'items'       => [ 'type' => 'string' ],
					'readonly'    => true,
				],
			],
		];

		return $this->schema;
	}

	/**
	 * Anyone who can edit content can place a filter block, so they can list
	 * the option values it offers — published storefront data only.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 *
	 * @return boolean
	 */
	public function get_items_permissions_check( $request ) {
		return current_user_can( 'edit_posts' );
	}
}
