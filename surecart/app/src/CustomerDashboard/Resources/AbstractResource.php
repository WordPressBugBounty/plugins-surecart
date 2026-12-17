<?php

namespace SureCart\CustomerDashboard\Resources;

use SureCart\CustomerDashboard\Router;
use SureCart\Models\User;

/**
 * An API model the customer reads through the same capabilities the REST API checks.
 */
abstract class AbstractResource implements Resource {
	/**
	 * Model class.
	 *
	 * @var string
	 */
	protected $model = '';

	/**
	 * Capability noun: `order` checks `read_sc_order` and `read_sc_orders`.
	 *
	 * @var string
	 */
	protected $capability = '';

	/**
	 * Expands for the routed record.
	 *
	 * @var string[]
	 */
	protected $with = [];

	/**
	 * Expands for lists.
	 *
	 * @var string[]
	 */
	protected $list_with = [];

	/**
	 * Classic dashboard filter the list query also runs through, so existing customizations apply.
	 *
	 * @var string
	 */
	protected $query_filter = '';

	/**
	 * Field keys a new list shows.
	 *
	 * @var string[]
	 */
	protected $columns = [];

	/**
	 * A stacked row instead of table columns: a title field over detail fields, like the
	 * classic plans list. `meta` shows the details small and muted. Empty for a table row.
	 *
	 * @var array{title?: string, details?: string[], meta?: bool}
	 */
	protected $stacked = [];

	/**
	 * Icon shown with the empty list message.
	 *
	 * @var string
	 */
	protected $icon = 'inbox';

	/**
	 * Link actions shown beside a record's heading: action key => icon.
	 *
	 * @var array
	 */
	protected $header_actions = [];

