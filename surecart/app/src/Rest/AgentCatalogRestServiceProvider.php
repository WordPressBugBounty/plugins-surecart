<?php

namespace SureCart\Rest;

use SureCart\AgentCatalog\AgentCatalogService;
use SureCart\Controllers\Rest\AgentCatalogController;

/**
 * Public, read-only product manifest for external AI shopping agents.
 *
 * While the merchant has it off the route answers as if it did not exist, so the store is
 * invisible to agents looking for it. The discovery link lives in the AgentCatalogService.
 */
class AgentCatalogRestServiceProvider extends RestServiceProvider implements RestServiceInterface {
	/**
	 * Endpoint.
	 *
	 * @var string
	 */
	protected $endpoint = 'agent-catalog';

	/**
	 * No model CRUD routes; the single read route is registered in registerRoutes().
	 *
	 * @var array
	 */
	protected $methods = [];

	/**
	 * Register REST Routes
	 *
	 * @return void
	 */
	public function registerRoutes() {
		register_rest_route(
			"$this->name/v$this->version",
			"$this->endpoint",
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => $this->callback( AgentCatalogController::class, 'index' ),
					'permission_callback' => [ $this, 'enabled' ],
					'args'                => [
						'page'     => [
							'description' => esc_html__( 'Page of the catalog to return.', 'surecart' ),
							'type'        => 'integer',
							'default'     => 1,
							'minimum'     => 1,
							// A huge page overflows the offset math on this public route.
							'maximum'     => 100000,
						],
						'per_page' => [
							'description' => esc_html__( 'Products per page.', 'surecart' ),
							'type'        => 'integer',
							// one request covers most stores; image lookups scale per item, so the default is also the cap.
							'default'     => AgentCatalogService::DEFAULT_PER_PAGE,
							'minimum'     => 1,
							'maximum'     => AgentCatalogService::DEFAULT_PER_PAGE,
						],
					],
				],
				'schema' => [ $this, 'get_item_schema' ],
			]
		);
	}

	/**
	 * Anyone may read the manifest while it is on; while it is off the route reads as missing.
	 *
	 * @return true|\WP_Error
	 */
	public function enabled() {
		if ( AgentCatalogService::isEnabled() ) {
			return true;
		}

		return new \WP_Error( 'rest_no_route', __( 'No route was found matching the URL and request method.', 'surecart' ), [ 'status' => 404 ] );
	}
}
