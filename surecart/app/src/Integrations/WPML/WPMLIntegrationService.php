<?php

namespace SureCart\Integrations\WPML;

/**
 * Boots the WPML sub-services when WPML is active.
 */
class WPMLIntegrationService {
	/**
	 * Sub-services, each exposing bootstrap().
	 *
	 * @var array
	 */
	protected $services;

	/**
	 * Constructor.
	 *
	 * @param ElementRegistrar         $element_registrar         Registers translatable types.
	 * @param SyncTranslationGuard     $sync_guard                Keeps webhook sync on original posts.
	 * @param ProductContextTranslator $context_translator        Translates product block context.
	 * @param CartLineItemTranslator   $cart_line_item_translator Translates checkout line items.
	 * @param OriginalProductMeta      $original_product_meta     Reads product meta from the original post.
	 */
	public function __construct(
		ElementRegistrar $element_registrar,
		SyncTranslationGuard $sync_guard,
		ProductContextTranslator $context_translator,
		CartLineItemTranslator $cart_line_item_translator,
		OriginalProductMeta $original_product_meta
	) {
		$this->services = array( $element_registrar, $sync_guard, $context_translator, $cart_line_item_translator, $original_product_meta );
	}

	/**
	 * Bootstrap all sub-services.
	 *
	 * @return void
	 */
	public function bootstrap() {
		if ( ! $this->isActive() ) {
			return;
		}

		foreach ( $this->services as $service ) {
			$service->bootstrap();
		}
	}

	/**
	 * Whether WPML is active. Uses the constant — we boot before `wpml_loaded`.
	 *
	 * @return bool
	 */
	public function isActive() {
		return defined( 'ICL_SITEPRESS_VERSION' );
	}
}