	/**
	 * Per-request results.
	 *
	 * @var array
	 */
	private $cache = [];

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return $this->icon;
	}

	/**
	 * {@inheritDoc}
	 */
	public function columns(): array {
		return $this->columns;
	}

	/**
	 * The stacked row layout, if this resource lists that way.
	 *
	 * @return array
	 */
	public function stacked(): array {
		return $this->stacked;
	}

	/**
	 * Field definitions before filtering.
	 *
	 * @return array
	 */
	abstract protected function fieldDefinitions(): array;

	/**
	 * {@inheritDoc}
	 */
	public function fields(): array {
		/**
		 * Filter the fields a customer dashboard resource can render.
		 *
		 * @param array    $fields   key => [ label, sample, badge (editor sample as a badge of this type), preview (callable: editor sample markup), render( $item ): string ].
		 * @param string   $name     Resource name, e.g. `order`.
		 * @param Resource $resource The resource.
		 */
		return $this->memo( 'fields', fn() => (array) apply_filters( 'surecart/customer_dashboard/fields', $this->fieldDefinitions(), $this->name(), $this ) );
	}

	/**
	 * Action definitions before filtering.
	 *
	 * @return array
	 */
	protected function actionDefinitions(): array {
		return [];
	}

	/**
	 * {@inheritDoc}
	 */
	public function actions(): array {
		/**
		 * Filter the actions a customer dashboard resource offers.
		 *
		 * @param array    $actions  key => [ label, item_label (closure: label for this item), visible, href|request, confirm (string, or closure for this item) ].
		 * @param string   $name     Resource name, e.g. `order`.
		 * @param Resource $resource The resource.
		 */
		return $this->memo( 'actions', fn() => (array) apply_filters( 'surecart/customer_dashboard/actions', $this->actionDefinitions(), $this->name(), $this ) );
	}

	/**
	 * List header link definitions before filtering.
	 *
	 * @param array $items The listed items.
	 *
	 * @return array
	 */
	protected function listActionDefinitions( array $items ): array {
		return [];
	}

	/**
	 * {@inheritDoc}
	 */
	public function listActions( array $items ): array {
		/**
		 * Filter the links in a customer dashboard list's header.
		 *
		 * @param array    $actions  key => [ label, icon, href ].
		 * @param string   $name     Resource name, e.g. `payment_method`.
		 * @param array    $items    The listed items.
		 * @param Resource $resource The resource.
		 */
		return (array) apply_filters( 'surecart/customer_dashboard/list_actions', $this->listActionDefinitions( $items ), $this->name(), $items, $this );
	}

	/**
	 * {@inheritDoc}
	 */
	public function recordTitle(): string {
		return $this->label();
	}

	/**
	 * {@inheritDoc}
	 */
	public function recordActions( $record ): array {
		$links = [];
		foreach ( $this->header_actions as $key => $icon ) {
			$action = $this->actions()[ $key ] ?? null;
			if ( empty( $action['href'] ) || ( isset( $action['visible'] ) && is_callable( $action['visible'] ) && ! call_user_func( $action['visible'], $record ) ) ) {
				continue;
			}
			$links[ $key ] = [
				'label' => $action['label'] ?? '',
				'icon'  => $icon,
				'href'  => is_callable( $action['href'] ) ? call_user_func( $action['href'], $record ) : (string) $action['href'],
			];
		}
		return $links;
	}

	/**
	 * {@inheritDoc}
	 */
	public function record() {
		$router = \SureCart::customerDashboard()->router();

		if ( $router->model() !== $this->name() ) {
			return null;
		}

		if ( '' === $router->id() ) {
			return $router->hasInvalidId() ? new \WP_Error( 'not_found', __( 'Not found.', 'surecart' ) ) : null;
		}

		return $this->memo( 'record', fn() => $this->find( $router->id() ) );
	}

	/**
	 * Find one item the current user may read.
	 *
	 * @param string $id Item id.
	 *
	 * @return object|\WP_Error
	 */
	protected function find( string $id ) {
		if ( ! $this->canRead( $id ) ) {
			return $this->forbidden();
		}

		$record = $this->model::with( $this->with )->find( $id );

		if ( is_wp_error( $record ) ) {
			return $record;
		}

		return empty( $record->id ) ? new \WP_Error( 'not_found', __( 'Not found.', 'surecart' ) ) : $record;
	}

	/**
	 * Whether the current user may read one item: the check the REST API runs.
	 *
	 * @param string $id Item id.
	 *
	 * @return bool
	 */
	protected function canRead( string $id ): bool {
		return current_user_can( 'read_sc_' . $this->capability, $id );
	}

	/**
	 * {@inheritDoc}
	 */
	public function items( array $args ) {
		return $this->memo(
			'items:' . md5( wp_json_encode( $args ) ),
			function () use ( $args ) {
				$query = array_merge(
					[
						'customer_ids' => $this->customerIds(),
						'page'         => 1,
						'per_page'     => 10,
					],
					$this->query(),
					$args
				);

				if ( $this->query_filter ) {
					$query = apply_filters( $this->query_filter, $query );
				}

				if ( empty( $query['customer_ids'] ) ) {
					return $this->page( [], 1, 0 );
				}

				if ( ! current_user_can( 'read_sc_' . $this->capability . 's', $query ) ) {
					return $this->forbidden();
				}

				return $this->fetch( $query );
			}
		);
	}

	/**
	 * Extra list query args for this resource.
	 *
	 * @return array
	 */
	protected function query(): array {
		return [];
	}

	/**
	 * Fetch one page from the API.
	 *
	 * @param array $query Query, including `page` and `per_page`.
	 *
	 * @return array|\WP_Error
	 */
	protected function fetch( array $query ) {
		$page     = max( 1, (int) $query['page'] );
		$per_page = max( 1, (int) $query['per_page'] );
		unset( $query['page'], $query['per_page'] );

		$collection = $this->model::where( $query )->with( $this->list_with )->paginate(
			[
				'page'     => $page,
				'per_page' => $per_page,
			]
		);

		if ( is_wp_error( $collection ) ) {
			return $collection;
		}

		return $this->page( (array) ( $collection->data ?? [] ), $page, (int) $collection->totalPages() );
	}

	/**
	 * {@inheritDoc}
	 */
	public function url( $item ): string {
		$action = Router::DETAIL[ $this->name() ] ?? '';
		if ( '' === $action || empty( $item->id ) ) {
			return '';
		}

		return \SureCart::customerDashboard()->url(
			[
				'action' => $action,
				'model'  => $this->name(),
				'id'     => $item->id,
			]
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function title( $item ): string {
		if ( ! empty( $item->number ) ) {
			return '#' . $item->number;
		}
		return (string) ( $item->name ?? $item->price->product->name ?? $item->product->name ?? '' );
	}

	/**
	 * The current user's customer ids, as the sequential list the permission check requires.
	 *
	 * @return string[]
	 */
	protected function customerIds(): array {
		return array_values( (array) User::current()->customerIds() );
	}

	/**
	 * A list result.
	 *
	 * @param array $items Items.
	 * @param int   $page  Current page.
	 * @param int   $pages Total pages.
	 *
	 * @return array
	 */
	protected function page( array $items, int $page, int $pages ): array {
		return compact( 'items', 'page', 'pages' );
	}

	/**
	 * The error for a record or list the user may not read.
	 *
	 * @return \WP_Error
	 */
	protected function forbidden(): \WP_Error {
		return new \WP_Error( 'forbidden', __( 'You do not have permission to do this.', 'surecart' ) );
	}

	/**
	 * Resolve a value once per request.
	 *
	 * @param string   $key     Cache key.
	 * @param callable $resolve Resolver.
	 *
	 * @return mixed
	 */
	protected function memo( string $key, callable $resolve ) {
		if ( ! array_key_exists( $key, $this->cache ) ) {
			$this->cache[ $key ] = $resolve();
		}
		return $this->cache[ $key ];
	}
}
