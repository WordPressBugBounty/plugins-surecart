<?php

namespace SureCart\Integrations\WPML;

/**
 * Thin wrapper over WPML's language API, shared by the WPML sub-services.
 */
class Language {
	/**
	 * Current request language code (e.g. "de"), or null when WPML can't resolve one.
	 *
	 * @return string|null
	 */
	public function current() {
		return $this->resolve( 'wpml_current_language' );
	}

	/**
	 * Site default language code, or null when WPML can't resolve one.
	 *
	 * @return string|null
	 */
	public function default() {
		return $this->resolve( 'wpml_default_language' );
	}

	/**
	 * Whether this request is in a language other than the default one.
	 *
	 * @return bool
	 */
	public function isTranslating() {
		$current = $this->current();
		$default = $this->default();

		return $current && $default && $current !== $default;
	}

	/**
	 * Translation of a post in the given language, or null when none exists.
	 *
	 * @param int    $post_id   Any-language post id.
	 * @param string $post_type Post type slug.
	 * @param string $language  Language code.
	 * @return int|null
	 */
	public function translatedId( $post_id, $post_type, $language ) {
		$id = apply_filters( 'wpml_object_id', (int) $post_id, $post_type, false, $language );
		return $id ? (int) $id : null;
	}

	/**
	 * Default-language counterpart of a post, or the post itself when it has none.
	 *
	 * @param int    $post_id   Any-language post id.
	 * @param string $post_type Post type slug.
	 * @return int
	 */
	public function originalId( $post_id, $post_type ) {
		$default = $this->default();
		if ( ! $default ) {
			return (int) $post_id;
		}

		return $this->translatedId( $post_id, $post_type, $default ) ?? (int) $post_id;
	}

	/**
	 * Read a language code from a WPML filter.
	 *
	 * @param string $filter WPML filter name.
	 * @return string|null
	 */
	private function resolve( $filter ) {
		$lang = apply_filters( $filter, null );
		return is_string( $lang ) && '' !== $lang ? $lang : null;
	}
}
