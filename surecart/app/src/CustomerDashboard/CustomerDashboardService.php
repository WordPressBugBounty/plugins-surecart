<?php

namespace SureCart\CustomerDashboard;

use SureCart\CustomerDashboard\Resources\ResourceRegistry;
use SureCart\Support\Blocks\TemplateUtilityService;

/**
 * The block customer dashboard: which design is on, routing, resources and links.
 */
class CustomerDashboardService {
	/**
	 * Classic page template the dashboard page is assigned.
	 *
	 * @var string
	 */
	const PAGE_TEMPLATE = 'pages/template-surecart-dashboard.php';

	/**
	 * User meta that shows a store admin the block dashboard while customers keep the classic one.
	 *
	 * @var string
	 */
	const PREVIEW_META = 'surecart_customer_dashboard_preview';

	/**
	 * Query arg that turns the preview on or off.
	 *
	 * @var string
	 */
	const PREVIEW_ARG = 'sc-dashboard-preview';

	/**
	 * Router.
	 *
	 * @var Router
	 */
	protected $router;

	/**
	 * Resources.
	 *
	 * @var ResourceRegistry
	 */
	protected $resources;

	/**
	 * List item scope.
	 *
	 * @var ItemScope
	 */
	protected $scope;

	/**
	 * Template rendering.
	 *
	 * @var TemplateService
	 */
	protected $templates;

	/**
	 * Navigation items, resolved once per request.
	 *
	 * @var Navigation|null
	 */
	protected $navigation;

	/**
	 * Constructor.
	 *
	 * @param Router           $router    Router.
	 * @param ResourceRegistry $resources Resources.
	 * @param ItemScope        $scope     List item scope.
	 * @param TemplateService  $templates Template rendering.
	 */
	public function __construct( Router $router, ResourceRegistry $resources, ItemScope $scope, TemplateService $templates ) {
		$this->router    = $router;
		$this->resources = $resources;
		$this->scope     = $scope;
		$this->templates = $templates;
	}

	/**
	 * Router.
	 *
	 * @return Router
	 */
	public function router(): Router {
		return $this->router;
	}

	/**
	 * Resources.
	 *
	 * @return ResourceRegistry
	 */
	public function resources(): ResourceRegistry {
		return $this->resources;
	}

	/**
	 * List item scope.
	 *
	 * @return ItemScope
	 */
	public function scope(): ItemScope {
		return $this->scope;
	}

	/**
	 * Template rendering.
	 *
	 * @return TemplateService
	 */
	public function templates(): TemplateService {
		return $this->templates;
	}

	/**
	 * Navigation items.
	 *
	 * @return Navigation
	 */
	public function navigation(): Navigation {
		if ( null === $this->navigation ) {
			$this->navigation = new Navigation();
		}
		return $this->navigation;
	}

	/**
	 * The design for a store that has not stored one yet.
	 *
	 * The option is written on `admin_init` after an update, so until then an existing store
	 * (one with a migration version) must still read as classic.
	 *
	 * @return string `blocks` or `classic`.
	 */
	public static function defaultDesign(): string {
		return '0.0.0' === get_option( 'surecart_migration_version', '0.0.0' ) ? 'blocks' : 'classic';
	}

	/**
	 * Whether the dashboard renders from block templates instead of the classic page.
	 *
	 * @return bool
	 */
	public function usesBlocks(): bool {
		/**
		 * Filter whether the customer dashboard uses the block templates.
		 *
		 * @param bool $use_blocks Whether the block dashboard is on.
		 */
		return (bool) apply_filters( 'surecart/customer_dashboard/use_blocks', $this->isOn() || $this->isPreviewing() );
	}

	/**
	 * Whether the store turned the block dashboard on for customers.
	 *
	 * @return bool
	 */
	public function isOn(): bool {
		return 'classic' !== \SureCart::settings()->get( 'customer_dashboard_design', self::defaultDesign() );
	}

	/**
	 * Whether the store's dashboard page is on the SureCart Dashboard template. The block
	 * dashboard only takes over that template, so on any other the setting changes nothing.
	 *
	 * @return bool
	 */
	public function pageUsesTemplate(): bool {
		$page_id = \SureCart::pages()->getId( 'dashboard' );
		return $page_id && self::PAGE_TEMPLATE === get_page_template_slug( $page_id );
	}

