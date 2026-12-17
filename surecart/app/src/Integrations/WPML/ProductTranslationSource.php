<?php

namespace SureCart\Integrations\WPML;

/**
 * Single source of translated product fields for the current language.
 *
 * Today the fields come from WPML's translated `sc_product` post. When the platform
 * returns localized product data, switch this class to prefer the API — both
 * translators read through it, so nothing else needs to change.
 */
class ProductTranslationSource {
	/**
	 * Language service.
	 *
	 * @var Language
	 */
	protected $language;

	/**
	 * Translated fields keyed by "{sc_id}:{lang}".
	 *
	 * @var array<string, array|null>
	 */
	protected $cache = array();

	/**
	 * Constructor.
	 *
	 * @param Language $language Language service.
	 */
	public function __construct( Language $language ) {
		$this->language = $language;
	}

	/**
	 * Translated fields for a SureCart product, or null when nothing should change.
	 *
	 * @param string $sc_id SureCart product id.
	 * @return array|null Non-empty subset of name, description, slug, page_title, meta_description.
	 */
	public function getFields( $sc_id ) {
		if ( empty( $sc_id ) || ! $this->language->isTranslating() ) {
			return null;
		}

		$lang      = $this->language->current();
		$cache_key = $sc_id . ':' . $lang;
		if ( ! array_key_exists( $cache_key, $this->cache ) ) {
			$this->cache[ $cache_key ] = $this->lookup( $sc_id, $lang );
		}

		return $this->cache[ $cache_key ];
	}

	/**
	 * Read translated fields from the WPML translation of the product's post.
	 *
	 * @param string $sc_id SureCart product id.
	 * @param string $lang  Language code.
	 * @return array|null
	 */
	protected function lookup( $sc_id, $lang ) {
		$post = $this->findBackingPost( $sc_id );
		if ( ! $post ) {
			return null;
		}

		// sc_id meta is copied to every translation, so the match may be any language.
		$original_id   = $this->language->originalId( $post->ID, 'sc_product' );
		$translated_id = $this->language->translatedId( $original_id, 'sc_product', $lang );
		if ( ! $translated_id || $translated_id === $original_id ) {
			return null;
		}

		$translated = get_post( $translated_id );
		if ( ! $translated instanceof \WP_Post ) {
			return null;
		}

		$fields = array_filter(
			array(
				'name'             => $translated->post_title,
				'description'      => $translated->post_excerpt,
				'slug'             => $translated->post_name,
				'page_title'       => get_post_meta( $translated->ID, 'page_title', true ),
				'meta_description' => get_post_meta( $translated->ID, 'meta_description', true ),
			)
		);

		return $fields ? $fields : null;
	}

	/**
	 * Find any `sc_product` post carrying this SureCart id.
	 *
	 * @param string $sc_id SureCart product id.
	 * @return \WP_Post|null
	 */
	protected function findBackingPost( $sc_id ) {
		// suppress_filters keeps WPML from hiding posts outside the current language.
		$posts = get_posts(
			array(
				'post_type'        => 'sc_product',
				'posts_per_page'   => 1,
				'post_status'      => 'any',
				'suppress_filters' => true,
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => 'sc_id',
						'value' => $sc_id,
					),
				),
			)
		);

		return $posts ? $posts[0] : null;
	}
}
