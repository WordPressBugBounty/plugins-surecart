<?php

namespace SureCart\CustomerDashboard;

use SureCart\CustomerDashboard\Resources\ResourceRegistry;
use SureCartCore\ServiceProviders\ServiceProviderInterface;

/**
 * Provides the block customer dashboard.
 */
class CustomerDashboardServiceProvider implements ServiceProviderInterface {
	/**
	 * Register all dependencies in the IoC container.
	 *
	 * @param \Pimple\Container $container Service container.
	 * @return void
	 */
	public function register( $container ) {
		$container['surecart.customer_dashboard'] = function () {
			return new CustomerDashboardService( new Router(), new ResourceRegistry(), new ItemScope(), new TemplateService() );
		};

		$app = $container[ SURECART_APPLICATION_KEY ];
		$app->alias( 'customerDashboard', 'surecart.customer_dashboard' );
	}

	/**
	 * Bootstrap any services if needed.
	 *
	 * @param \Pimple\Container $container Service container.
	 * @return void
	 */
	public function bootstrap( $container ) {
		$container['surecart.customer_dashboard']->templates()->bootstrap();
		add_action( 'template_redirect', [ $container['surecart.customer_dashboard'], 'handlePreviewRequest' ] );
		// Saving the setting ends every admin's preview, so nobody stays stuck in an old one.
		$end_previews = fn() => delete_metadata( 'user', 0, CustomerDashboardService::PREVIEW_META, '', true );
		add_action( 'add_option_surecart_customer_dashboard_design', $end_previews );
		add_action( 'update_option_surecart_customer_dashboard_design', $end_previews );
	}
}
