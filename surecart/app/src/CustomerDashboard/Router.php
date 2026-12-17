<?php

namespace SureCart\CustomerDashboard;

/**
 * Maps the classic dashboard URLs (`?model=&action=&id=`) to block template parts.
 */
class Router {
	/**
	 * Template part slug prefix.
	 *
	 * @var string
	 */
	const PREFIX = 'customer-dashboard';

	/**
	 * Pagination query arg, kept off `page`, which WordPress reserves for paged posts.
	 *
	 * @var string
	 */
	const PAGE_ARG = 'sc-page';

	/**
	 * Screen name for each model and action.
	 *
	 * @var array
	 */
	const ROUTES = [
		'order'          => [
			'index' => 'orders',
			'show'  => 'order',
		],
		'invoice'        => [ 'index' => 'invoices' ],
		'charge'         => [ 'index' => 'charges' ],
		'subscription'   => [
			'index'                 => 'subscriptions',
			'edit'                  => 'subscription',
			'confirm'               => 'subscription-change',
			'confirm_amount'        => 'subscription-change',
			'confirm_variation'     => 'subscription-change',
			'cancel'                => 'subscription-cancel',
			'payment'               => 'subscription-payment',
			'update_payment_method' => 'subscription-payment',
		],
		'payment_method' => [
			'index'  => 'payment-methods',
			'create' => 'payment-method-add',
		],
		'customer'       => [
			'show' => 'billing',
			'edit' => 'billing-edit',
		],
		'user'           => [
			'show' => 'account',
			'edit' => 'account',
		],
		'download'       => [
			'index' => 'downloads',
			'show'  => 'download',
		],
		'license'        => [
			'index' => 'licenses',
			'show'  => 'license',
		],
		'saved_item'     => [ 'index' => 'saved' ],
	];

	/**
	 * The action that opens one record, per model.
	 *
	 * @var array
	 */
	const DETAIL = [
		'order'        => 'show',
		'subscription' => 'edit',
		'download'     => 'show',
		'license'      => 'show',
		'customer'     => 'show',
	];

	/**
	 * Every screen a template part exists for, plus the two without a route.
	 *
	 * @return string[]
	 */
	public static function screens(): array {
		$screens = [ 'home', 'login' ];
		foreach ( self::ROUTES as $actions ) {
			$screens = array_merge( $screens, array_values( $actions ) );
		}
		return array_values( array_unique( $screens ) );
	}

	/**
	 * Template part slug for a screen; the shell itself is the bare prefix.
	 *
	 * @param string $screen Screen name, or '' for the shell.
	 *
	 * @return string
	 */
	public static function slug( string $screen = '' ): string {
		return '' === $screen ? self::PREFIX : self::PREFIX . '-' . $screen;
	}

	/**
	 * Query args that open a screen. A screen of one record opens its list instead, since it
	 * needs an id the caller doesn't have.
	 *
	 * @param string $screen Screen name.
	 *
	 * @return array Empty for the overview, the sign-in screen and an unknown screen.
	 */
	public static function args( string $screen ): array {
		foreach ( self::ROUTES as $model => $actions ) {
			$action = array_search( $screen, $actions, true );
			if ( false === $action ) {
				continue;
			}
			$needs_id = 'index' !== $action && isset( self::DETAIL[ $model ], $actions['index'] );
			return [
				'model'  => $model,
				'action' => $needs_id ? 'index' : $action,
			];
		}
		return [];
	}

	/**
	 * Every template part slug the dashboard owns.
	 *
	 * @return string[]
	 */
	public static function slugs(): array {
		return array_merge( [ self::slug() ], array_map( [ self::class, 'slug' ], self::screens() ) );
	}

