<?php

namespace SureCart\Rest;

use SureCart\Rest\RestServiceInterface;
use SureCart\Controllers\Rest\DirectUploadController;

/**
 * Service provider for direct upload (blob) Rest Requests.
 */
class DirectUploadRestServiceProvider extends RestServiceProvider implements RestServiceInterface {
	/**
	 * Endpoint.
	 *
	 * @var string
	 */
	protected $endpoint = 'direct_upload';

	/**
	 * Rest Controller
	 *
	 * @var string
	 */
	protected $controller = DirectUploadController::class;

	/**
	 * Methods allowed for the model.
	 *
	 * @var array
	 */
	protected $methods = [];

	/**
	 * Bootstrap routes
	 *
	 * @param  \Pimple\Container $container Service Container.
	 *
	 * @return void
	 */
	public function bootstrap( $container ) {
		parent::bootstrap( $container );
		add_filter( 'rest_allowed_cors_headers', [ $this, 'allowRequestedWithHeader' ], 10, 2 );
	}

	/**
	 * ActiveStorage always sends X-Requested-With, which core does not allow
	 * cross-origin. Without it the preflight fails when the REST API is on a
	 * different host than wp-admin.
	 *
	 * @param string[]              $allow_headers The list of request headers to allow.
	 * @param \WP_REST_Request|null $request       The request in context (WP 6.3+).
	 *
	 * @return string[]
	 */
	public function allowRequestedWithHeader( $allow_headers, $request = null ) {
		if ( ! $request instanceof \WP_REST_Request ) {
			return $allow_headers;
		}

		if ( ! preg_match( "#^/$this->name/v$this->version/$this->endpoint/(public|private)/?$#", $request->get_route() ) ) {
			return $allow_headers;
		}

		$allow_headers[] = 'X-Requested-With';
		return array_values( array_unique( $allow_headers ) );
	}

	/**
	 * Register REST Routes
	 *
	 * @return void
	 */
	public function registerRoutes() {
		register_rest_route(
			"$this->name/v$this->version",
			"$this->endpoint/(?P<service>public|private)",
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => $this->callback( $this->controller, 'create' ),
					'permission_callback' => [ $this, 'create_item_permissions_check' ],
					'args'                => [
						'service' => [
							'description' => esc_html__( 'Whether the file is public or private.', 'surecart' ),
							'type'        => 'string',
							'enum'        => [ 'public', 'private' ],
						],
						'blob'    => [
							'description' => esc_html__( 'The file metadata used to create the blob.', 'surecart' ),
							'type'        => 'object',
							'required'    => true,
							'properties'  => [
								'filename'     => [
									'type'      => 'string',
									'required'  => true,
									'minLength' => 1,
									'maxLength' => 255,
								],
								'byte_size'    => [
									'type'     => 'integer',
									'required' => true,
									'minimum'  => 0,
								],
								'checksum'     => [
									'description' => esc_html__( 'The base64 encoded MD5 digest of the file.', 'surecart' ),
									'type'        => 'string',
									'required'    => true,
									'pattern'     => '^[A-Za-z0-9+/]{22}==$',
								],
								'content_type' => [
									'type' => 'string',
								],
							],
						],
					],
				],
				'schema' => [ $this, 'get_item_schema' ],
			]
		);
	}

	/**
	 * Media creators can create the blob the media is made from.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 *
	 * @return bool
	 */
	public function create_item_permissions_check( $request ) {
		return current_user_can( 'publish_sc_medias' );
	}
}
