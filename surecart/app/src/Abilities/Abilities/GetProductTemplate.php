<?php

namespace SureCart\Abilities\Abilities;

use SureCart\AIBuilder\ProductTemplateService;
use SureCart\Abilities\Concerns\DescribesContentWorkflow;

/**
 * Report what currently renders the product page.
 */
class GetProductTemplate extends AbstractAbility {
	use DescribesContentWorkflow;

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/get-product-template';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Get Product Template', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Report what renders this store\'s product page, or with page "instant-checkout" its instant checkout (buy link) page: whether the theme uses a block template or a template part, which one is in use, whether it is still SureCart\'s default, and what one product overrides it with.', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_annotations(): array {
		return array(
			'readonly'    => true,
			'destructive' => false,
			'idempotent'  => true,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_instructions(): string {
		return 'Call this before apply-product-template, and use it to ask the merchant the one question that matters: should this design apply to EVERY product, or to one? Never assume. Replacing the global template changes every product page on the store at once, which is rarely what someone means when they show you a design for a product. Read `theme` too — it tells you whether you are editing a block template or a template part, which is not a detail you get to choose; the active theme decides it. `global_source` of `plugin-file` means the store is still on SureCart\'s default and nothing has been customised yet, so a global change is a bigger step than it sounds. If `drawn_by` is `elementor`, an Elementor product template draws the product pages and wins over any template written here: tell the merchant that before building anything, and that the design only shows once that Elementor template stops applying to products.

For a product\'s checkout page pass `page: "instant-checkout"`. This is the buy link page that checks out one product, not the store\'s cart checkout — that one is still sc-checkout-form, embedded whole. If `drawn_by` is `classic-checkout`, the store renders its static checkout instead of any template: tell the merchant to turn on "Customizable Instant Checkout" in SureCart → Settings → Design & Branding before you build, because nothing designed here would show and no preview link can be made. `product.buy_link_enabled` false means shoppers get a 404 on that product\'s buy link until the merchant enables it on the product.' . $this->content_workflow();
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
				'product' => array(
					'type'        => 'string',
					'description' => __( 'Optional. A product name, SureCart id or WordPress post id, to also report that product\'s own template.', 'surecart' ),
				),
				'page'    => array(
					'type'        => 'string',
					'enum'        => array( 'product', 'instant-checkout' ),
					'default'     => 'product',
					'description' => __( 'Which page: the product page, or the product\'s instant checkout (buy link) page.', 'surecart' ),
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_output_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'success'         => array( 'type' => 'boolean' ),
				'page'            => array( 'type' => 'string' ),
				'theme'           => array( 'type' => 'string' ),
				'edits'           => array( 'type' => 'string' ),
				'global_slug'     => array( 'type' => 'string' ),
				'global_source'   => array( 'type' => 'string' ),
				'global_document' => array( 'type' => 'string' ),
				'drawn_by'        => array( 'type' => 'string' ),
				'product'         => array( 'type' => 'object' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The input data.
	 */
	public function execute( array $input ) {
		$described = ProductTemplateService::forPage( (string) ( $input['page'] ?? '' ) )->describe( (string) ( $input['product'] ?? '' ) );

		if ( is_wp_error( $described ) ) {
			return $described;
		}

		return $this->success( $described );
	}
}