	/**
	 * Whether this admin previews the block dashboard while customers still get the classic one.
	 *
	 * @return bool
	 */
	public function isPreviewing(): bool {
		return ! $this->isOn() && current_user_can( 'manage_options' ) && (bool) get_user_meta( get_current_user_id(), self::PREVIEW_META, true );
	}

	/**
	 * Link that starts or ends this admin's preview, then returns to the dashboard.
	 *
	 * @param bool $on Start (true) or end the preview.
	 *
	 * @return string
	 */
	public function previewUrl( bool $on = true ): string {
		return $this->previewActionUrl( $on ? 'on' : 'off' );
	}

	/**
	 * Link that turns the block dashboard on for every customer, ending the preview.
	 *
	 * @return string
	 */
	public function turnOnUrl(): string {
		return $this->previewActionUrl( 'publish' );
	}

	/**
	 * A nonce-protected preview action link back to the dashboard.
	 *
	 * @param string $action `on`, `off` or `publish`.
	 *
	 * @return string
	 */
	protected function previewActionUrl( string $action ): string {
		// Not wp_nonce_url(): it escapes `&` to `&amp;`, which breaks the URL in JS.
		return add_query_arg(
			[
				self::PREVIEW_ARG => $action,
				'_wpnonce'        => wp_create_nonce( 'surecart_dashboard_preview' ),
			],
			\SureCart::pages()->url( 'dashboard' )
		);
	}

