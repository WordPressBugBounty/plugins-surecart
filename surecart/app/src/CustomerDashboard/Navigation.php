<?php

namespace SureCart\CustomerDashboard;

use SureCart\Controllers\Web\DashboardController;

/**
 * Dashboard navigation items, from the classic sidebar's source so its page toggles and the
 * `surecart/dashboard/navigation` filter (integration tabs) apply to the block dashboard too.
 */
class Navigation {
	/**
	 * Item keys the navigation offers as link blocks; anything else in the filter is an integration's.
	 *
	 * @var string[]
	 */
	const KEYS = [ 'dashboard', 'orders', 'invoices', 'subscriptions', 'downloads', 'saved', 'account', 'billing', 'logout', 'home' ];

	/**
	 * The default link order, with '' marking a separator.
	 *
	 * @var string[]
	 */
	const DEFAULT_LAYOUT = [ 'dashboard', 'orders', 'invoices', 'subscriptions', 'downloads', 'saved', '', 'account', 'billing', '', 'logout', 'home' ];

	/**
	 * Resolved items, keyed by item key.
	 *
	 * @var array|null
	 */
	protected $items;

	/**
	 * All available items keyed by key: [ icon_name, name, active, href ].
	 *
	 * An item the store or customer doesn't have (disabled tab, no billing customer) is absent.
	 *
	 * @return array
	 */
	public function items(): array {
		if ( null !== $this->items ) {
			return $this->items;
		}

		$controller  = new DashboardController();
		$this->items = array_merge(
			$controller->getNavigation(),
			$controller->getAccountNavigation(),
			[
				'logout' => [
					'icon_name' => 'log-out',
					'name'      => __( 'Log Out', 'surecart' ),
					'active'    => false,
					'href'      => wp_logout_url( get_permalink() ),
				],
				'home'   => [
					'icon_name' => is_rtl() ? 'arrow-right' : 'arrow-left',
					/** This filter is documented in templates/pages/template-surecart-dashboard.php */
					'name'      => apply_filters( 'sc_customer_dashboard_back_home_text', __( 'Back Home', 'surecart' ) ),
					'active'    => false,
					/** This filter is documented in templates/pages/template-surecart-dashboard.php */
					'href'      => apply_filters( 'sc_customer_dashboard_back_home_url', get_home_url() ),
				],
			]
		);

		return $this->items;
	}

	/**
	 * One item, or null when it isn't available.
	 *
	 * @param string $key Item key.
	 *
	 * @return array|null
	 */
	public function item( string $key ): ?array {
		return $this->items()[ $key ] ?? null;
	}

	/**
	 * Items integrations added through the navigation filter.
	 *
	 * @return array
	 */
	public function extras(): array {
		return array_diff_key( $this->items(), array_flip( self::KEYS ) );
	}
}
