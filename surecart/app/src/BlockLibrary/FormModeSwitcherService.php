<?php

declare(strict_types=1);

namespace SureCart\BlockLibrary;

use SureCart\Models\Product;

/**
 * Provide general block-related functionality.
 */
class FormModeSwitcherService {
	/**
	 * Whether the ui has been rendered.
	 *
	 * @var bool
	 */
	protected $rendered = false;

	/**
	 * The mode.
	 *
	 * @var string
	 */
	protected $mode = 'live';

	/**
	 * Whether the menu switches a product's instant checkout rather than a checkout form.
	 *
	 * @var bool
	 */
	protected $buy_link = false;

	/**
	 * The admin-post action that switches an instant checkout's mode.
	 *
	 * @var string
	 */
	const BUY_LINK_ACTION = 'sc_change_buy_link_mode';

	/**
	 * Bootstrap the service.
	 *
	 * @return void
	 */
	public function bootstrap(): void {
		// add the admin bar menu.
		add_action( 'admin_bar_menu', [ $this, 'addAdminBarMenu' ], 99 );
		// add the script to confirm changing the cart.
		add_action( 'wp_after_admin_bar_render', [ $this, 'confirmScript' ] );
		// switch an instant checkout's mode.
		add_action( 'admin_post_' . self::BUY_LINK_ACTION, [ $this, 'changeBuyLinkMode' ] );
	}

	/**
	 * Get the menu title.
	 *
	 * @return string
	 */
	public function getMenuTitle() {
		ob_start(); ?>

		<span style="color: #fff;">
			<?php echo $this->buy_link ? esc_html__( 'Instant Checkout', 'surecart' ) : esc_html__( 'Checkout Form', 'surecart' ); ?>
		</span>
		<span style="color: <?php echo 'live' === $this->mode ? 'var(--sc-color-success-900, #21382a)' : 'var(--sc-color-warning-900, #4d3d11)'; ?>; display: inline-block; background-color: <?php echo 'live' === $this->mode ? 'var(--sc-color-success-400, #49de80)' : 'var(--sc-color-warning-400, #fbbf24)'; ?>; font-size: 10px; line-height: 1; border-radius: 999px; padding: 3px 6px; margin: 0 5px; text-transform: uppercase; font-weight: bold; vertical-align: text-bottom;">
			<?php echo 'live' === $this->mode ? esc_html__( 'Live Mode', 'surecart' ) : esc_html__( 'Test Mode', 'surecart' ); ?>
		</span>

		<?php
		return ob_get_clean();
	}

	/**
	 * Get the menu item.
	 *
	 * @param string $mode The mode.
	 *
	 * @return string
	 */
	public function getMenuItem( $mode = 'live' ) {
		ob_start();
		?>
		<span style="display: flex; justify-content: space-between;">
			<span>
				<span style="color: <?php echo 'live' === $mode ? 'var(--sc-color-success-400, #21382a)' : 'var(--sc-color-warning-400, #4d3d11)'; ?>; font-weight: bold; font-size: 16px; line-height: 1;">• </span>
				<span style="color: <?php echo 'live' === $mode ? 'var(--sc-color-success-100, #49de80)' : 'var(--sc-color-warning-100, #fbbf24)'; ?>;">
				<?php echo 'live' === $mode ? esc_html__( 'Live Mode', 'surecart' ) : esc_html__( 'Test Mode', 'surecart' ); ?>
				</span>
			</span>
			<span>
			<?php echo $this->mode === $mode ? ' ✓' : ''; ?>
			</span>
		</span>
		<?php
		return ob_get_clean();
	}

	/**
	 * Add admin bar menu.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar The admin bar.
	 *
	 * @return void
	 */
	public function addAdminBarMenu( $wp_admin_bar ): void {
		// We don't want to show this in admin area.
		if ( is_admin() ) {
			return;
		}

		// Don't render if its for a checkout persisted in the url.
		if ( ! empty( $_GET['checkout_id'] ) ) {
			return;
		}

		// The post must have a checkout form block.
		if ( ! \SureCart::post()->hasBlock( 'surecart/checkout-form', get_post() ) ) {
			return;
		}

		// The form post.
		$form_post = \SureCart::post()->getFormPost( get_post() );
		if ( empty( $form_post->post_content ) ) {
			return;
		}

		// Get the checkout form block.
		$checkout_form_block = wp_get_first_block( parse_blocks( $form_post->post_content ), 'surecart/form' );
		if ( empty( $checkout_form_block ) ) {
			return;
		}

		// get the mode from the block.
		$this->mode = $checkout_form_block['attrs']['mode'] ?? 'live';

		// build the url to change the mode.
		$url = add_query_arg(
			[
				'sc_checkout_change_mode' => $form_post->ID,
				'sc_checkout_post'        => get_the_ID(),
				'nonce'                   => wp_create_nonce( 'update_checkout_mode' ),
			],
			get_home_url( null, 'surecart/change-checkout-mode' )
		);

		$this->addMenu( $wp_admin_bar, $url );
	}

