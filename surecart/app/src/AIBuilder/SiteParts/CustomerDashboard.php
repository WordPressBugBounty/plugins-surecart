<?php

namespace SureCart\AIBuilder\SiteParts;

use SureCart\AIBuilder\Vocabulary\CustomerDashboard as Vocabulary;
use SureCart\CustomerDashboard\Router;

/**
 * Applying a document to the customizable customer dashboard: its layout or one screen, each a
 * template part the dashboard renders.
 */
class CustomerDashboard {
	/**
	 * Why the dashboard cannot take a document right now, if it cannot.
	 *
	 * @param string $screen The screen, or '' for the layout around every screen.
	 * @return \WP_Error|null
	 */
	public function refuse( $screen ) {
		// Its template parts only render while the block dashboard is on (or this admin previews it).
		if ( ! \SureCart::customerDashboard()->usesBlocks() ) {
			return new \WP_Error(
				'customer_dashboard_off',
				sprintf(
					/* translators: %s: how to turn the customizable dashboard on. */
					__( 'This store uses the classic customer dashboard, which a document cannot design. Before trying again, %s. Nothing was written.', 'surecart' ),
					Vocabulary::turnOnHint()
				),
				array( 'status' => 409 )
			);
		}

		if ( '' !== $screen && ! in_array( $screen, Router::screens(), true ) ) {
			return new \WP_Error(
				'unknown_screen',
				sprintf(
					/* translators: %s: comma-separated screen names. */
					__( 'screen must be empty for the layout around every screen, or one of: %s.', 'surecart' ),
					implode( ', ', Router::screens() )
				),
				array( 'status' => 400 )
			);
		}

		return null;
	}

	/**
	 * Why this document cannot be the dashboard part it is applied as, if it cannot.
	 *
	 * @param string $destination The document's stored destination.
	 * @param array  $blocks      The document's compiled blocks.
	 * @param string $screen      The screen, or '' for the layout.
	 * @return \WP_Error|null
	 */
	public function refuseDocument( $destination, $blocks, $screen ) {
		if ( 'customer-dashboard' !== $destination ) {
			return new \WP_Error( 'wrong_destination', __( 'A dashboard document must be stored with destination "customer-dashboard". Apply it again with that destination, then apply it here.', 'surecart' ), array( 'status' => 400 ) );
		}

		$slot = wp_get_first_block( $blocks, 'surecart/customer-dashboard-content' );

		// The layout is where each screen renders; a screen holding the slot would render itself.
		if ( '' === $screen && empty( $slot ) ) {
			return new \WP_Error( 'dashboard_needs_content', __( 'The dashboard layout must contain <sc-customer-dashboard-content></sc-customer-dashboard-content>, where every screen renders. Add it, usually beside sc-customer-dashboard-navigation, and apply-content again.', 'surecart' ), array( 'status' => 400 ) );
		}

		if ( '' !== $screen && ! empty( $slot ) ) {
			return new \WP_Error( 'screen_has_content', __( 'A screen renders inside the layout\'s sc-customer-dashboard-content, so it must not contain one. Remove it, or apply this document with no screen to make it the layout.', 'surecart' ), array( 'status' => 400 ) );
		}

		return null;
	}

	/**
	 * What the merchant needs to see a dashboard part and who it reaches.
	 *
	 * @param string $screen The screen, or '' for the layout.
	 * @return array
	 */
	public function facts( $screen ) {
		$dashboard = \SureCart::customerDashboard();

		return array(
			'screen' => $screen,
			'url'    => $dashboard->url( Router::args( $screen ) ),
			'live'   => $dashboard->isOn(),
			'note'   => $dashboard->isOn()
				? __( 'Customers see this as soon as it is applied.', 'surecart' )
				: __( 'Only admins previewing the customizable dashboard see this; customers keep the classic dashboard until it is turned on.', 'surecart' ),
		);
	}

	/**
	 * The template part a screen lives in, and its title.
	 *
	 * @param string $screen The screen, or '' for the layout.
	 * @return array { slug, title }
	 */
	public function part( $screen ) {
		$slug = Router::slug( $screen );

		return array(
			'slug'  => $slug,
			'title' => Router::titles()[ $slug ] ?? $slug,
		);
	}
}
