<?php

namespace SureCart\Integrations\WPML;

/**
 * Serves the synced `product` meta of a translated `sc_product` from its original post.
 *
 * The meta holds objects, which WPML cannot copy safely (fatal on PHP 8), so it is
 * `ignore` in wpml-config.xml and only the original post carries it.
 */
class OriginalProductMeta {
	/**
	 * Language service.
	 *
	 * @var Language
	 */
	protected $language;

	/**
	 * Constructor.
	 *
	 * @param Language $language Language service.
	 */
	public function __construct( Language $language ) {
		$this->language = $language;
	}

	/**
	 * Bootstrap the filter.
	 *
	 * @return void
	 */
	public function bootstrap() {
		add_filter( 'get_post_metadata', array( $this, 'readFromOriginal' ), 10, 3 );
	}

	/**
	 * Short-circuit `product` meta reads on a translation with the original post's value.
	 *
	 * @param mixed  $value    Null unless another filter already short-circuited.
	 * @param int    $post_id  Post id being read.
	 * @param string $meta_key Meta key being read.
	 * @return mixed
	 */
	public function readFromOriginal( $value, $post_id, $meta_key ) {
		if ( 'product' !== $meta_key || null !== $value || 'sc_product' !== get_post_type( $post_id ) ) {
			return $value;
		}

		$original_id = $this->language->originalId( $post_id, 'sc_product' );
		if ( $original_id === (int) $post_id ) {
			return $value;
		}

		// Core unwraps the first item for single reads, so always hand back the full list.
		$original = get_post_meta( $original_id, 'product', false );

		return $original ? $original : $value;
	}
}
