<?php

namespace SureCart\Integrations\WPML;

/**
 * Reroutes `surecart_get_{post_type}_post` matches to the original-language post
 * so webhook sync never overwrites a translated duplicate (sc_id is copied).
 *
 * Currently only `sc_product` goes through PostSyncService — extend
 * $guarded_post_types when another CPT gains a sync path.
 */
class SyncTranslationGuard {
	/**
	 * Post types whose PostSyncService callers should be guarded.
	 *
	 * @var string[]
	 */
	protected $guarded_post_types = array(
		'sc_product',
	);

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
	 * Bootstrap the filters.
	 *
	 * @return void
	 */
	public function bootstrap() {
		foreach ( $this->guarded_post_types as $post_type ) {
			add_filter(
				"surecart_get_{$post_type}_post",
				function ( $post, $model_id, $service ) use ( $post_type ) {
					return $this->forceOriginalLanguage( $post, $model_id, $service, $post_type );
				},
				10,
				3
			);
		}
	}

	/**
	 * Reroute a matched post to its original-language counterpart.
	 *
	 * @param \WP_Post|null $post      The post resolved by PostSyncService.
	 * @param string        $model_id  The SureCart model id.
	 * @param object        $service   Calling service (unused; part of filter signature).
	 * @param string        $post_type Post type being guarded.
	 * @return \WP_Post|null
	 */
	public function forceOriginalLanguage( $post, $model_id, $service, $post_type = 'sc_product' ) {
		if ( ! ( $post instanceof \WP_Post ) ) {
			return $post;
		}

		$original_id = $this->language->originalId( $post->ID, $post_type );
		if ( $original_id === (int) $post->ID ) {
			return $post;
		}

		$original = get_post( $original_id );
		return ( $original instanceof \WP_Post ) ? $original : $post;
	}
}
