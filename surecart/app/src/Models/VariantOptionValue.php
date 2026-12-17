<?php
namespace SureCart\Models;

use SureCart\Models\DatabaseModel;

/**
 * The integration model.
 */
class VariantOptionValue extends DatabaseModel {
	/**
	 * The integrations table name.
	 *
	 * @var string
	 */
	protected $table_name = 'surecart_variant_option_values';

	/**
	 * The object name
	 *
	 * @var string
	 */
	protected $object_name = 'variant_option_values';

	/**
	 * Fillable items.
	 *
	 * @var array
	 */
	protected $fillable = [ 'id', 'value', 'name', 'post_id', 'product_id', 'account_id', 'updated_at', 'created_at' ];

	/**
	 * Object cache group whose `last_changed` moves whenever the table's rows do.
	 *
	 * @var string
	 */
	const CACHE_GROUP = 'surecart_variant_options';

	/**
	 * Invalidate cached names and counts after the table's rows change.
	 *
	 * @return void
	 */
	protected function flushCache() {
		wp_cache_set_last_changed( self::CACHE_GROUP );
	}

	/**
	 * Read a storefront query through the object cache.
	 *
	 * Keyed on posts and terms too: publishing a product or moving it between
	 * collections changes the result without touching this table. Without a
	 * persistent object cache this lasts one request, like WP_Query's own cache.
	 *
	 * @param string   $key      What is being cached, including its inputs.
	 * @param callable $callback Runs the query on a miss.
	 *
	 * @return mixed
	 */
	protected function remember( $key, callable $callback ) {
		$key = md5(
			$key
			. wp_cache_get_last_changed( self::CACHE_GROUP )
			. wp_cache_get_last_changed( 'posts' )
			. wp_cache_get_last_changed( 'terms' )
		);

		$found  = false;
		$cached = wp_cache_get( $key, self::CACHE_GROUP, false, $found );
		if ( $found ) {
			return $cached;
		}

		$value = $callback();
		wp_cache_set( $key, $value, self::CACHE_GROUP );

		return $value;
	}

	/**
	 * Create a new model
	 *
	 * @param array $attributes Attributes to create.
	 *
	 * @return $this|false
	 */
	protected function create( $attributes = [] ) {
		$attributes['account_id'] = \SureCart::account()->id;
		return parent::create( $attributes );
	}

	/**
	 * Update a model
	 *
	 * @param array $attributes Attributes to create.
	 *
	 * @return $this|false
	 */
	protected function update( $attributes = [] ) {
		$attributes['account_id'] = \SureCart::account()->id;
		return parent::update( $attributes );
	}

	/**
	 * Every option name and value on the store's published products.
	 *
	 * @param int $limit Maximum name/value pairs to read.
	 *
	 * @return object[] Rows of { name, value }.
	 */
	protected function publishedPairs( $limit = 2000 ) {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table and join are internal.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT v.name, v.value FROM {$this->prefixedTable()} v {$this->publishedJoin()}
				WHERE v.account_id = %s
				GROUP BY v.name, v.value
				ORDER BY v.name, v.value
				LIMIT %d",
				$this->accountId(),
				absint( $limit )
			)
		);
		// phpcs:enable

		return (array) $rows;
	}

	/**
	 * Every option name on the store's published products.
	 *
	 * @return string[]
	 */
	protected function publishedNames() {
		return $this->remember(
			'names:' . $this->accountId(),
			function () {
				global $wpdb;

				// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table and join are internal.
				$names = $wpdb->get_col(
					$wpdb->prepare(
						"SELECT DISTINCT v.name FROM {$this->prefixedTable()} v {$this->publishedJoin()} WHERE v.account_id = %s",
						$this->accountId()
					)
				);
				// phpcs:enable

				return array_map( 'strval', (array) $names );
			}
		);
	}

	/**
	 * Which of the given values published products offer for an option, in their stored spelling.
	 *
	 * @param string[] $names  The option name(s) sharing one handle.
	 * @param string[] $values Candidate values, e.g. from a URL.
	 *
	 * @return string[]
	 */
	protected function existingValues( array $names, array $values ) {
		global $wpdb;

		$names  = $this->strings( $names );
		$values = $this->strings( $values );
		if ( empty( $names ) || empty( $values ) ) {
			return [];
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table, join and placeholders are internal, everything else is prepared.
		$found = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT v.value FROM {$this->prefixedTable()} v {$this->publishedJoin()}
				WHERE v.account_id = %s AND v.name IN ({$this->placeholders( $names )}) AND v.value IN ({$this->placeholders( $values )})",
				array_merge( [ $this->accountId() ], $names, $values )
			)
		);
		// phpcs:enable

		return array_map( 'strval', (array) $found );
	}

	/**
	 * How many products in a scope offer each option value, for every option at once.
	 *
	 * @param string $scope_sql A `SELECT ID` posts query, built by WP_Query, with no LIMIT.
	 *
	 * @return object[] Rows of { name, value, total }.
	 */
	protected function countsByOption( $scope_sql ) {
		$scope_sql = trim( (string) $scope_sql );
		if ( '' === $scope_sql ) {
			return [];
		}

		return $this->remember(
			'counts:' . $this->accountId() . ':' . $scope_sql,
			function () use ( $scope_sql ) {
				global $wpdb;

				// The scope is WP_Query's already-prepared SQL. It stays out of prepare(),
				// which would re-escape the `%` in a search's LIKE.
				// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- see above; the table name is internal.
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT name, value, COUNT(DISTINCT post_id) AS total FROM {$this->prefixedTable()} WHERE account_id = %s",
						$this->accountId()
					) . " AND post_id IN ({$scope_sql}) GROUP BY name, value"
				);
				// phpcs:enable

				return (array) $rows;
			}
		);
	}

	/**
	 * The table name with its prefix.
	 *
	 * @return string
	 */
	protected function prefixedTable() {
		global $wpdb;
		return $wpdb->prefix . $this->table_name;
	}

	/**
	 * Restricts rows aliased `v` to published products, so drafts never reach the storefront.
	 *
	 * @return string
	 */
	protected function publishedJoin() {
		global $wpdb;
		return "INNER JOIN {$wpdb->posts} p ON p.ID = v.post_id AND p.post_type = 'sc_product' AND p.post_status = 'publish'";
	}

	/**
	 * The connected store's id, for scoping rows.
	 *
	 * @return string
	 */
	protected function accountId() {
		return (string) ( \SureCart::account()->id ?? '' );
	}

	/**
	 * Non-empty strings from a list.
	 *
	 * @param array $values The values.
	 *
	 * @return string[]
	 */
	protected function strings( array $values ) {
		return array_values( array_filter( array_map( 'strval', array_filter( $values, 'is_scalar' ) ), 'strlen' ) );
	}

	/**
	 * `%s` placeholders for an IN list.
	 *
	 * @param array $values The values.
	 *
	 * @return string
	 */
	protected function placeholders( array $values ) {
		return implode( ', ', array_fill( 0, count( $values ), '%s' ) );
	}
}
