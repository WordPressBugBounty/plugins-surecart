<?php

namespace SureCart\CustomerDashboard;

use SureCart\Support\Blocks\TemplateUtilityService;
use SureCart\WordPress\Admin\Menus\AdminToolbarService;

/**
 * Swaps the classic dashboard page for the block canvas when the block dashboard is on.
 *
 * The classic page template, its blocks and its CSS are left untouched; this only takes over
 * at `template_include`, so turning the setting off restores the classic page as it was.
 */
class TemplateService {
	/**
	 * The block dashboard's blocks.
	 *
	 * @var string[]
	 */
	const BLOCKS = [
		'surecart/customer-account-form',
		'surecart/customer-action',
		'surecart/customer-billing-form',
		'surecart/customer-dashboard-breadcrumbs',
		'surecart/customer-dashboard-content',
		'surecart/customer-dashboard-logo',
		'surecart/customer-dashboard-nav-link',
		'surecart/customer-dashboard-navigation',
		'surecart/customer-dashboard-user-menu',
		'surecart/customer-field',
		'surecart/customer-list',
		'surecart/customer-list-template',
		'surecart/customer-login',
		'surecart/customer-password-form',
		'surecart/customer-password-nag',
		'surecart/customer-payment-method-add',
		'surecart/customer-record',
		'surecart/customer-subscription-cancel',
		'surecart/customer-subscription-change',
		'surecart/customer-subscription-payment',
		'surecart/customer-subscription-switch',
	];

	/**
	 * Whether a screen part is rendering.
	 *
	 * @var bool
	 */
	protected $rendering_screen = false;

	/**
	 * Bootstrap hooks.
	 *
	 * @return void
	 */
	public function bootstrap() {
		// After TemplatesService::fixFSEDashboardTemplate (10), which forces the classic template.
		add_filter( 'template_include', [ $this, 'includeTemplate' ], 11 );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueueStyles' ], 20 );
		add_action( 'enqueue_block_editor_assets', [ $this, 'editorData' ] );
		add_filter( 'get_block_templates', [ $this, 'hideWhileClassic' ], 11, 3 );
		add_filter( 'register_block_type_args', [ $this, 'hideBlocksWhileClassic' ], 10, 2 );
		add_action( 'admin_bar_menu', [ $this, 'adminBarMenu' ], 99 );
		add_action( 'enqueue_block_editor_assets', [ $this, 'pageEditorNotice' ] );
		add_action( 'wp_footer', [ $this, 'turnOnDialog' ] );
	}

	/**
	 * Confirm before an admin turns the block dashboard on for every customer, from the preview or the classic dashboard.
	 * The admin bar link opens it; without JS the link falls back to the setting.
	 *
	 * @return void
	 */
	public function turnOnDialog() {
		$dashboard = \SureCart::customerDashboard();
		if ( $dashboard->isOn() || ! $dashboard->isDashboardPage() || ! is_admin_bar_showing() || ! current_user_can( 'manage_options' ) || get_option( 'surecart_admin_toolbar_disabled', false ) ) {
			return;
		}

		wp_enqueue_style( 'surecart-button' );
		wp_enqueue_style( 'surecart-button-reset' );
		wp_enqueue_style( 'surecart-spinner' );
		\SureCart::render(
			'customer-dashboard/turn-on-dialog',
			[
				'turn_on_url' => $dashboard->turnOnUrl(),
				'preview_url' => $dashboard->isPreviewing() ? '' : $dashboard->previewUrl(),
			]
		);
	}

	/**
	 * Replace the admin bar's "Edit Page" (the page content doesn't render) with a SureCart menu
	 * to the templates this screen uses, like the product page's "Edit Product" menu.
	 *
	 * @param \WP_Admin_Bar $admin_bar Admin bar.
	 *
	 * @return void
	 */
	public function adminBarMenu( $admin_bar ) {
		if ( ! $this->isActive() ) {
			$this->introduceInAdminBar( $admin_bar );
			return;
		}
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}

		$dashboard = \SureCart::customerDashboard();
		$screen    = $dashboard->router()->screen();
		$labels    = Router::labels();
		$admin_bar->remove_node( 'edit' );

		// Toolbar menu turned off in settings: add a single link instead.
		if ( get_option( 'surecart_admin_toolbar_disabled', false ) ) {
			$admin_bar->add_node(
				[
					'id'    => 'edit',
					'title' => __( 'Edit Dashboard Template', 'surecart' ),
					'href'  => $dashboard->editUrl( $screen ? Router::slug( $screen ) : '' ),
				]
			);
			return;
		}

		AdminToolbarService::printToolbarIconStyle();

