<?php

namespace SureCart\WordPress\Assets;

/**
 * Handles the component theme.
 */
class StylesService {
	/**
	 * Holds the service container
	 *
	 * @var \Pimple\Container
	 */
	protected $container;

	/**
	 * Make sure we change the script loader tag for esm loading.
	 *
	 * @param  \Pimple\Container $container Service Container.
	 */
	public function __construct( $container ) {
		$this->container = $container;
	}

	/**
	 * Register the default theme.
	 *
	 * @return void
	 */
	public function register() {
		$css_path = trailingslashit( $this->container[ SURECART_CONFIG_KEY ]['app_core']['path'] ) . 'dist/components/surecart/surecart.css';
		wp_register_style(
			'surecart-themes-default',
			trailingslashit( \SureCart::core()->assets()->getUrl() ) . 'dist/components/surecart/surecart.css',
			array(),
			file_exists( $css_path ) ? filemtime( $css_path ) : \SureCart::plugin()->version(),
		);

		$style = $this->getThemeStyle();

		wp_add_inline_style( 'surecart-themes-default', $style );

		// blocks-next.
		wp_add_inline_style( 'surecart-theme-base', $style );
	}

	/**
	 * Build the theme inline style (cloak + merchant brand color custom properties).
	 *
	 * @return string
	 */
	public function getThemeStyle(): string {
		$brand   = \SureCart::account()->brand;
		$color   = preg_replace( '/[^a-fA-F0-9]/', '', \SureCart::theme()->brandColor() );
		$heading = preg_replace( '/[^a-fA-F0-9]/', '', $brand->heading ?? '000' );

		$cloak = plugin_dir_path( SURECART_PLUGIN_FILE ) . 'dist/blocks/cloak.css';
		$style = file_exists( $cloak ) ? file_get_contents( $cloak ) : '';

		$style .= ':root {';
		$style .= '--sc-color-primary-500: #' . $color . ';';
		$style .= '--sc-focus-ring-color-primary: #' . $color . ';';
		$style .= '--sc-input-border-color-focus: #' . $color . ';';
		$style .= '--sc-color-gray-900: #' . $heading . ';';
		$style .= '--sc-color-primary-text: #' . \SureCart::utility()->color()->calculateForegroundColor( $color ) . ';';
		$style .= '--wp--preset--color--surecart: #' . $color . ';';
		$style .= '}';

		return $style;
	}

	/**
	 * Attach the theme inline style (brand colors) to a registered style handle.
	 *
	 * @param string $handle The registered style handle to attach to.
	 *
	 * @return void
	 */
	public function addThemeInlineStyle( $handle ) {
		wp_add_inline_style( $handle, $this->getThemeStyle() );
	}

	/**
	 * Enqueue the front styles.
	 *
	 * @return void
	 */
	public function enqueueFront() {
		// make sure it is registered.
		$this->register();
		// enqueue it.
		wp_enqueue_style( 'surecart-themes-default' );
	}

	/**
	 * Enqueue the editor styles.
	 *
	 * @return void
	 */
	public function enqueueEditor() {
		// make sure it is registered.
		$this->register();
		// enqueue it.
		wp_enqueue_style( 'surecart-themes-default' );
	}

