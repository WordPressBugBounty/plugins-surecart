<?php

namespace SureCart\AIBuilder;

/**
 * The editor's routes: each takes the unsaved document and returns what `ContentService` computes.
 */
class ContentRestController {
	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	const NAMESPACE_V1 = 'surecart/v1';

	/**
	 * The service.
	 *
	 * @var ContentService
	 */
	protected $content;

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
		add_action( 'rest_api_init', array( $this, 'registerRoutes' ) );
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function registerRoutes() {
		$document = array(
			'type'      => 'string',
			'required'  => true,
			'maxLength' => ContentService::MAX_LENGTH,
		);

		$destination = array(
			'type'    => 'string',
			'enum'    => ContentCompiler::destinations(),
			'default' => 'page',
		);

		// The on-page editor never shows problems, so it skips the validation pass on every edit.
		$problems = array(
			'type'    => 'boolean',
			'default' => true,
		);

		$permission = array( $this, 'checkPermission' );
		$base       = '/ai-content-builder';

		register_rest_route(
			self::NAMESPACE_V1,
			$base . '/describe',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'describe' ),
				'permission_callback' => $permission,
				'args'                => array(
					'document'    => $document,
					'destination' => $destination,
					'problems'    => $problems,
					'document_id' => array(
						'type'        => 'string',
						'default'     => '',
						'description' => __( 'The stored document this preview stands in for, when the block references one.', 'surecart' ),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			$base . '/attribute',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'setAttribute' ),
				'permission_callback' => $permission,
				'args'                => array(
					'document'    => $document,
					'index'       => array(
						'type'     => 'integer',
						'required' => true,
					),
					'name'        => array(
						'type'     => 'string',
						'required' => true,
					),
					'value'       => array(
						'type'    => 'string',
						'default' => '',
					),
					'destination' => $destination,
					'problems'    => $problems,
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			$base . '/format',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'format' ),
				'permission_callback' => $permission,
				'args'                => array(
					'document'    => $document,
					'destination' => $destination,
				),
			)
		);