		$admin_bar->add_node(
			[
				'id'    => 'surecart-toolbar',
				'title' => $dashboard->isPreviewing() ? __( 'Edit Dashboard (Preview)', 'surecart' ) : __( 'Edit Dashboard', 'surecart' ),
				'href'  => $dashboard->editUrl( $screen ? Router::slug( $screen ) : '' ),
			]
		);

		if ( $dashboard->isPreviewing() ) {
			$this->previewNodes( $admin_bar, 'surecart-toolbar' );
		}

		if ( $screen ) {
			$admin_bar->add_node(
				[
					'id'     => 'surecart-dashboard-screen',
					'parent' => 'surecart-toolbar',
					/* translators: %s: dashboard screen, e.g. "Orders". */
					'title'  => sprintf( __( '%s Template', 'surecart' ), $labels[ $screen ] ?? '' ),
					'href'   => $dashboard->editUrl( Router::slug( $screen ) ),
				]
			);
		}

		$admin_bar->add_node(
			[
				'id'     => 'surecart-dashboard-layout',
				'parent' => 'surecart-toolbar',
				'title'  => __( 'Layout & Navigation', 'surecart' ),
				'href'   => $dashboard->editUrl(),
			]
		);

		$admin_bar->add_group(
			[
				'id'     => 'surecart-dashboard-more',
				'parent' => 'surecart-toolbar',
				'meta'   => [ 'class' => 'ab-sub-secondary' ],
			]
		);

		$admin_bar->add_node(
			[
				'id'     => 'surecart-dashboard-templates',
				'parent' => 'surecart-dashboard-more',
				'title'  => __( 'All Dashboard Templates', 'surecart' ),
				'href'   => admin_url( 'site-editor.php?postType=wp_template_part&categoryId=uncategorized' ),
			]
		);

		// Every screen in a flyout, even ones an admin can't see while signed in (like Sign In).
		foreach ( array_diff_key( $labels, [ '' => '' ] ) as $template_screen => $label ) {
			$admin_bar->add_node(
				[
					'id'     => 'surecart-dashboard-template-' . $template_screen,
					'parent' => 'surecart-dashboard-templates',
					'title'  => esc_html( $label ),
					'href'   => $dashboard->editUrl( Router::slug( $template_screen ) ),
				]
			);
		}

