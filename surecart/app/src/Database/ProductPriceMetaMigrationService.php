<?php

namespace SureCart\Database;

use SureCart\Models\ApiToken;

/**
 * Re-syncs products once so their price meta uses whole currency units.
 *
 * Older syncs stored the fallback price in cents and treated a $0 lowest price
 * as missing, which skews the price filter and its slider range.
 */
class ProductPriceMetaMigrationService extends VersionMigration {
	/**
	 * The key for the migration.
	 *
	 * @var string
	 */
	protected $migration_key = 'surecart_product_price_meta_migration';

	/**
	 * Only until it has run once, and never on admin-ajax.
	 *
	 * @return bool
	 */
	public function shouldMigrate(): bool {
		// admin_init also fires on the sync's own admin-ajax loopbacks, which would restart the sync.
		if ( wp_doing_ajax() ) {
			return false;
		}

		return '0.0.0' === $this->getLastMigrationVersion();
	}

	/**
	 * Run the migration.
	 *
	 * @return void
	 */
	public function run(): void {
		// Nothing synced yet, or a sync already running, writes the new meta anyway.
		if ( ! ApiToken::get() || empty( wp_count_posts( 'sc_product' )->publish ) || \SureCart::sync()->products()->isActive() ) {
			return;
		}

		if ( is_wp_error( \SureCart::sync()->products()->dispatch() ) ) {
			$this->failed = true;
		}
	}
}
