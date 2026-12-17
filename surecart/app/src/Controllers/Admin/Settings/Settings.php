<?php

namespace SureCart\Controllers\Admin\Settings;

use SureCart\Models\Processor;
use SureCart\Support\Currency;
use SureCart\Support\TimeDate;

/**
 * Settings controller for the client-side routed settings.
 */
class Settings {
	/**
	 * Show the settings page.
	 *
	 * @param \SureCartCore\Requests\RequestInterface $request Request.
	 * @return function
	 */
	public function show( \SureCartCore\Requests\RequestInterface $request ) {
		remove_all_actions( 'admin_notices' );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueueScripts' ] );

		return \SureCart::view( 'admin/settings-page' )->with(
			[
				'breadcrumb' => '',
			]
		);
	}

	/**
	 * Enqueue the scripts and styles for the settings.
	 *
	 * @return void
	 */
	public function enqueueScripts() {
		$handle = 'surecart/scripts/admin/settings';
		$path   = 'admin/settings';
		$deps   = [ 'sc-ui-data', 'wp-data', 'wp-core-data' ];

		wp_enqueue_media();
		wp_enqueue_style( 'wp-components' );
		wp_enqueue_style( 'wp-block-editor' );
		wp_enqueue_style( 'surecart-themes-default' );
		wp_enqueue_script( 'surecart-components' );
		wp_enqueue_script( 'wp-format-library' );
		wp_enqueue_style( 'wp-format-library' );

		// automatically load dependencies and version.
		$asset_file = sc_get_asset_file( plugin_dir_path( SURECART_PLUGIN_FILE ) . "dist/$path.asset.php" );

		wp_enqueue_script(
			$handle,
			trailingslashit( \SureCart::core()->assets()->getUrl() ) . "dist/$path.js",
			array_merge( $asset_file['dependencies'], $deps ),
			$asset_file['version'],
			true
		);

		wp_register_script( 'suretriggers-sdk', 'https://app.ottokit.com/js/v2/embed.js', array(), '1.0.0', false );

		wp_set_script_translations( $handle, 'surecart' );

		wp_localize_script(
			$handle,
			'scData',
			[
				'supported_currencies'            => Currency::list(),
				'locales'                         => Currency::getLocales(),
				'app_url'                         => defined( 'SURECART_APP_URL' ) ? untrailingslashit( SURECART_APP_URL ) : 'https://app.surecart.com',
				'account_id'                      => \SureCart::account()->id,
				'account_slug'                    => \SureCart::account()->slug,
				'locale'                          => str_replace( '_', '-', get_locale() ),
				'api_url'                         => \SureCart::requests()->getBaseUrl(),
				'ajax_url'                        => admin_url( 'admin-ajax.php' ),
				'admin_ajax_url'                  => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
				'plugin_url'                      => \SureCart::core()->assets()->getUrl(),
				'home_url'                        => esc_url_raw( home_url() ),
				'root_url'                        => esc_url_raw( get_rest_url() ),
				'plugin_installer_nonce'          => wp_create_nonce( 'updates' ),
				'currency'                        => \SureCart::account()->currency,
				'time_zones'                      => TimeDate::timezoneOptions(),
				'brand_color'                     => \SureCart::account()->brand->color ?? null,
				'brand_logo_url'                  => \SureCart::account()->brand->logo_url ?? null,
				'plan_name'                       => \SureCart::account()->plan->name ?? '',
				'processors'                      => Processor::get(),
				'is_block_theme'                  => (bool) wp_is_block_theme(),
				'should_load_on_demand_assets'    => (bool) \SureCart::theme()->shouldLoadOnDemandBlockAssets(),
				'claim_url'                       => ! \SureCart::account()->claimed ? \SureCart::routeUrl( 'account.claim' ) : '',
				'is_woocommerce_active'           => class_exists( 'WooCommerce' ),
				'can_import_templates'            => current_user_can( 'manage_options' ),
				'ai_setup'                        => \SureCart::aiConnections()->setup(),
				'telemetry_consent'               => \SureCart::telemetry()->consent(),
				'google_map_api_key'              => \SureCart::googleMaps()->getApiKey(),
				'shop_page_edit_url'              => \SureCart::pages()->getId( 'shop' )
					? admin_url( 'post.php?post=' . \SureCart::pages()->getId( 'shop' ) . '&action=edit' )
					: '',
				'dashboard_page_edit_url'         => \SureCart::pages()->getId( 'dashboard' )
					? admin_url( 'post.php?post=' . \SureCart::pages()->getId( 'dashboard' ) . '&action=edit' )
					: '',
				'show_order_bump_design_toggle' => false !== get_option( 'surecart_order_bump_design' ),
				'telemetry_privacy_url'         => \SureCart\Telemetry\TelemetryService::PRIVACY_URL,
				'admin_color_scheme'            => $this->adminColorScheme(),
				'show_order_bump_design_toggle'   => false !== get_option( 'surecart_order_bump_design' ),
				// What customers get, not an admin's preview.
				'customer_dashboard_design'       => \SureCart::customerDashboard()->isOn() ? 'blocks' : 'classic',
				'customer_dashboard_edit_url'     => \SureCart::customerDashboard()->usesBlocks() ? \SureCart::customerDashboard()->editUrl() : '',
				'customer_dashboard_preview'      => \SureCart::customerDashboard()->isOn() ? '' : \SureCart::customerDashboard()->previewUrl(),
				// Named for the warning case: localized booleans arrive as '1' / '', so a missing or empty
				// value hides the notice instead of showing it by mistake.
				'customer_dashboard_off_template' => ! \SureCart::customerDashboard()->pageUsesTemplate(),
			]
		);

		// Localize data needed by the React sidebar.
		wp_localize_script(
			$handle,
			'scSettingsData',
			[
				'has_api_token'           => (bool) \SureCart\Models\ApiToken::get(),
				'abilities_api_available' => function_exists( 'wp_register_ability_category' ),
				'can_manage_account'      => current_user_can( 'manage_sc_account_settings' ),
			]
		);

		// Localize data for the MCP settings tab (client-side routed).
		wp_localize_script(
			$handle,
			'scMCPData',
			MCPSettings::getLocalizedData()
		);
	}

	/**
	 * The current user's admin color scheme, read-only, for the Branding tab.
	 *
	 * The scheme is a per-user WordPress preference, so we only show it and
	 * link to core's picker rather than editing it from store-wide settings.
	 *
	 * @return array|null Name, swatch colors and picker URL; null when core hides the picker.
	 */
	protected function adminColorScheme() {
		global $_wp_admin_css_colors;

		// Same conditions core uses to render the picker on the profile screen.
		if ( ! has_action( 'admin_color_scheme_picker' ) || count( (array) $_wp_admin_css_colors ) < 2 ) {
			return null;
		}

		// An unset preference renders core's default: Modern on 7.0+, Fresh before.
		$slug   = get_user_option( 'admin_color' );
		$scheme = $_wp_admin_css_colors[ $slug ] ?? $_wp_admin_css_colors['modern'] ?? $_wp_admin_css_colors['fresh'] ?? null;

		if ( ! $scheme ) {
			return null;
		}

		return [
			'name'   => $scheme->name,
			'colors' => array_values( (array) $scheme->colors ),
			'url'    => esc_url_raw( admin_url( 'profile.php#color-picker' ) ),
		];
	}
}
