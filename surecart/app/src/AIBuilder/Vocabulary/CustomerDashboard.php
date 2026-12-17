<?php

namespace SureCart\AIBuilder\Vocabulary;

use SureCart\CustomerDashboard\Navigation;
use SureCart\CustomerDashboard\Resources\ResourceRegistry;
use SureCart\CustomerDashboard\TemplateService;

/**
 * What the content vocabulary knows about the customizable customer dashboard, kept apart so
 * dashboard changes stay out of the element catalogue.
 */
class CustomerDashboard {
	/**
	 * Blocks the default screens use that also render on ordinary pages.
	 *
	 * @var string[]
	 */
	const SHARED_BLOCKS = array( 'surecart/customer-saved-items' );

	/**
	 * The registered resources, read once for their attribute values.
	 *
	 * @var array|null
	 */
	protected $resources = null;

	/**
	 * Whether a block only renders inside the dashboard, so it stays out of every other scope.
	 *
	 * @param string $block Block name.
	 * @return bool
	 */
	public static function owns( $block ) {
		return in_array( $block, TemplateService::BLOCKS, true );
	}

	/**
	 * Whether a block belongs in the dashboard's scope.
	 *
	 * @param string $block Block name.
	 * @return bool
	 */
	public static function inScope( $block ) {
		return self::owns( $block ) || in_array( $block, self::SHARED_BLOCKS, true );
	}

	/**
	 * The values a dashboard block attribute takes, from the registered resources and navigation,
	 * so integrations that add a resource or field are offered too. Fields and actions depend on
	 * the resource in scope, so those come keyed by resource.
	 *
	 * @param string $block    Block name.
	 * @param string $authored Authored attribute name.
	 * @return array Extra schema keys: enum, or values_by_resource.
	 */
	public function values( $block, $authored ) {
		$per_item = array(
			'surecart/customer-field'  => 'field',
			'surecart/customer-action' => 'action',
		);

		if ( 'surecart/customer-dashboard-nav-link' === $block && 'item' === $authored ) {
			return array( 'enum' => array_merge( Navigation::KEYS, array( 'separator', 'custom' ) ) );
		}

		$is_resource = 'resource' === $authored && in_array( $block, array( 'surecart/customer-list', 'surecart/customer-record' ), true );

		if ( ! $is_resource && ( $per_item[ $block ] ?? '' ) !== $authored ) {
			return array();
		}

		// Its own registry, not the dashboard service: the catalogue is built wherever a document compiles.
		if ( null === $this->resources ) {
			$this->resources = ( new ResourceRegistry() )->all();
		}

		if ( $is_resource ) {
			return array( 'enum' => array_keys( $this->resources ) );
		}

		$by_resource = array();
		foreach ( $this->resources as $name => $resource ) {
			$by_resource[ $name ] = array_keys( 'field' === $authored ? $resource->fields() : $resource->actions() );
		}

		return array( 'values_by_resource' => $by_resource );
	}

	/**
	 * How the dashboard is designed, led by whether this store can design it at all.
	 *
	 * @return string
	 */
	public function rule() {
		$how = __( 'The customer dashboard is designed with destination="customer-dashboard" and placed with apply-site-part, part "dashboard": once with no screen for the layout (sc-customer-dashboard-navigation with sc-customer-dashboard-nav-link items, sc-customer-dashboard-logo, sc-customer-dashboard-user-menu, and exactly one sc-customer-dashboard-content where the screen renders), then once per screen you redesign. A screen is built from sc-customer-list (one resource, with sc-customer-list-template repeating sc-customer-field and sc-customer-action per item), sc-customer-record (the record the URL opens), sc-customer-saved-items (the overview on "home", the full list on "saved") and the forms (sc-customer-account-form, sc-customer-billing-form, sc-customer-password-form, sc-customer-subscription-*, sc-customer-payment-method-add, sc-customer-login). On a record\'s screen, a list with for-record shows only that record\'s items — the "download" screen lists its files with resource="download_file", one sc-customer-field each for name, size and version and an sc-customer-action "download". These render as plain HTML you style like any other element, unlike the older sc-dashboard-area, and only inside the dashboard. Let sc-customer-dashboard-content and its wrapper fill the column beside the navigation: a max-width without margin-inline:auto leaves a blank strip on wide screens. The default screens carry their own sc-customer-dashboard-breadcrumbs, so leave them out of the layout, or they show twice on every screen you have not redesigned. Read get-content-element for each before using it: the resource and field names are enums.', 'surecart' );

		if ( \SureCart::customerDashboard()->usesBlocks() ) {
			return $how;
		}

		return sprintf(
			/* translators: %s: how to turn the customizable dashboard on. */
			__( 'This store uses the classic customer dashboard, so it cannot be designed yet. Before designing it, %s — then call this again.', 'surecart' ),
			self::turnOnHint()
		) . ' ' . $how;
	}

	/**
	 * How the merchant turns the customizable dashboard on, for every message that needs it first.
	 *
	 * @return string
	 */
	public static function turnOnHint() {
		return sprintf(
			/* translators: 1: setting name, 2: settings URL. */
			__( 'ask the merchant to turn on "%1$s" in SureCart → Settings → Design & Branding (%2$s), or to preview it from "Customize Dashboard" in the admin bar on the dashboard page', 'surecart' ),
			__( 'Customizable Customer Dashboard', 'surecart' ),
			TemplateService::settingsUrl()
		);
	}
}