	/**
	 * Screen labels, keyed by screen ('' is the shell).
	 *
	 * @return array
	 */
	public static function labels(): array {
		return [
			''                     => __( 'Layout', 'surecart' ),
			'home'                 => __( 'Overview', 'surecart' ),
			'login'                => __( 'Sign In', 'surecart' ),
			'orders'               => __( 'Orders', 'surecart' ),
			'order'                => __( 'Order', 'surecart' ),
			'invoices'             => __( 'Invoices', 'surecart' ),
			'charges'              => __( 'Payment History', 'surecart' ),
			'subscriptions'        => __( 'Plans', 'surecart' ),
			'subscription'         => __( 'Plan', 'surecart' ),
			'subscription-change'  => __( 'Change Plan', 'surecart' ),
			'subscription-cancel'  => __( 'Cancel Plan', 'surecart' ),
			'subscription-payment' => __( 'Plan Payment', 'surecart' ),
			'payment-methods'      => __( 'Payment Methods', 'surecart' ),
			'payment-method-add'   => __( 'Add Payment Method', 'surecart' ),
			'billing'              => __( 'Billing Details', 'surecart' ),
			'billing-edit'         => __( 'Edit Billing Details', 'surecart' ),
			'account'              => __( 'Account', 'surecart' ),
			'downloads'            => __( 'Downloads', 'surecart' ),
			'download'             => __( 'Download', 'surecart' ),
			'licenses'             => __( 'Licenses', 'surecart' ),
			'license'              => __( 'License', 'surecart' ),
			'saved'                => __( 'Saved Items', 'surecart' ),
		];
	}

	/**
	 * Human titles for the Site Editor.
	 *
	 * @return array
	 */
	public static function titles(): array {
		$titles = [];
		foreach ( self::labels() as $screen => $label ) {
			/* translators: %s: customer dashboard screen, e.g. "Orders". */
			$titles[ self::slug( $screen ) ] = sprintf( __( 'Customer Dashboard: %s', 'surecart' ), $label );
		}
		return $titles;
	}

	/**
	 * Breadcrumbs for the current screen: Dashboard, the model's list, its record, then the screen.
	 *
	 * @return array[] Each [ label, url ], the last without a url.
	 */
	public function breadcrumbs(): array {
		$screen = $this->screen();
		if ( null === $screen || 'home' === $screen ) {
			return [];
		}

		$dashboard = \SureCart::customerDashboard();
		$labels    = self::labels();
		$model     = $this->model();
		$crumbs    = [ [ __( 'Dashboard', 'surecart' ), $dashboard->url() ] ];
		$index     = self::ROUTES[ $model ]['index'] ?? '';
		$detail    = self::DETAIL[ $model ] ?? '';

		if ( $index && 'index' !== $this->action() ) {
			$crumbs[] = [ $labels[ $index ], $dashboard->url( [ 'model' => $model, 'action' => 'index' ] ) ];
		}

		if ( $detail && $this->id() && ! in_array( $this->action(), [ 'index', $detail ], true ) ) {
			$crumbs[] = [ $labels[ self::ROUTES[ $model ][ $detail ] ], $dashboard->url( [ 'model' => $model, 'action' => $detail, 'id' => $this->id() ] ) ];
		}

		$crumbs[] = [ $labels[ $screen ] ?? '', '' ];

		return $crumbs;
	}

	/**
	 * The requested model.
	 *
	 * @return string
	 */
	public function model(): string {
		$model = $this->param( 'model' );
		return isset( self::ROUTES[ $model ] ) ? $model : '';
	}

	/**
	 * The requested action.
	 *
	 * @return string
	 */
	public function action(): string {
		return $this->param( 'action' );
	}

	/**
	 * The requested record id.
	 *
	 * @return string
	 */
	public function id(): string {
		return self::sanitizeId( $this->param( 'id' ) );
	}

	/**
	 * Whether the URL carries an id that was rejected.
	 *
	 * @return bool
	 */
	public function hasInvalidId(): bool {
		return '' !== $this->param( 'id' ) && '' === $this->id();
	}

	/**
	 * An API id, or '' when it could change the API path or query it goes into.
	 *
	 * @param string $id Id from the request.
	 *
	 * @return string
	 */
	public static function sanitizeId( string $id ): string {
		return preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $id ) ? $id : '';
	}

	/**
	 * The requested list page.
	 *
	 * @return int
	 */
	public function page(): int {
		return max( 1, (int) $this->param( self::PAGE_ARG ) );
	}

	/**
	 * The screen for the current request, or null when the route does not exist.
	 *
	 * @return string|null
	 */
	public function screen(): ?string {
		if ( '' === $this->param( 'model' ) ) {
			return 'home';
		}

		if ( 'saved_item' === $this->model() && ! \SureCart::saved_items()->enabled() ) {
			return null;
		}

		return self::ROUTES[ $this->model() ][ $this->action() ] ?? null;
	}

	/**
	 * A sanitized query param.
	 *
	 * @param string $name Query param name.
	 *
	 * @return string
	 */
	protected function param( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : '';
	}
}