	/**
	 * Start or end the preview, or turn it on for customers, from a `previewUrl()` / `turnOnUrl()` link.
	 *
	 * @return void
	 */
	public function handlePreviewRequest() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified below.
		$state = isset( $_GET[ self::PREVIEW_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::PREVIEW_ARG ] ) ) : '';
		if ( ! in_array( $state, [ 'on', 'off', 'publish' ], true ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		check_admin_referer( 'surecart_dashboard_preview' );

		if ( 'publish' === $state ) {
			update_option( 'surecart_customer_dashboard_design', 'blocks' );
		} elseif ( 'on' === $state ) {
			update_user_meta( get_current_user_id(), self::PREVIEW_META, 1 );
		} else {
			delete_user_meta( get_current_user_id(), self::PREVIEW_META );
		}

		wp_safe_redirect( \SureCart::pages()->url( 'dashboard' ) );
		exit;
	}

	/**
	 * Whether this request is the dashboard page.
	 *
	 * @return bool
	 */
	public function isDashboardPage(): bool {
		return is_page_template( self::PAGE_TEMPLATE );
	}

	/**
	 * A dashboard URL with query args.
	 *
	 * @param array $args Query args, e.g. [ 'model' => 'order', 'action' => 'index' ].
	 *
	 * @return string
	 */
	public function url( array $args = [] ): string {
		$base = $this->isDashboardPage() ? get_permalink() : \SureCart::pages()->url( 'dashboard' );
		return add_query_arg( $args, $base );
	}

	/**
	 * The current screen's URL with extra args, built from the known route args only.
	 *
	 * @param array $args Query args to add.
	 *
	 * @return string
	 */
	public function routeUrl( array $args = [] ): string {
		$route = array_filter(
			[
				'model'  => $this->router->model(),
				'action' => $this->router->action(),
				'id'     => $this->router->id(),
			]
		);
		return $this->url( array_merge( $route, $args ) );
	}

	/**
	 * Server state the `surecart/customer-dashboard` store reads, for any block that binds it.
	 *
	 * @return void
	 */
	public function seedState() {
		wp_interactivity_state(
			'surecart/customer-dashboard',
			[
				'genericError' => __( 'Something went wrong. Please try again.', 'surecart' ),
				'copyText'     => __( 'Copy', 'surecart' ),
				'copiedText'   => __( 'Copied', 'surecart' ),
				'copyLabel'    => fn() => ! empty( wp_interactivity_get_context()['copied'] ) ? __( 'Copied', 'surecart' ) : __( 'Copy', 'surecart' ),
				'copyStatus'   => '',
			]
		);
	}

	/**
	 * Register a request in server state and return the key that sends it.
	 *
	 * Post markup can write any `data-wp-*` attribute, so nothing about a request comes from
	 * context. Print the key as `data-sc:key` on the button or form that runs the action, and as
	 * `data-sc:fields` on the element holding its named controls. Never put it in context or state
	 * a directive can read.
	 *
	 * @param array $request {
	 *     Request.
	 *
	 *     @type string $path              REST path.
	 *     @type string $method            HTTP method.
	 *     @type array  $data              Values that win over the form's own.
	 *     @type string $redirect          Where to go afterwards; the screen re-renders without one.
	 *     @type bool   $followResponseUrl Whether to go to the URL the API returns.
	 *     @type array  $omitWithout       Field groups left out while one field is empty, as [ group => field ].
	 * }
	 *
	 * @return string The key.
	 */
	public function requestKey( array $request ): string {
		// The store's generic error is shown when a key doesn't resolve.
		$this->seedState();

		return $this->stash( 'surecart/customer-dashboard', 'requests', $request );
	}

	/**
	 * Register a flow's subscription id and return URLs, printed the same way as requestKey().
	 *
	 * @param string $namespace    Store namespace the flow's script reads.
	 * @param array  $subscription `subscriptionId`, plus what the flow's script needs, e.g. `backUrl`.
	 *
	 * @return string The key.
	 */
	public function subscriptionKey( string $namespace, array $subscription ): string {
		return $this->stash( $namespace, 'subscriptions', $subscription );
	}

	/**
	 * Store an entry in a namespace's state under a random key, so markup can't guess it.
	 *
	 * @param string $namespace Store namespace.
	 * @param string $slot      State key holding the entries.
	 * @param array  $entry     Entry.
	 *
	 * @return string The key.
	 */
	protected function stash( string $namespace, string $slot, array $entry ): string {
		$key = wp_generate_uuid4();
		wp_interactivity_state( $namespace, [ $slot => [ $key => $entry ] ] );

		return $key;
	}

	/**
	 * The item a field or action renders: the list item in scope, else the routed record.
	 *
	 * @param string $resource Resource name.
	 *
	 * @return object|null
	 */
	public function item( string $resource ) {
		$item = $this->scope->current( $resource );
		if ( $item ) {
			return $item;
		}

		$registered = $this->resources->get( $resource );
		$record     = $registered ? $registered->record() : null;

		return $record && ! is_wp_error( $record ) ? $record : null;
	}

	/**
	 * One page of a resource's items, as a list block asks for it.
	 *
	 * @param string $resource   Resource name.
	 * @param int    $per_page   Items per page.
	 * @param bool   $paginate   Whether the URL's page applies.
	 * @param bool   $for_record Only items of the record the URL points at, e.g. a license's activations.
	 *
	 * @return array|\WP_Error|null Null for an unknown resource.
	 */
	public function listItems( string $resource, int $per_page, bool $paginate, bool $for_record ) {
		$registered = $this->resources->get( $resource );
		if ( ! $registered ) {
			return null;
		}

		$args = [
			'per_page' => min( 100, max( 1, $per_page ) ),
			'page'     => $paginate ? $this->router->page() : 1,
		];

		if ( $for_record ) {
			if ( '' === $this->router->id() ) {
				return [
					'items' => [],
					'page'  => 1,
					'pages' => 0,
				];
			}
			$args[ $this->router->model() . '_ids' ] = [ $this->router->id() ];
		}

		return $registered->items( $args );
	}

	/**
	 * Run classic dashboard middleware (`handle( $action, $next )`) in order, so block flows
	 * keep the classic gates (nonces, permissions, payment-intent returns) without a copy.
	 *
	 * @param string[] $middleware Middleware classes; the first runs first.
	 *
	 * @return mixed What the innermost step returns.
	 */
	public function runMiddleware( array $middleware ) {
		$next = fn() => true;
		foreach ( array_reverse( $middleware ) as $class ) {
			$next = fn() => ( new $class() )->handle( $this->router->action(), $next );
		}
		return $next();
	}

	/**
	 * Site Editor link for a dashboard template part; the layout by default.
	 *
	 * @param string $slug Template part slug.
	 *
	 * @return string
	 */
	public function editUrl( string $slug = '' ): string {
		return admin_url( 'site-editor.php?postType=wp_template_part&canvas=edit&postId=' . rawurlencode( TemplateUtilityService::PLUGIN_SLUG . '//' . ( $slug ? $slug : Router::slug() ) ) );
	}
}
