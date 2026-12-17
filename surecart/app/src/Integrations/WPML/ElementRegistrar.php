<?php

namespace SureCart\Integrations\WPML;

/**
 * Runtime backup for wpml-config.xml — forces SureCart CPTs/taxonomies
 * translatable even if WPML queries early or the config cache is stale.
 */
class ElementRegistrar {
	/** @var string[] Keep in sync with wpml-config.xml. */
	protected $translatable_post_types = array(
		'sc_product',
		'sc_upsell',
		'sc_form',
		'sc_cart',
		'wp_template_part',
		'wp_template',
	);

	/** @var string[] Keep in sync with wpml-config.xml. */
	protected $translatable_taxonomies = array(
		'sc_collection',
	);

	/**
	 * @return void
	 */
	public function bootstrap() {
		// Defensive belt for wpml-config.xml — WPML internal filters (since 4.x), degrade no-op if removed.
		add_filter( 'get_translatable_documents', array( $this, 'registerTranslatableTypes' ), 10, 1 );
		add_filter( 'pre_wpml_is_translated_post_type', array( $this, 'markPostTypeTranslatable' ), 10, 2 );
		add_filter( 'pre_wpml_is_translated_taxonomy', array( $this, 'markTaxonomyTranslatable' ), 10, 2 );
	}

	/**
	 * Ensure SureCart CPTs appear in WPML's translatable-documents list.
	 *
	 * @param array $types WPML's current translatable documents map.
	 * @return array
	 */
	public function registerTranslatableTypes( $types ) {
		foreach ( $this->translatable_post_types as $slug ) {
			if ( empty( $types[ $slug ] ) ) {
				$post_type_object = get_post_type_object( $slug );
				if ( $post_type_object ) {
					$types[ $slug ] = $post_type_object;
				}
			}
		}
		return $types;
	}

	/**
	 * Short-circuit WPML's "is this post type translatable?" check.
	 *
	 * @param mixed  $default   Default value (null when no opinion).
	 * @param string $post_type Post type slug being queried.
	 * @return bool|mixed
	 */
	public function markPostTypeTranslatable( $default, $post_type ) {
		return in_array( $post_type, $this->translatable_post_types, true ) ? true : $default;
	}

	/**
	 * Short-circuit WPML's "is this taxonomy translatable?" check.
	 *
	 * @param mixed  $default  Default value (null when no opinion).
	 * @param string $taxonomy Taxonomy slug being queried.
	 * @return bool|mixed
	 */
	public function markTaxonomyTranslatable( $default, $taxonomy ) {
		return in_array( $taxonomy, $this->translatable_taxonomies, true ) ? true : $default;
	}
}
