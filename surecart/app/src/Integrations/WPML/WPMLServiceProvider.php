<?php

namespace SureCart\Integrations\WPML;

use SureCartCore\ServiceProviders\ServiceProviderInterface;

/**
 * Wires the WPML integration into the container.
 *
 * The integration is a no-op when WPML is not present, so it is always
 * registered regardless of plugin activation state.
 */
class WPMLServiceProvider implements ServiceProviderInterface {
	/**
	 * Register all dependencies in the IoC container.
	 *
	 * @param \Pimple\Container $container Service container.
	 * @return void
	 */
	public function register( $container ) {
		$container['surecart.wpml.language'] = function () {
			return new Language();
		};

		$container['surecart.wpml.product_translation_source'] = function ( $c ) {
			return new ProductTranslationSource( $c['surecart.wpml.language'] );
		};

		$container['surecart.integrations.wpml'] = function ( $c ) {
			return new WPMLIntegrationService(
				new ElementRegistrar(),
				new SyncTranslationGuard( $c['surecart.wpml.language'] ),
				new ProductContextTranslator( $c['surecart.wpml.product_translation_source'] ),
				new CartLineItemTranslator( $c['surecart.wpml.product_translation_source'] ),
				new OriginalProductMeta( $c['surecart.wpml.language'] )
			);
		};
	}

	/**
	 * Bootstrap the integration.
	 *
	 * @param \Pimple\Container $container Service Container.
	 * @return void
	 */
	public function bootstrap( $container ) {
		$container['surecart.integrations.wpml']->bootstrap();
	}
}
