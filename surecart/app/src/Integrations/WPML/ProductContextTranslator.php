<?php

namespace SureCart\Integrations\WPML;

/**
 * Patches the `surecart/product` block context with the current language's product fields.
 */
class ProductContextTranslator {
	/**
	 * Translated product source.
	 *
	 * @var ProductTranslationSource
	 */
	protected $source;

	/**
	 * Constructor.
	 *
	 * @param ProductTranslationSource $source Translated product source.
	 */
	public function __construct( ProductTranslationSource $source ) {
		$this->source = $source;
	}

	/**
	 * Bootstrap the filter.
	 *
	 * @return void
	 */
	public function bootstrap() {
		add_filter( 'render_block_context', array( $this, 'translateProductContext' ), 20, 1 );
	}

	/**
	 * Swap the product in context for a translated clone.
	 *
	 * @param array $context The block context.
	 * @return array
	 */
	public function translateProductContext( $context ) {
		$product = $context['surecart/product'] ?? null;
		if ( ! is_object( $product ) || empty( $product->id ) ) {
			return $context;
		}

		$fields = $this->source->getFields( $product->id );
		if ( ! $fields ) {
			return $context;
		}

		$context['surecart/product'] = $this->applyTranslation( $product, $fields );
		return $context;
	}

	/**
	 * Apply translated fields to a clone, so other blocks sharing the model aren't affected.
	 *
	 * @param object $product Original product model.
	 * @param array  $fields  Translated fields.
	 * @return object
	 */
	protected function applyTranslation( $product, array $fields ) {
		$clone = clone $product;
		foreach ( $fields as $key => $value ) {
			$clone->$key = $value;
		}
		return $clone;
	}
}
