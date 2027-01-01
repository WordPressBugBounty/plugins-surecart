<?php

namespace SureCartBlocks\Blocks\Dashboard\DashboardPage;

use SureCartBlocks\Blocks\Dashboard\DashboardPage;

/**
 * Checkout block
 */
class Block extends DashboardPage {
	/**
	 * Individual block controllers.
	 *
	 * @var array
	 */
	protected $blocks = [
		'subscription'   => \SureCartBlocks\Controllers\SubscriptionController::class,
		'payment_method' => \SureCartBlocks\Controllers\PaymentMethodController::class,
		'charge'         => \SureCartBlocks\Controllers\ChargeController::class,
		'order'          => \SureCartBlocks\Controllers\OrderController::class,
		'user'           => \SureCartBlocks\Controllers\UserController::class,
		'customer'       => \SureCartBlocks\Controllers\CustomerController::class,
		'download'       => \SureCartBlocks\Controllers\DownloadController::class,
		'invoice'        => \SureCartBlocks\Controllers\InvoiceController::class,
		'license'        => \SureCartBlocks\Controllers\LicenseController::class,
		'saved_item'     => \SureCartBlocks\Controllers\SavedItemController::class,
	];

	/**
	 * Whether a wrapper has already rendered the login form or the screen the URL asks for.
	 *
	 * A class property so the customer dashboard area block, which inherits render(), shares it.
	 *
	 * @var bool
	 */
	private static $rendered_url_screen = false;

	/**
	 * Render the screen the URL asks for, in only the first wrapper on a page.
	 *
	 * Every wrapper reads the same URL, so without this each one renders the same
	 * login form or detail screen (several Stripe forms on one page never load).
	 * Later wrappers leave a slot, in case the first one turns out to be hidden.
	 *
	 * @param callable $render Returns the screen's markup.
	 *
	 * @return string
	 */
	private function renderUrlScreenOnce( $render ) {
		if ( self::$rendered_url_screen ) {
			add_action( 'wp_footer', [ self::class, 'printUrlScreenScript' ] );
			return '<div class="sc-url-screen-slot"></div>';
		}

		self::$rendered_url_screen = true;
		return '<div class="sc-url-screen">' . $render() . '</div>';
	}

	/**
	 * Move the screen to the first visible wrapper when its own wrapper is hidden.
	 *
	 * Only the browser knows this: page builders hide per-device sections with CSS.
	 *
	 * @return void
	 */
	public static function printUrlScreenScript() {
		wp_print_inline_script_tag(
			"( () => {
				const isVisible = ( el ) => el.getClientRects().length > 0;
				const screen = document.querySelector( '.sc-url-screen' );
				if ( ! screen || isVisible( screen ) ) return;
				const slot = [ ...document.querySelectorAll( '.sc-url-screen-slot' ) ].find( isVisible );
				if ( slot ) slot.replaceWith( screen );
			} )();"
		);
	}

	/**
	 * Send logged-out visitors through render(), so stacked wrappers show one login form.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $content    Post content.
	 *
	 * @return boolean|string
	 */
	protected function middleware( $attributes, $content ) {
		if ( ! is_user_logged_in() ) {
			return $this->render( $attributes, $content );
		}

		return parent::middleware( $attributes, $content );
	}

	/**
	 * Render the block
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $content Post content.
	 *
	 * @return string
	 */
	public function render( $attributes, $content ) {
		if ( ! is_user_logged_in() ) {
			return $this->renderUrlScreenOnce(
				function () {
					return \SureCart::block()->render( 'web/login' );
				}
			);
		}

		// get the current page tab and possible id.
		$tab = $this->getTab();

		// make sure we are on the correct tab.
		if ( ! empty( $tab ) && ! empty( $attributes['name'] ) ) {
			if ( $tab !== $attributes['name'] ) {
				return '';
			}
		}

		$model = isset( $_GET['model'] ) ? sanitize_text_field( wp_unslash( $_GET['model'] ) ) : false;

		/**
		 * Filters content to display before the block.
		 *
		 * @since 1.1.12
		 *
		 * @param string $content Content to display. Default empty.
		 * @param array  $args    Array of login form arguments.
		 */
		$before = apply_filters( 'surecart/dashboard/block/before', '', $attributes, $content );

		/**
		 * Filters content to display after the block.
		 *
		 * @since 1.1.12
		 *
		 * @param string $content Content to display. Default empty.
		 * @param array  $args    Array of login form arguments.
		 */
		$after = apply_filters( 'surecart/dashboard/block/after', '', $attributes, $content );

		// call the correct block controller.
		if ( ! empty( $this->blocks[ $model ] ) && ( 'saved_item' !== $model || \SureCart::saved_items()->enabled() ) ) {
			$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
			$block  = new $this->blocks[ $model ]();

			// The controller's own allowlist decides what is routable.
			if ( $block->canHandle( $action ) ) {
				return $this->renderUrlScreenOnce(
					function () use ( $before, $block, $action, $after ) {
						return $this->passwordNag() . '<sc-spacing class="sc-customer-dashboard" style="--spacing: var(--sc-spacing-xx-large); font-size: 15px;">' . $before . $block->handle( $action ) . $after . '</sc-spacing>';
					}
				);
			}
		}

		return $this->passwordNag() . '<sc-spacing class="sc-customer-dashboard" style="--spacing: var(--sc-spacing-xx-large); font-size: 15px;">' . $before . filter_block_content( $content ) . $after . '</sc-spacing>';
	}

	/**
	 * Render the passowrd nag if needed.
	 *
	 * @return string
	 */
	public function passwordNag() {
		if ( empty( get_user_meta( get_current_user_id(), 'default_password_nag', true ) ) ) {
			return;
		}
		$back = \SureCart::block()->currentUrl( [ 'tab' => $this->getTab() ], array_keys( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		ob_start();
		?>

		<sc-password-nag success-url="<?php echo esc_url( $back ); ?>"></sc-password-nag>

		<?php
		return ob_get_clean();
	}
}