		// For a block that names its document, which lives on a carrier page rather than the post being edited.
		register_rest_route(
			self::NAMESPACE_V1,
			$base . '/document',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'getDocument' ),
				'permission_callback' => $permission,
				'args'                => array(
					'document_id' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			$base . '/preview',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => $permission,
				'args'                => array(
					'document'    => $document,
					// Untyped: in the site editor this is a template id string, which should cast to 0 ("no post").
					'post_id'     => array(),
					'product'     => array(
						'type'        => 'string',
						'default'     => '',
						'description' => __( 'Which product to render a product template against — a slug, name, platform id or post id. Defaults to any published product.', 'surecart' ),
					),
					'template'    => array(
						'type'        => 'string',
						'default'     => '',
						'description' => __( 'The site editor template or part being edited, which decides where a dashboard part previews.', 'surecart' ),
					),
					'destination' => $destination,
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			$base . '/copy',
			array(
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'setCopy' ),
					'permission_callback' => $permission,
					'args'                => array(
						'document'    => $document,
						'text_index'  => array(
							'type'     => 'integer',
							'required' => true,
						),
						'html'        => array(
							'type'    => 'string',
							'default' => '',
						),
						'destination' => $destination,
						'problems'    => $problems,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			$base . '/anchor',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'anchor' ),
				'permission_callback' => $permission,
				'args'                => array(
					'document' => $document,
					'ordinal'  => array(
						'type'     => 'integer',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			$base . '/tag',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'setTag' ),
				'permission_callback' => $permission,
				'args'                => array(
					'document'    => $document,
					'text_index'  => array(
						'type'     => 'integer',
						'required' => true,
					),
					'tag'         => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => ContentStructure::PROSE_TAGS,
					),
					'destination' => $destination,
					'problems'    => $problems,
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			$base . '/text',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'setText' ),
				'permission_callback' => $permission,
				'args'                => array(
					'document'    => $document,
					'text_index'  => array(
						'type'     => 'integer',
						'required' => true,
					),
					'text'        => array(
						'type'    => 'string',
						'default' => '',
					),
					'destination' => $destination,
					'problems'    => $problems,
				),
			)
		);
	}

	/**
	 * Whether the current user may read or change a document.
	 *
	 * @return bool
	 */
	public function checkPermission() {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Describe a document.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return \WP_REST_Response
	 */
	public function describe( $request ) {
		return rest_ensure_response(
			$this->content->describe(
				(string) $request->get_param( 'document' ),
				(string) $request->get_param( 'destination' ),
				false !== $request->get_param( 'problems' )
			)
		);
	}

	/**
	 * Rewrite one attribute and describe the result.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return \WP_REST_Response
	 */
	public function setAttribute( $request ) {
		$document = $this->content->setAttribute(
			(string) $request->get_param( 'document' ),
			(int) $request->get_param( 'index' ),
			(string) $request->get_param( 'name' ),
			(string) $request->get_param( 'value' )
		);

		return rest_ensure_response( $this->describeFor( $document, $request ) );
	}

	/**
	 * Re-indent a document and describe the result.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return \WP_REST_Response
	 */
	public function format( $request ) {
		$document = $this->content->format( (string) $request->get_param( 'document' ) );

		return rest_ensure_response( $this->describeFor( $document, $request ) );
	}

	/**
	 * Read a document, and the page carrying it, by its stable id.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function getDocument( $request ) {
		$page_id = $this->content->findPage( $request->get_param( 'document_id' ) );

		if ( empty( $page_id ) ) {
			return new \WP_Error(
				'unknown_document',
				__( 'No document has that id.', 'surecart' ),
				array( 'status' => 404 )
			);
		}

		// The route is open to any editor; the document itself belongs to a page they may not edit.
		if ( ! current_user_can( 'edit_post', $page_id ) ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to do that.', 'surecart' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		return rest_ensure_response(
			array(
				'document' => $this->content->read( $page_id ),
				'page_id'  => $page_id,
			)
		);
	}

	/**
	 * Stage a document for the preview pane.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return \WP_REST_Response
	 */
	public function preview( $request ) {
		$post_id = (int) $request->get_param( 'post_id' );

		// The preview renders in this post's context, so it must not reveal a post the user cannot read.
		if ( $post_id && ! current_user_can( 'read_post', $post_id ) ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to do that.', 'surecart' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		return rest_ensure_response(
			$this->content->preview(
				(string) $request->get_param( 'document' ),
				(int) $request->get_param( 'post_id' ),
				(string) $request->get_param( 'destination' ),
				ContentPreview::TTL,
				(string) $request->get_param( 'product' ),
				(string) $request->get_param( 'document_id' ),
				(string) $request->get_param( 'template' )
			)
		);
	}

	/**
	 * Locate one element with a snippet that occurs once, for an AI note.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return \WP_REST_Response
	 */
	public function anchor( $request ) {
		return rest_ensure_response(
			$this->content->noteAnchor(
				(string) $request->get_param( 'document' ),
				(int) $request->get_param( 'ordinal' )
			)
		);
	}

	/**
	 * Replace a line of copy, and describe the result.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function setCopy( $request ) {
		$document = $this->content->setCopy(
			(string) $request->get_param( 'document' ),
			(int) $request->get_param( 'text_index' ),
			(string) $request->get_param( 'html' )
		);

		if ( is_wp_error( $document ) ) {
			return $document;
		}

		return rest_ensure_response( $this->describeFor( $document, $request ) );
	}

	/**
	 * Change the element a line of copy sits in, and describe the result.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function setTag( $request ) {
		$document = $this->content->setTag(
			(string) $request->get_param( 'document' ),
			(int) $request->get_param( 'text_index' ),
			(string) $request->get_param( 'tag' )
		);

		if ( is_wp_error( $document ) ) {
			return $document;
		}

		return rest_ensure_response( $this->describeFor( $document, $request ) );
	}

	/**
	 * Rewrite one text node and describe the result.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return \WP_REST_Response
	 */
	public function setText( $request ) {
		$document = $this->content->setText(
			(string) $request->get_param( 'document' ),
			(int) $request->get_param( 'text_index' ),
			(string) $request->get_param( 'text' )
		);

		if ( is_wp_error( $document ) ) {
			return $document;
		}

		return rest_ensure_response( $this->describeFor( $document, $request ) );
	}

	/**
	 * Describe an edited document under the destination the editor is validating against.
	 *
	 * @param string           $document The edited document.
	 * @param \WP_REST_Request $request  The request.
	 *
	 * @return array
	 */
	protected function describeFor( $document, $request ) {
		return $this->content->describe(
			$document,
			(string) $request->get_param( 'destination' ),
			false !== $request->get_param( 'problems' )
		);
	}
}