		if ( current_user_can( 'manage_sc_shop_settings' ) ) {
			$admin_bar->add_node(
				[
					'id'     => 'surecart-dashboard-settings',
					'parent' => 'surecart-dashboard-more',
					'title'  => __( 'Dashboard Settings', 'surecart' ),
					'href'   => self::settingsUrl(),
				]
			);
		}
	}

	/**
	 * On the classic dashboard, show admins the customizable dashboard exists and let them try it.
	 *
	 * @param \WP_Admin_Bar $admin_bar Admin bar.
	 *
	 * @return void
	 */
	protected function introduceInAdminBar( $admin_bar ) {
		$dashboard = \SureCart::customerDashboard();
		if ( ! $dashboard->isDashboardPage() || ! current_user_can( 'manage_options' ) || get_option( 'surecart_admin_toolbar_disabled', false ) ) {
			return;
		}

		AdminToolbarService::printToolbarIconStyle();
		?>
		<style>
			#wp-admin-bar-surecart-toolbar .sc-ab-new {
				margin-inline-start: 6px;
				padding: 0 6px;
				border-radius: 9px;
				background: #2271b1;
				color: #fff;
				font-size: 10px;
				line-height: 18px;
				text-transform: uppercase;
			}
		</style>
		<?php

		$admin_bar->add_node(
			[
				'id'    => 'surecart-toolbar',
				'title' => esc_html__( 'Customize Dashboard', 'surecart' ) . '<span class="sc-ab-new">' . esc_html__( 'New', 'surecart' ) . '</span>',
				'href'  => $dashboard->previewUrl(),
				'meta'  => [ 'title' => __( 'Design every screen of the customer dashboard with blocks.', 'surecart' ) ],
			]
		);
		$admin_bar->add_node(
			[
				'id'     => 'surecart-dashboard-preview',
				'parent' => 'surecart-toolbar',
				'title'  => __( 'Preview Customizable Dashboard', 'surecart' ),
				'href'   => $dashboard->previewUrl(),
				'meta'   => [ 'title' => __( 'Only you see it; customers keep this dashboard.', 'surecart' ) ],
			]
		);
		$admin_bar->add_node(
			[
				'id'     => 'surecart-dashboard-turn-on',
				'parent' => 'surecart-toolbar',
				'title'  => __( 'Turn On for Customers', 'surecart' ),
				'href'   => self::settingsUrl(),
			]
		);
	}

	/**
	 * Preview controls: turn it on for customers, or go back to the classic dashboard.
	 *
	 * @param \WP_Admin_Bar $admin_bar Admin bar.
	 * @param string        $parent    Parent node id.
	 *
	 * @return void
	 */
	protected function previewNodes( $admin_bar, string $parent ) {
		$admin_bar->add_group(
			[
				'id'     => 'surecart-dashboard-preview-group',
				'parent' => $parent,
			]
		);
		$admin_bar->add_node(
			[
				'id'     => 'surecart-dashboard-turn-on',
				'parent' => 'surecart-dashboard-preview-group',
				'title'  => __( 'Turn On for Customers', 'surecart' ),
				'href'   => self::settingsUrl(),
				'meta'   => [ 'title' => __( 'This preview is only visible to you.', 'surecart' ) ],
			]
		);
		$admin_bar->add_node(
			[
				'id'     => 'surecart-dashboard-exit-preview',
				'parent' => 'surecart-dashboard-preview-group',
				'title'  => __( 'Exit Preview', 'surecart' ),
				'href'   => \SureCart::customerDashboard()->previewUrl( false ),
			]
		);
	}

	/**
	 * The dashboard setting, scrolled into view.
	 *
	 * @return string
	 */
	public static function settingsUrl(): string {
		return admin_url( 'admin.php?page=sc-settings&tab=brand#customer-dashboard' );
	}

	/**
	 * Tell editors of the dashboard page that its content is replaced by the block templates.
	 *
	 * @return void
	 */
	public function pageEditorNotice() {
		$post      = get_post();
		$dashboard = \SureCart::customerDashboard();
		if ( ! $post || CustomerDashboardService::PAGE_TEMPLATE !== get_page_template_slug( $post ) ) {
			return;
		}

		if ( $dashboard->isOn() ) {
			$this->editorNotice(
				'warning',
				__( 'The customizable customer dashboard is on, so this page shows the dashboard template instead of the content below. Turn it off in SureCart settings to use this content again.', 'surecart' ),
				[ __( 'Edit Dashboard Template', 'surecart' ) => $dashboard->editUrl() ],
				false
			);
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$this->editorNotice(
			'info',
			$dashboard->isPreviewing()
				? __( 'You are previewing the customizable customer dashboard; customers still see this page. Turn it on when you are ready.', 'surecart' )
				: __( 'New: design every screen of your customer dashboard with blocks — layout, navigation, orders, plans and more. Preview it first; customers keep this page until you turn it on.', 'surecart' ),
			$dashboard->isPreviewing()
				? [
					__( 'Edit Dashboard Template', 'surecart' ) => $dashboard->editUrl(),
					__( 'Turn On for Customers', 'surecart' ) => self::settingsUrl(),
				]
				: [
					__( 'Preview Customizable Dashboard', 'surecart' ) => $dashboard->previewUrl(),
					__( 'Turn On in Settings', 'surecart' ) => self::settingsUrl(),
				],
			true
		);
	}

	/**
	 * A block editor notice with link actions.
	 *
	 * @param string $type        `info` or `warning`.
	 * @param string $message     Message.
	 * @param array  $actions     Label => URL.
	 * @param bool   $dismissible Whether it can be dismissed.
	 *
	 * @return void
	 */
	protected function editorNotice( string $type, string $message, array $actions, bool $dismissible ) {
		$actions = array_map( fn( $label, $url ) => [ 'label' => $label, 'url' => $url ], array_keys( $actions ), $actions );

		wp_add_inline_script(
			'wp-blocks',
			sprintf(
				'wp.domReady(function(){wp.data.dispatch("core/notices").createNotice(%s,%s,{id:"sc-customer-dashboard-blocks",isDismissible:%s,actions:%s});});',
				wp_json_encode( $type ),
				wp_json_encode( $message ),
				$dismissible ? 'true' : 'false',
				wp_json_encode( $actions )
			)
		);
	}

	/**
	 * Keep the dashboard blocks out of the inserter while the classic dashboard is on.
	 *
	 * @param array  $args       Block type arguments.
	 * @param string $block_type Block name.
	 *
	 * @return array
	 */
	public function hideBlocksWhileClassic( $args, $block_type ) {
		if ( in_array( $block_type, self::BLOCKS, true ) && ! \SureCart::customerDashboard()->usesBlocks() ) {
			$args['supports']             = $args['supports'] ?? [];
			$args['supports']['inserter'] = false;
		}
		return $args;
	}

	/**
	 * Keep the dashboard parts out of the Site Editor while the classic dashboard is on.
	 *
	 * @param \WP_Block_Template[] $templates     Templates.
	 * @param array                $query         Query.
	 * @param string               $template_type wp_template or wp_template_part.
	 *
	 * @return \WP_Block_Template[]
	 */
	public function hideWhileClassic( $templates, $query, $template_type ) {
		if ( 'wp_template_part' !== $template_type || \SureCart::customerDashboard()->usesBlocks() ) {
			return $templates;
		}

		$slugs = Router::slugs();
		return array_values( array_filter( (array) $templates, fn( $template ) => ! in_array( $template->slug ?? '', $slugs, true ) ) );
	}

	/**
	 * Whether this request renders the block dashboard.
	 *
	 * @return bool
	 */
	public function isActive(): bool {
		$dashboard = \SureCart::customerDashboard();
		return $dashboard->isDashboardPage() && $dashboard->usesBlocks();
	}

	/**
	 * Use the block canvas for the dashboard page.
	 *
	 * @param string $template Template path.
	 *
	 * @return string
	 */
	public function includeTemplate( $template ) {
		if ( ! $this->isActive() ) {
			return $template;
		}
		return plugin_dir_path( SURECART_PLUGIN_FILE ) . 'templates/pages/template-surecart-dashboard-blocks.php';
	}

	/**
	 * Drop the classic dashboard and Stencil theme CSS; add the brand tokens the blocks read.
	 *
	 * @return void
	 */
	public function enqueueStyles() {
		if ( ! $this->isActive() ) {
			return;
		}

		wp_dequeue_style( 'surecart-templates-customer-dashboard' );
		wp_dequeue_style( 'surecart-themes-default' );

		if ( wp_style_is( 'surecart-theme-base', 'registered' ) ) {
			\SureCart::assets()->addBlockThemeInlineStyle();
		}
	}

	/**
	 * Field and action labels for the block editor.
	 *
	 * @return void
	 */
	public function editorData() {
		if ( ! \SureCart::customerDashboard()->usesBlocks() ) {
			return;
		}

		wp_add_inline_script(
			'wp-blocks',
			'window.scCustomerDashboard = ' . wp_json_encode(
				[
					'resources' => \SureCart::customerDashboard()->resources()->editorConfig(),
					'screens'   => array_combine( array_map( [ Router::class, 'slug' ], array_keys( Router::labels() ) ), array_values( Router::labels() ) ),
				]
			) . ';',
			'before'
		);
	}

	/**
	 * A dashboard template part's block markup.
	 *
	 * @param string $slug Template part slug.
	 *
	 * @return string
	 */
	public function content( string $slug ): string {
		$part = get_block_template( TemplateUtilityService::PLUGIN_SLUG . '//' . $slug, 'wp_template_part' );
		return (string) ( $part->content ?? '' );
	}

	/**
	 * A screen part, rendered. Empty when re-entered: a part that holds the content block
	 * would otherwise render itself until memory runs out.
	 *
	 * @param string $slug Template part slug.
	 *
	 * @return string
	 */
	public function renderScreen( string $slug ): string {
		if ( $this->rendering_screen ) {
			_doing_it_wrong( __METHOD__, esc_html__( 'The Customer Dashboard Content block belongs in the dashboard layout, not inside a screen.', 'surecart' ), '5.0.0' );
			return '';
		}

		$this->rendering_screen = true;
		try {
			return do_blocks( $this->content( $slug ) );
		} finally {
			$this->rendering_screen = false;
		}
	}

	/**
	 * Fire the classic template's hook, so snippets that print after <body> keep working.
	 *
	 * @return void
	 */
	public function bodyOpen() {
		do_action( 'surecart_template_dashboard_body_open' );
	}

	/**
	 * Print the dashboard page.
	 *
	 * @return void
	 */
	public function render() {
		// Personal data: keep page caches and CDNs from storing it. Headers must go out before render.
		if ( is_user_logged_in() && ! headers_sent() ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			nocache_headers();
		}

		add_action( 'wp_body_open', [ $this, 'bodyOpen' ], 11 );

		\SureCart::render(
			'web/product-canvas',
			[ 'content' => $this->content( $this->renderedSlugs()[0] ?? Router::slug() ) ]
		);
	}

	/**
	 * The template parts this request renders, outermost first: the layout and its screen, or
	 * the sign-in screen on its own for a signed-out visitor.
	 *
	 * @return string[]
	 */
	public function renderedSlugs(): array {
		if ( $this->showsSignIn() ) {
			return [ Router::slug( 'login' ) ];
		}

		$screen = \SureCart::customerDashboard()->router()->screen();
		return array_values( array_filter( [ Router::slug(), $screen ? Router::slug( $screen ) : '' ] ) );
	}

	/**
	 * Whether this request shows the sign-in screen, on its own and with its form.
	 *
	 * @return bool
	 */
	public function showsSignIn(): bool {
		/**
		 * Filter whether the dashboard shows its sign-in screen, as it does to a signed-out visitor.
		 *
		 * @param bool $show True for a signed-out visitor.
		 */
		return (bool) apply_filters( 'surecart/customer_dashboard/show_sign_in', ! is_user_logged_in() );
	}
}
