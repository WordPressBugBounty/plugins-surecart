<?php

namespace SureCart\Abilities\Abilities;

use SureCart\AIBuilder\SitePartService;
use SureCart\Abilities\Concerns\DescribesContentWorkflow;
use SureCart\CustomerDashboard\Router;

/**
 * Put an AI Content Builder document in a site-wide part: header, footer, collection page, cart
 * or the customer dashboard.
 */
class ApplySitePart extends AbstractAbility {
	use DescribesContentWorkflow;

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/apply-site-part';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Apply Site Part', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Render a SureCart AI Content Builder document as the site header or footer on every page (block themes only), as the page every product collection renders with, as the slide-out cart, or as the customizable customer dashboard\'s layout or one of its screens.', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_annotations(): array {
		return array(
			'readonly'    => false,
			'destructive' => true,
			'idempotent'  => true,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_instructions(): string {
		return 'Store the document with apply-content first, then pass the same document_id here. The part references the document, so later apply-content calls update the header or footer everywhere. This replaces the header or footer on EVERY page, so it takes two calls. Call it without `confirm` and nothing is written: you get `applied: false` and `replaces`, what would be lost. Tell the merchant that, with a link to the document on its own page, and wait for a yes; only then call again with `confirm: true`. Never set `confirm` on the turn you were asked to build it. Write a header or footer as a <header> or <footer> with the logo, navigation links and, for a header, sc-cart-menu-icon-button — not as a full page. A classic theme draws its own header and footer and this returns classic_theme: tell the merchant to change them in the theme\'s Customizer instead. `part: "collection"` is the page every collection (/collections/<slug>/) renders with, on any theme: write it as a page body, with sc-collection-title and sc-collection-description for the viewed collection\'s own name and description, and an sc-product-list with no collection attribute — on a collection page the list shows that collection\'s products by itself. `part: "cart"` is the slide-out cart drawer every add-to-cart opens, on any theme: build the whole document inside one sc-slide-out-cart (the drawer itself), with sc-cart-close-button, sc-slide-out-cart-line-items holding the per-item elements (sc-cart-line-item-image, -title, -amount, -quantity, -remove), sc-slide-out-cart-items-subtotal and sc-slide-out-cart-items-submit; a document without the drawer is refused. To see it, open the cart on any page after adding a product. `part: "dashboard"` designs the customizable customer dashboard, on any theme, and only while it is on (or the merchant previews it): otherwise this returns customer_dashboard_off — tell the merchant to turn on "Customizable Customer Dashboard" in SureCart → Settings → Design & Branding, or preview it from the admin bar on the dashboard page, and do not design it until they have. Store every dashboard document with destination "customer-dashboard", and build it from the sc-customer-* elements (get-content-vocabulary scope "customer-dashboard"). With no `screen` the document is the layout around every screen: navigation, logo, user menu and exactly one sc-customer-dashboard-content, where the current screen renders. With `screen` (e.g. "home", "orders", "subscription", "login") it is that one screen, and must not contain sc-customer-dashboard-content. Screens you do not design keep their default. "login" is shown to signed-out visitors on its own, without the layout. The result\'s `url` opens the screen, and `live` says whether customers see it yet.' . $this->content_workflow();
	}

	/**
	 * {@inheritDoc}
	 */
	public function check_permission(): bool {
		return current_user_can( 'edit_theme_options' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_input_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'document_id' => array(
					'type'        => 'string',
					'description' => __( 'The document stored with apply-content.', 'surecart' ),
				),
				'part'        => array(
					'type'        => 'string',
					'enum'        => SitePartService::PARTS,
					'description' => __( 'Which part of every page the document becomes.', 'surecart' ),
				),
				'screen'      => array(
					'type'        => 'string',
					'enum'        => array_merge( array( '' ), Router::screens() ),
					'description' => __( 'Only for part "dashboard": the screen this document becomes. Leave it out for the layout around every screen.', 'surecart' ),
				),
				'confirm'     => array(
					'type'        => 'boolean',
					'description' => __( 'True writes the part. Omit it first to learn what would be replaced.', 'surecart' ),
				),
			),
			'required'   => array( 'document_id', 'part' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_output_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'success'     => array( 'type' => 'boolean' ),
				'applied'     => array( 'type' => 'boolean' ),
				'replaces'    => array( 'type' => 'string' ),
				'document_id' => array( 'type' => 'string' ),
				'part'        => array( 'type' => 'string' ),
				'theme'       => array( 'type' => 'string' ),
				'revert'      => array( 'type' => 'string' ),
				'screen'      => array( 'type' => 'string' ),
				'url'         => array( 'type' => 'string' ),
				'live'        => array( 'type' => 'boolean' ),
				'note'        => array( 'type' => 'string' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The input data.
	 */
	public function execute( array $input ) {
		$result = ( new SitePartService() )->apply(
			(string) ( $input['document_id'] ?? '' ),
			(string) ( $input['part'] ?? '' ),
			! empty( $input['confirm'] ),
			(string) ( $input['screen'] ?? '' )
		);

		return is_wp_error( $result ) ? $result : $this->success( $result );
	}
}
