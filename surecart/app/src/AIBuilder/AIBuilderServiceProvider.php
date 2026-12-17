<?php

namespace SureCart\AIBuilder;

use SureCartCore\ServiceProviders\ServiceProviderInterface;

/**
 * Service provider for the SureCart AI Content Builder.
 *
 * Every dynamic element compiles to an existing registered block; nothing here renders SureCart markup itself.
 *
 * @see ContentVocabulary
 * @see ContentCompiler
 */
class AIBuilderServiceProvider implements ServiceProviderInterface {
	/**
	 * Register all dependencies in the IoC container.
	 *
	 * @param \Pimple\Container $container Service container.
	 *
	 * @return void
	 */
	public function register( $container ) {
		$container['surecart.ai_builder.vocabulary'] = function () {
			return new ContentVocabulary();
		};

		$container['surecart.ai_builder.preview'] = function ( $c ) {
			return new ContentPreview( new ContentCompiler( $c['surecart.ai_builder.vocabulary'] ) );
		};

		$container['surecart.ai_builder.content'] = function ( $c ) {
			$vocabulary = $c['surecart.ai_builder.vocabulary'];

			return new ContentService(
				new ContentCompiler( $vocabulary ),
				new ContentStructure( $vocabulary ),
				$vocabulary,
				$c['surecart.ai_builder.preview']
			);
		};

		$container['surecart.ai_builder.live'] = function ( $c ) {
			return new LiveEditService( $c['surecart.ai_builder.content'] );
		};

		$container['surecart.ai_builder.block'] = function ( $c ) {
			return new ContentBlockService( $c['surecart.ai_builder.content'], $c['surecart.ai_builder.live'] );
		};

		$container['surecart.ai_builder.rest'] = function ( $c ) {
			return new ContentRestController( $c['surecart.ai_builder.content'] );
		};
	}

	/**
	 * Bootstrap the service.
	 *
	 * @param \Pimple\Container $container Service container.
	 *
	 * @return void
	 */
	public function bootstrap( $container ) {
		$container['surecart.ai_builder.preview']->bootstrap();
		$container['surecart.ai_builder.block']->bootstrap();
		$container['surecart.ai_builder.live']->bootstrap();
		$container['surecart.ai_builder.rest']->bootstrap();
	}
}
