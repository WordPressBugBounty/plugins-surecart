<?php

namespace SureCart\AIBuilder;

/**
 * The active theme's design tokens, so a document can match the site instead of guessing.
 *
 * Read from Global Settings and Styles, which WordPress also resolves for classic themes (from
 * their theme supports), so the same shape comes back either way.
 */
class SiteDesign {
	/**
	 * Most presets per list; a theme with a long palette would otherwise crowd the response.
	 *
	 * @var int
	 */
	const MAX_PRESETS = 24;

	/**
	 * Everything a document needs to look native to this site.
	 *
	 * @return array
	 */
	public function describe() {
		$theme  = wp_get_theme();
		$styles = $this->chosenStyles();

		$colors = $this->presets( 'color', array( 'color', 'palette' ), 'color' );
		$fonts  = $this->presets( 'font-family', array( 'typography', 'fontFamilies' ), 'fontFamily' );

		$design = array(
			'theme'         => array(
				'name'        => $theme->get( 'Name' ),
				'block_theme' => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme(),
			),
			'store'         => array(
				'mode'        => \SureCart::theme()->mode(),
				'brand_color' => '#' . ltrim( \SureCart::theme()->brandColor(), '#' ),
			),
			'colors'        => $colors,
			'gradients'     => $this->presets( 'gradient', array( 'color', 'gradients' ), 'gradient' ),
			'font_families' => $fonts,
			'font_sizes'    => $this->presets( 'font-size', array( 'typography', 'fontSizes' ), 'size' ),
			'spacing'       => $this->presets( 'spacing', array( 'spacing', 'spacingSizes' ), 'size' ),
			'layout'        => array(
				'content_size' => $this->setting( array( 'layout', 'contentSize' ) ),
				'wide_size'    => $this->setting( array( 'layout', 'wideSize' ) ),
			),
			'styles'        => array(
				'text'              => $this->value( $styles, array( 'color', 'text' ) ),
				'background'        => $this->value( $styles, array( 'color', 'background' ) ),
				'body_font'         => $this->value( $styles, array( 'typography', 'fontFamily' ) ),
				'heading_font'      => $this->value( $styles, array( 'elements', 'heading', 'typography', 'fontFamily' ) ),
				'heading_color'     => $this->value( $styles, array( 'elements', 'heading', 'color', 'text' ) ),
				'link_color'        => $this->value( $styles, array( 'elements', 'link', 'color', 'text' ) ),
				'button_color'      => $this->value( $styles, array( 'elements', 'button', 'color', 'text' ) ),
				'button_background' => $this->value( $styles, array( 'elements', 'button', 'color', 'background' ) ),
				'button_radius'     => $this->value( $styles, array( 'elements', 'button', 'border', 'radius' ) ),
			),
		);

		$design['tokens'] = $this->tokens( $design );

		return $design;
	}

	/**
	 * Suggested values for the document's four identity tokens, built from what the theme sets.
	 *
	 * @param array $design The described design.
	 *
	 * @return array
	 */
	protected function tokens( array $design ) {
		$styles = $design['styles'];
		$body   = $styles['body_font'] ?? null;

		return array(
			'--sc-doc-font-heading' => $styles['heading_font'] ?? $body ?? 'inherit',
			'--sc-doc-font-body'    => $body ?? 'inherit',
			'--sc-doc-accent'       => $styles['button_background'] ?? $styles['link_color'] ?? $this->accentPreset( $design['colors'] ) ?? 'var(--sc-color-primary-500)',
			'--sc-doc-radius'       => is_string( $styles['button_radius'] ?? null ) ? $styles['button_radius'] : '0',
		);
	}

	/**
	 * The palette colour most likely to be the brand accent, when the theme names one.
	 *
	 * @param array $colors The palette.
	 *
	 * @return string|null
	 */
	protected function accentPreset( array $colors ) {
		foreach ( array( 'primary', 'accent', 'accent-1', 'vivid-cyan-blue' ) as $slug ) {
			foreach ( $colors as $color ) {
				if ( $slug === $color['slug'] ) {
					return $color['var'];
				}
			}
		}

		return null;
	}

	/**
	 * One preset list, preferring the merchant's and theme's own over WordPress's defaults.
	 *
	 * @param string $type  The CSS variable segment, e.g. font-size.
	 * @param array  $path  The path in Global Settings.
	 * @param string $field The key holding the value.
	 *
	 * @return array Each with slug, name, value and the var() that reaches it.
	 */
	protected function presets( $type, array $path, $field ) {
		$by_origin = $this->setting( $path );

		if ( ! is_array( $by_origin ) ) {
			return array();
		}

		// Core's defaults only matter when the theme brings nothing of its own.
		$list = array_merge( $by_origin['custom'] ?? array(), $by_origin['theme'] ?? array() );
		if ( empty( $list ) ) {
			$list = $by_origin['default'] ?? array();
		}

		$presets = array();
		foreach ( $list as $preset ) {
			$slug = $preset['slug'] ?? '';

			if ( '' === $slug || isset( $presets[ $slug ] ) || ! isset( $preset[ $field ] ) ) {
				continue;
			}

			$presets[ $slug ] = array(
				'slug'  => $slug,
				'name'  => $preset['name'] ?? $slug,
				'value' => is_scalar( $preset[ $field ] ) ? (string) $preset[ $field ] : '',
				'var'   => 'var(--wp--preset--' . $type . '--' . _wp_to_kebab_case( $slug ) . ')',
			);
		}

		return array_slice( array_values( $presets ), 0, self::MAX_PRESETS );
	}

	/**
	 * Global Styles from the theme and the merchant only. Core's own defaults (a #32373c button,
	 * for one) say nothing about this site, and would outrank the theme's palette as the accent.
	 *
	 * @return array
	 */
	protected function chosenStyles() {
		if ( ! class_exists( '\WP_Theme_JSON_Resolver' ) ) {
			return array();
		}

		// Cloned: the resolver caches this instance, and merge() changes it in place.
		$data = clone \WP_Theme_JSON_Resolver::get_theme_data();
		$data->merge( \WP_Theme_JSON_Resolver::get_user_data() );

		return (array) ( $data->get_raw_data()['styles'] ?? array() );
	}

	/**
	 * A Global Settings value.
	 *
	 * @param array $path The path.
	 *
	 * @return mixed
	 */
	protected function setting( array $path ) {
		return function_exists( 'wp_get_global_settings' ) ? wp_get_global_settings( $path ) : null;
	}

	/**
	 * A Global Styles value, as CSS a document can use directly.
	 *
	 * @param array $styles The styles.
	 * @param array $path   The path.
	 *
	 * @return string|null
	 */
	protected function value( array $styles, array $path ) {
		foreach ( $path as $key ) {
			if ( ! is_array( $styles ) || ! isset( $styles[ $key ] ) ) {
				return null;
			}
			$styles = $styles[ $key ];
		}

		if ( ! is_string( $styles ) || '' === $styles ) {
			return null;
		}

		// Global Styles store preset references as var:preset|color|primary.
		if ( 0 === strpos( $styles, 'var:' ) ) {
			return 'var(--wp--' . str_replace( '|', '--', substr( $styles, 4 ) ) . ')';
		}

		return $styles;
	}
}