	/**
	 * Point SureCart's accent tokens at the user's WordPress admin color scheme.
	 *
	 * @param string $handle The handle to add the styles to.
	 *
	 * @return void
	 */
	public function addInlineAdminColors( $handle ) {
		ob_start();
		?>
		/* Core owns --wp-admin-theme-color and declares it per scheme on
			body.admin-color-*, so we only alias it, and on body: on the html
			element the alias would resolve before the scheme applies.
			Fallbacks are core's pre-7.0 button colors for screens that load
			no scheme variables. */
		body {
			--sc-color-primary-500: var(--wp-admin-theme-color, #2271b1);
			--sc-color-primary-600: var(--wp-admin-theme-color-darker-10, #135e96);
			--sc-color-primary-700: var(--wp-admin-theme-color-darker-20, #0a4b78);
			--sc-focus-ring-color-primary: var(--wp-admin-theme-color, #2271b1);
			--sc-input-border-color-focus: var(--wp-admin-theme-color, #2271b1);
			--sc-color-primary-text: #fff;

			/* design-tokens.css pins these to #3858e9 on :root (case: gutenberg is enabled.) */
			--wpds-color-background-interactive-brand-strong: var(--sc-color-primary-500);
			--wpds-color-background-interactive-brand-strong-active: var(--sc-color-primary-600);
			--wpds-color-background-interactive-brand-weak-active: color-mix(in srgb, var(--sc-color-primary-500) 12%, #fff);
			--wpds-color-background-thumb-brand: var(--sc-color-primary-500);
			--wpds-color-background-thumb-brand-active: var(--sc-color-primary-600);
			--wpds-color-background-surface-brand: color-mix(in srgb, var(--sc-color-primary-500) 8%, #fff);
			--wpds-color-foreground-interactive-brand: var(--sc-color-primary-500);
			--wpds-color-foreground-interactive-brand-active: var(--sc-color-primary-700);
			--wpds-color-stroke-interactive-brand: var(--sc-color-primary-500);
			--wpds-color-stroke-interactive-brand-active: var(--sc-color-primary-600);
			--wpds-color-stroke-surface-brand: color-mix(in srgb, var(--sc-color-primary-500) 35%, #fff);
			--wpds-color-stroke-surface-brand-strong: var(--sc-color-primary-500);
			--wpds-color-stroke-focus: var(--sc-focus-ring-color-primary);
		}
		<?php

		wp_add_inline_style(
			$handle,
			ob_get_clean()
		);
	}

	/**
	 * Add inline brand styles to theme.
	 *
	 * @param string $handle The handle to add the styles to.
	 *
	 * @return void
	 */
	public function addInlineBrandColors( $handle ) {
		ob_start();
		?>
		/* Scoped to the brand-styled screens (dashboard, learn, settings,
			onboarding) via a body class the unified shell can toggle on
			client-side swaps — unscoped, the remap leaks brand colors into
			the neutral list screens sharing the document. */
		body.sc-brand-ui {
			--sc-color-primary-500: var(--sc-color-brand-primary);
			--sc-color-primary-600: color-mix(in srgb, var(--sc-color-brand-primary) 90%, #000);
			--sc-color-primary-700: color-mix(in srgb, var(--sc-color-brand-primary) 75%, #000);
			/* @wordpress/components paint selected/active states from these;
				--wp-admin-theme-color stays the user's scheme (focus rings). */
			--wp-components-color-accent: var(--sc-color-brand-primary);
			--wp-components-color-accent-darker-10: var(--sc-color-primary-600);
			--wp-components-color-accent-darker-20: var(--sc-color-primary-700);
			--sc-focus-ring-color-primary: var(--sc-color-brand-primary);
			--sc-input-border-color-focus: var(--sc-color-brand-primary);
			--sc-color-gray-900: var(--sc-color-brand-heading);
			--sc-color-gray-800: var(--sc-color-brand-text);
			--sc-tab-active-color: var(--sc-color-brand-primary);
			--sc-tab-active-background: transparent;
			--sc-tag-default-background-color: var(--sc-color-brand-main-background);
			--sc-tag-default-border-color: var(--sc-color-brand-stroke);
			--sc-tag-default-color: var(--sc-color-brand-body);
			--sc-stacked-list-row-hover-color: var(--sc-color-brand-main-background);
			--sc-color-primary-text: white;
		}

		body.sc-brand-ui sc-tab:not([active]):not(:hover) sc-icon {
			color: var(--sc-color-gray-500);
		}
		body.sc-brand-ui sc-tab::part(base) {
			font-weight: 400;
		}
		<?php

		wp_add_inline_style(
			$handle,
			ob_get_clean()
		);
	}
}