	/**
	 * Add the switcher for a product's instant checkout, whose mode is the product's buy link setting.
	 *
	 * The buy page passes the product it fetched, so the menu shows the mode the page is rendering.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar The admin bar.
	 * @param Product       $product      The buy page's product.
	 *
	 * @return void
	 */
	public function addBuyLinkMenu( $wp_admin_bar, $product ): void {
		if ( is_admin() || empty( $product->id ) || ! current_user_can( 'edit_sc_products' ) ) {
			return;
		}

		$this->buy_link = true;
		$this->mode     = $product->buyLink()->getMode();

		$url = wp_nonce_url(
			add_query_arg(
				[
					'action'  => self::BUY_LINK_ACTION,
					'product' => $product->id,
				],
				admin_url( 'admin-post.php' )
			),
			self::BUY_LINK_ACTION . '_' . $product->id
		);

		$this->addMenu( $wp_admin_bar, $url );
	}

	/**
	 * Flip a product's instant checkout between test and live mode, then return to its buy page.
	 *
	 * @return void
	 */
	public function changeBuyLinkMode(): void {
		$product_id = isset( $_GET['product'] ) ? sanitize_text_field( wp_unslash( $_GET['product'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified below with the id in the action.

		check_admin_referer( self::BUY_LINK_ACTION . '_' . $product_id );

		if ( ! current_user_can( 'edit_sc_products' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'surecart' ), '', [ 'response' => 403 ] );
		}

		// The id becomes an API path, so only a product id's shape may reach it.
		if ( ! wp_is_uuid( $product_id ) ) {
			wp_die( esc_html__( 'Invalid request.', 'surecart' ), '', [ 'response' => 400 ] );
		}

		// Fresh from the platform: metadata is one bag shared with every buy link setting, and a cached copy would revert them.
		$product = Product::find( $product_id );

		if ( is_wp_error( $product ) || empty( $product->id ) ) {
			wp_die( esc_html__( 'Invalid request.', 'surecart' ) );
		}

		$updated = Product::update(
			[
				'id'       => $product->id,
				'metadata' => array_merge(
					(array) ( $product->metadata ?? [] ),
					[ 'wp_buy_link_test_mode_enabled' => 'test' === $product->buyLink()->getMode() ? 'false' : 'true' ]
				),
			]
		);

		if ( is_wp_error( $updated ) ) {
			wp_die( esc_html( $updated->get_error_message() ) );
		}

		// The buy page is derived from the product, never from the request, so this cannot redirect off-site.
		wp_safe_redirect( $product->buyLink()->url() );
		exit;
	}

	/**
	 * Add the switcher menu: the current mode, and the other mode linking to the switch.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar The admin bar.
	 * @param string        $url          The url that switches the mode.
	 *
	 * @return void
	 */
	protected function addMenu( $wp_admin_bar, $url ): void {
		// add the top level menu item.
		$wp_admin_bar->add_menu(
			[
				'id'    => 'sc_change_checkout_mode',
				'title' => $this->getMenuTitle(),
			]
		);

		// add the live mode menu item.
		$wp_admin_bar->add_menu(
			[
				'parent' => 'sc_change_checkout_mode',
				'id'     => 'sc_live_mode',
				'title'  => $this->getMenuItem( 'live' ),
				'href'   => 'live' === $this->mode ? '#' : $url,
			]
		);

		// add the test mode menu item.
		$wp_admin_bar->add_menu(
			[
				'parent' => 'sc_change_checkout_mode',
				'id'     => 'sc_test_mode',
				'title'  => $this->getMenuItem( 'test' ),
				'href'   => 'test' === $this->mode ? '#' : $url,
			],
		);

		// Mark as rendered.
		$this->rendered = true;
	}

	/**
	 * Confirm script.
	 *
	 * @return void
	 */
	public function confirmScript() {
		if ( ! $this->rendered ) {
			return;
		}

		$mode = 'test' === $this->mode ? esc_html__( 'live mode', 'surecart' ) : esc_html__( 'test mode', 'surecart' );

		$message = $this->buy_link
			// translators: 1: live mode or test mode, 2: live mode or test mode.
			? sprintf( esc_html__( "Are you sure you want to change this product's instant checkout to %1\$s? \n\nThis will change it to %2\$s for EVERYONE who opens its buy link.", 'surecart' ), $mode, $mode )
			// translators: %s: live mode or test mode.
			: sprintf( esc_html__( "Are you sure you want to change this form to %1\$s? \n\nThis will change the form to %2\$s for EVERYONE, and %3\$s cart contents will be used - your cart contents may not transfer.", 'surecart' ), $mode, $mode, $mode );
		?>

		<script>
			// IIFE so top-level declarations don't collide with other classic scripts.
			(function() {
				const items = document.querySelectorAll('#wp-admin-bar-sc_change_checkout_mode a:not([href="#"])');
				(items || []).forEach(item => {
					item.addEventListener('click', function(e) {
						if (!confirm('<?php echo esc_js( $message ); ?>')) {
							e.preventDefault();
						}
					})
				});
			})();
		</script>

			<?php
	}

	/**
	 * Get checkout form post.
	 *
	 * @return object|null
	 */
	public function getCheckoutFormPost() {
		$post = get_post();

		if ( ! $post ) {
			return null;
		}

		return \SureCart::post()->getFormPostFromBlock( $post );
	}

	/**
	 * Get block from post.
	 *
	 * @param \WP_Post $checkout_form_post The checkout form post.
	 *
	 * @return array|null
	 */
	public function getBlockFromPost( $checkout_form_post ) {
		if ( ! $checkout_form_post ) {
			return null;
		}

		$checkout_form_inner_block = parse_blocks( $checkout_form_post->post_content );

		// Find the surecart/form block.
		return wp_get_first_block( $checkout_form_inner_block, 'surecart/form' );
	}
}
