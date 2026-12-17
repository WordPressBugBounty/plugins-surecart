<?php

namespace SureCart\Models\Blocks;

use SureCart\BlockLibrary\URLParamService;
use SureCart\Models\VariantOptionValue;

/**
 * The product list block.
 */
class ProductListBlock extends AbstractProductListBlock {
	/**
	 * Queries already run this request, keyed by their resolved query vars.
	 *
	 * One shop page renders the list, template, search and pagination blocks,
	 * and every one of them resolves this same query. Without this each runs
	 * its own SQL_CALC_FOUND_ROWS query, so a single render costs six or more.
	 *
	 * @var \WP_Query[]
	 */
	protected static $query_cache = [];

	/**
	 * Product counts per option handle and value, keyed by the query vars they were counted within.
	 *
	 * Every option filter on a page usually shares one scope, so one count query serves them all.
	 *
	 * @var array<string,array<string,array<string,int>>>
	 */
	protected static $counts_cache = [];

	/**
	 * Variant option filter lists already built this request.
	 *
	 * @var array<string,array[]>
	 */
	protected static $options_cache = [];

	/**
	 * Price bounds of the products a list can reach, keyed by their query vars.
	 *
	 * @var array<string,array|null>
	 */
	protected static $price_bounds_cache = [];

	/**
	 * The meta_query clause name the price filter owns, so it can be lifted out again.
	 *
	 * @var string
	 */
	const PRICE_CLAUSE = 'sc_price';

	/**
	 * Flush the cached queries.
	 *
	 * Needed in tests: the cache is process-static while the DB resets between
	 * tests, so a query cached by one test would be served to the next.
	 *
	 * @return void
	 */
	public static function flushQueryCache() {
		self::$query_cache        = [];
		self::$counts_cache       = [];
		self::$options_cache      = [];
		self::$price_bounds_cache = [];
	}

	/**
	 * Get the query context.
	 *
	 * @return array
	 */
	public function getQueryContext() {
		return $this->block->context['query'] ?? [];
	}

	/**
	 * Build the query
	 *
	 * @param bool $with_filters Whether to apply the shopper's search and filters from the URL.
	 *
	 * @return array The resolved WP_Query vars.
	 */
	public function parse_query( $with_filters = true ) {
		$query = $this->getQueryContext();

		$offset   = absint( $query['offset'] ?? 0 );
		$per_page = $this->block->parsed_block['attrs']['query']['perPage'] ?? $this->block->parsed_block['attrs']['limit'] ?? $query['perPage'] ?? 15;
		$order    = $this->getAllowedUrlArg( 'order', [ 'asc', 'desc' ], ! empty( $query['order'] ) ? $query['order'] : 'desc' );
		$orderby  = $this->getAllowedUrlArg( 'orderby', [ 'date', 'title', 'price' ], ! empty( $query['orderBy'] ) ? $query['orderBy'] : 'date' );
		$page     = $this->url->getCurrentPage();

		// build up the query.
		$query_vars = array_filter(
			array(
				'post_type'           => 'sc_product',
				'post_status'         => 'publish',
				'ignore_sticky_posts' => 1,
				'posts_per_page'      => $per_page,
				'offset'              => ( $per_page * ( $page - 1 ) ) + $offset,
				'paged'               => (int) $this->url->getCurrentPage(),
				'order'               => $order,
				'orderby'             => $orderby,
				's'                   => $with_filters ? sanitize_text_field( $this->url->getArg( 'search' ) ) : '',
			)
		);

		// handle search.
		if ( ! empty( $query['search'] ) && empty( $query_vars['s'] ) ) {
			$query_vars['s'] = sanitize_text_field( $query['search'] );
		}

		$tax_query = array(
			'relation' => 'OR',
		);

		// handle tax query.
		if ( ! empty( $query['taxQuery'] ) ) {
			foreach ( $query['taxQuery'] as $taxonomy => $terms ) {
				if ( is_taxonomy_viewable( $taxonomy ) && ! empty( $terms ) ) {
					$tax_query[] = array(
						'taxonomy'         => sanitize_key( $taxonomy ),
						'terms'            => array_filter( array_map( 'absint', $terms ) ),
						'include_children' => false,
					);
				}
			}
		}

		// put together price query.
		if ( 'price' === $orderby ) {
			$query_vars['meta_key'] = 'min_price_amount';
			$query_vars['orderby']  = 'meta_value_num';
		}

		$collection_id = sanitize_text_field( $this->block->context['surecart/product-list/collection_id'] ?? $this->block->parsed_block['attrs']['collection_id'] ?? '' );

		// handle collection id send from "sc_product_collection" shortcode.
		if ( ! empty( $collection_id ) ) {
			$collection_ids = array_unique( array_map( 'sanitize_text_field', explode( ',', $collection_id ) ) );

			$legacy_collection_ids = get_terms(
				array(
					'taxonomy'   => 'sc_collection',
					'field'      => 'term_id',
					'meta_query' => array(
						array(
							'key'     => 'sc_id',
							'value'   => $collection_ids,
							'compare' => 'IN',
						),
					),
				)
			); // platform collection ids converted to WP taxonomy ids.

			// only get the term_id.
			$legacy_collection_ids = array_map(
				function ( $term ) {
					return $term->term_id;
				},
				$legacy_collection_ids
			);

			$tax_query[] =
				array(
					'taxonomy' => 'sc_collection',
					'field'    => 'term_id',
					'terms'    => array_unique( array_map( 'absint', $legacy_collection_ids ?? array() ) ),
				);
		} elseif ( is_tax() ) {
				$term        = get_queried_object();
				$tax_query[] =
				array(
					'taxonomy' => 'sc_collection',
					'field'    => 'term_id',
					'terms'    => array_unique( array_map( 'absint', [ (int) $term->term_id ] ) ),
				);
		}

		$all_taxonomies = $with_filters ? $this->url->getAllTaxonomyArgs() : [];

		// handle taxonomies query.
		foreach ( $all_taxonomies as $taxonomy => $terms ) {
			$tax_query[] =
				array(
					'taxonomy' => $taxonomy,
					'field'    => 'slug',
					'terms'    => array_unique( array_map( 'strval', $terms ?? array() ) ),
					'operator' => 'IN',
				);
		}

		$query_vars['tax_query'][] = $tax_query;

		$variant_options = $with_filters ? $this->getVariantOptionsQuery() : [];
		if ( ! empty( $variant_options ) ) {
			$query_vars['variant_options'] = $variant_options;
		}

		$price_query = $with_filters ? $this->getPriceQuery() : [];
		if ( ! empty( $price_query ) ) {
			$query_vars['meta_query'][ self::PRICE_CLAUSE ] = $price_query;
		}

		// handle featured.
		if ( 'featured' === ( $this->block->context['surecart/product-list/type'] ?? 'all' ) ) {
			$query_vars['meta_query'][] = [
				'key'     => 'featured',
				'value'   => '1',
				'compare' => '=',
			];
		}

		if ( 'custom' === ( $this->block->context['surecart/product-list/type'] ?? $this->block->parsed_block['attrs']['type'] ?? 'all' ) ) {
			$query = $this->getQueryContext();
			// backward compatibility.

			$ids      = ! empty( $query['include'] ) ? $query['include'] : ( ! empty( $this->block->context['surecart/product-list/ids'] ) ? $this->block->context['surecart/product-list/ids'] : ( ! empty( $this->block->parsed_block['attrs']['ids'] ) ? $this->block->parsed_block['attrs']['ids'] : [] ) );
			$ids      = is_array( $ids ) ? $ids : explode( ',', $ids );
			$post_ids = self::postIds( $ids );

			// An empty post__in is ignored by WP_Query, so ids that match nothing would list the whole catalogue.
			$query_vars['post__in'] = empty( $post_ids ) && ! empty( array_filter( $ids ) ) ? [ 0 ] : $post_ids;

			// order by posts if there is not an order by.
			if ( empty( $query_vars['orderby'] ) ) {
				$query_vars['orderby'] = 'post__in';
			}
		}

		return $query_vars;
	}

	/**
	 * Product post ids for a hand-picked list, which may name products by post id or by SureCart id.
	 *
	 * @param array $ids Post ids and/or SureCart product ids.
	 *
	 * @return int[]
	 */
	public static function postIds( array $ids ): array {
		list( $post_ids, $sc_ids ) = self::splitIds( $ids );

		return array_values( array_unique( array_filter( array_merge( $post_ids, self::postIdsForScIds( $sc_ids ) ) ) ) );
	}

	/**
	 * The ids that name no published product, in three queries however many ids there are.
	 *
	 * @param array $ids Post ids and/or SureCart product ids.
	 *
	 * @return array The unmatched ids, as given.
	 */
	public static function unmatchedIds( array $ids ): array {
		list( $post_ids, $sc_ids ) = self::splitIds( $ids );

		$published = $post_ids
			? get_posts(
				[
					'post_type'      => 'sc_product',
					'post_status'    => 'publish',
					'post__in'       => $post_ids,
					'fields'         => 'ids',
					'posts_per_page' => -1,
				]
			)
			: [];

		$found = self::postIdsForScIds( $sc_ids );
		update_meta_cache( 'post', $found );
		$known_sc_ids = array_map( fn( $post_id ) => (string) get_post_meta( $post_id, 'sc_id', true ), $found );

		return array_values(
			array_filter(
				$ids,
				function ( $id ) use ( $published, $known_sc_ids ) {
					list( $post_id, $sc_id ) = self::splitIds( [ $id ] );
					return $post_id ? ! in_array( $post_id[0], $published, true ) : ( $sc_id && ! in_array( $sc_id[0], $known_sc_ids, true ) );
				}
			)
		);
	}

	/**
	 * Split ids into post ids and SureCart ids.
	 *
	 * A digit-only string is a post id: an attribute typed into a document or a shortcode arrives
	 * as "13", never as 13. SureCart ids are UUIDs, never purely numeric, so the two can't collide.
	 *
	 * @param array $ids Post ids and/or SureCart product ids.
	 *
	 * @return array { int[] post ids, string[] SureCart ids }
	 */
	protected static function splitIds( array $ids ): array {
		$post_ids = [];
		$sc_ids   = [];

		foreach ( $ids as $id ) {
			if ( is_int( $id ) || ( is_string( $id ) && ctype_digit( trim( $id ) ) ) ) {
				$post_ids[] = (int) $id;
			} elseif ( is_string( $id ) && '' !== trim( $id ) ) {
				$sc_ids[] = sanitize_text_field( trim( $id ) );
			}
		}

		return [ $post_ids, $sc_ids ];
	}

	/**
	 * Published product posts synced from these SureCart ids, in one query.
	 *
	 * @param string[] $sc_ids SureCart product ids.
	 *
	 * @return int[]
	 */
	protected static function postIdsForScIds( array $sc_ids ): array {
		if ( empty( $sc_ids ) ) {
			return [];
		}

		return array_map(
			'intval',
			get_posts(
				[
					'post_type'      => 'sc_product',
					'post_status'    => 'publish',
					'fields'         => 'ids',
					'posts_per_page' => -1,
					'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						[
							'key'     => 'sc_id',
							'value'   => $sc_ids,
							'compare' => 'IN',
						],
					],
				]
			)
		);
	}

	/**
	 * Get the terms.
	 *
	 * @return array
	 */
	public function getTermOptions( $taxonomy_slug = 'sc_collection' ) {
		$taxonomy_slug = ! empty( $taxonomy_slug ) ? $taxonomy_slug : 'sc_collection';

		// get non-empty terms.
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy_slug,
				'hide_empty' => true,
			)
		);

		if ( is_wp_error( $terms ) ) {
			return false;
		}

		// we are on a collection page.
		$current_term = get_queried_object();
		if ( is_a( $current_term, \WP_Term::class ) ) {
			return false;
		}

		$url = \SureCart::block()->urlParams( 'products' );

		$options = array_map(
			function ( $term ) use ( $url, $taxonomy_slug ) {
				return [
					'value'   => $term->slug,
					'label'   => $term->name,
					'href'    => $url->hasFilterArg( $taxonomy_slug, $term->slug ) ? $url->removeFilterArg( $taxonomy_slug, $term->slug ) : $url->addFilterArg( $taxonomy_slug, $term->slug ),
					'checked' => $url->hasFilterArg( $taxonomy_slug, $term->slug ),
				];
			},
			$terms ?? []
		);

		// no filter options.
		if ( empty( $options ) ) {
			return false;
		}

		return $options;
	}

	/**
	 * Get the options for a filter block, whichever source it is set to.
	 *
	 * @param string $source         'variant_option', or anything else for a taxonomy.
	 * @param string $taxonomy       The taxonomy slug.
	 * @param string $variant_option The variant option name.
	 *
	 * @return array|false
	 */
	public function getFilterOptions( $source, $taxonomy, $variant_option ) {
		return 'variant_option' === $source
			? $this->getVariantOptionOptions( $variant_option )
			: $this->getTermOptions( $taxonomy );
	}

	/**
	 * An id fragment unique to one filter, shared by its label and its list.
	 *
	 * @param string $source         'variant_option', or anything else for a taxonomy.
	 * @param string $taxonomy       The taxonomy slug.
	 * @param string $variant_option The variant option name.
	 *
	 * @return string
	 */
	public static function filterKey( $source, $taxonomy, $variant_option ) {
		return 'variant_option' === $source
			? 'option-' . \SureCart::variantOptionFilters()->handle( $variant_option )
			: (string) $taxonomy;
	}

	/**
	 * The name assistive tech reads for a filter option, with its product count when shown.
	 *
	 * @param array $option     A filter option.
	 * @param bool  $show_count Whether the count is displayed.
	 *
	 * @return string
	 */
	public static function optionAccessibleName( array $option, $show_count ) {
		if ( ! $show_count || ! isset( $option['count'] ) ) {
			return (string) $option['label'];
		}

		$count = (int) $option['count'];

		/* translators: 1: filter value, e.g. Red. 2: number of products. */
		return sprintf( _n( '%1$s, %2$s product', '%1$s, %2$s products', $count, 'surecart' ), $option['label'], number_format_i18n( $count ) );
	}

	/**
	 * Whether a filter block shows every variant option rather than one.
	 *
	 * A variant option filter with no option picked is the "all options"
	 * default, so a shop page keeps up as the merchant adds options.
	 *
	 * @param array $attributes Filter block attributes.
	 *
	 * @return bool
	 */
	public static function showsAllVariantOptions( array $attributes ) {
		return 'variant_option' === ( $attributes['source'] ?? '' ) && '' === trim( (string) ( $attributes['variantOption'] ?? '' ) );
	}

	/**
	 * One filter per variant option that has values in the current list.
	 *
	 * @return array[] List of { name, options }, ordered by name.
	 */
	public function getVariantOptionFilters() {
		$filters = [];

		foreach ( \SureCart::variantOptionFilters()->namesByHandle() as $names ) {
			$name    = (string) $names[0];
			$options = $this->getVariantOptionOptions( $name );

			if ( ! empty( $options ) ) {
				$filters[] = [
					'name'    => $name,
					'options' => $options,
				];
			}
		}

		usort( $filters, fn( $a, $b ) => strnatcasecmp( $a['name'], $b['name'] ) );

		return $filters;
	}

	/**
	 * Get the filter options for one variant option, e.g. every "Color".
	 *
	 * Values and counts are scoped to what the shopper can reach from here —
	 * the current collection, search and other filters — ignoring this
	 * option's own selection, because values within one option OR together.
	 * Values with no products are left out unless selected, so a shopper can
	 * always uncheck what they picked.
	 *
	 * @param string $name The option name, e.g. "Color".
	 *
	 * @return array[] List of { value, label, href, checked, count }.
	 */
	public function getVariantOptionOptions( $name ) {
		$name = trim( (string) $name );
		if ( '' === $name ) {
			return [];
		}

		$filters    = \SureCart::variantOptionFilters();
		$handle     = $filters->handle( $name );
		$query_vars = $this->parse_query();

		// The checkboxes wrapper and its template ask for the same list.
		$cache_key = md5( (string) wp_json_encode( [ $handle, $this->url->getKey( 'option' ), $query_vars ] ) );
		if ( isset( self::$options_cache[ $cache_key ] ) ) {
			return self::$options_cache[ $cache_key ];
		}

		$counts   = $this->getScopedCounts( $handle, $query_vars )[ $handle ] ?? [];
		$selected = $filters->resolveArgs( $this->url->getAllVariantOptionArgs() )[ $handle ]['values'] ?? [];

		$values = array_slice( $filters->sortValues( array_keys( $counts ) ), 0, URLParamService::MAX_VARIANT_OPTION_VALUES );

		// Selected values with nothing in scope stay so they can be unchecked. Only real ones
		// reach here, so text in a crafted link never renders as a checked filter.
		foreach ( $selected as $value ) {
			if ( ! $filters->contains( $values, $value ) ) {
				$values[] = $value;
			}
		}

		self::$options_cache[ $cache_key ] = array_map(
			function ( $value ) use ( $handle, $counts ) {
				$checked = $this->url->hasVariantOptionArg( $handle, $value );

				return [
					'value'   => $value,
					'label'   => $value,
					'href'    => $checked ? $this->url->removeVariantOptionArg( $handle, $value ) : $this->url->addVariantOptionArg( $handle, $value ),
					'checked' => $checked,
					'count'   => (int) ( $counts[ $value ] ?? 0 ),
				];
			},
			$values
		);

		return self::$options_cache[ $cache_key ];
	}

	/**
	 * Build the `variant_options` query var from the URL.
	 *
	 * @param string $exclude_handle An option handle to leave out.
	 *
	 * @return array Empty when nothing applies.
	 */
	protected function getVariantOptionsQuery( $exclude_handle = '' ) {
		$args = $this->url->getAllVariantOptionArgs();
		if ( empty( $args ) ) {
			return [];
		}

		$query = [ 'relation' => 'AND' ];

		// Options or values the store doesn't have (renamed, stale link) were dropped, like an unknown query arg.
		foreach ( \SureCart::variantOptionFilters()->resolveArgs( $args ) as $handle => $resolved ) {
			if ( (string) $handle === (string) $exclude_handle ) {
				continue;
			}

			$query[] = [
				'name'     => $resolved['names'],
				'values'   => $resolved['values'],
				'operator' => 'IN',
			];
		}

		return count( $query ) > 1 ? $query : [];
	}

	/**
	 * Product counts per option handle and value, within everything the current
	 * list can reach while ignoring one option's own selection.
	 *
	 * @param string $exclude_handle The option handle whose own selection to ignore.
	 * @param array  $query_vars     The list's resolved query vars.
	 *
	 * @return array<string,array<string,int>>
	 */
	protected function getScopedCounts( $exclude_handle, array $query_vars ) {
		unset( $query_vars['variant_options'] );

		$variant_options = $this->getVariantOptionsQuery( $exclude_handle );
		if ( ! empty( $variant_options ) ) {
			$query_vars['variant_options'] = $variant_options;
		}

		$query_vars = $this->toScopedQueryVars( $query_vars );

		$cache_key = md5( (string) wp_json_encode( $query_vars ) );
		if ( ! isset( self::$counts_cache[ $cache_key ] ) ) {
			$filters = \SureCart::variantOptionFilters();
			$counts  = [];

			foreach ( VariantOptionValue::countsByOption( $this->scopeSql( $query_vars ) ) as $row ) {
				$handle = $filters->handle( $row->name );
				$value  = (string) $row->value;

				$counts[ $handle ][ $value ] = ( $counts[ $handle ][ $value ] ?? 0 ) + (int) $row->total;
			}

			self::$counts_cache[ $cache_key ] = $counts;
		}

		return self::$counts_cache[ $cache_key ];
	}

	/**
	 * The list's query vars, widened to every product it can reach: ids only, no paging.
	 *
	 * @param array $query_vars The list's resolved query vars.
	 *
	 * @return array
	 */
	protected function toScopedQueryVars( array $query_vars ) {
		unset( $query_vars['offset'], $query_vars['paged'] );

		return array_merge(
			$query_vars,
			[
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
				'orderby'        => 'none',
			]
		);
	}

	/**
	 * Build the price clause from the URL: products whose price range overlaps the shopper's.
	 *
	 * A $10–$50 product matches a $40–$100 filter, the same way WooCommerce reads it.
	 *
	 * @return array Empty when no bound is set.
	 */
	protected function getPriceQuery() {
		if ( ! $this->url->hasPriceArgs() ) {
			return [];
		}

		$range = \SureCart::priceFilter()->toStoreRange( $this->url->getPriceArgs() );
		$query = [ 'relation' => 'AND' ];

		if ( null !== $range['min'] ) {
			$query[] = [
				'key'     => 'max_price_amount',
				'value'   => self::sqlDecimal( $range['min'] ),
				'compare' => '>=',
				'type'    => 'DECIMAL(12,2)',
			];
		}

		if ( null !== $range['max'] ) {
			$query[] = [
				'key'     => 'min_price_amount',
				'value'   => self::sqlDecimal( $range['max'] ),
				'compare' => '<=',
				'type'    => 'DECIMAL(12,2)',
			];
		}

		return count( $query ) > 1 ? $query : [];
	}

	/**
	 * A float as SQL reads it: PHP 7.4 casts floats to strings with the locale's decimal comma.
	 *
	 * @param float $amount Amount.
	 *
	 * @return string
	 */
	protected static function sqlDecimal( $amount ) {
		return number_format( (float) $amount, 4, '.', '' );
	}

	/**
	 * Everything a price filter block shows: the applied range and the slider's scale.
	 *
	 * The scale comes from the products the list can reach ignoring the price
	 * filter itself, so narrowing the range never shrinks the slider under the shopper.
	 * When the other filters leave one price or no products, it comes from the
	 * unfiltered list instead, so the slider doesn't vanish mid-filtering.
	 *
	 * @return array{min:float|null,max:float|null,scale:array|null}
	 */
	public function getPriceFilter() {
		$scale = $this->getPriceScale( $this->parse_query() ) ?? $this->getPriceScale( $this->parse_query( false ) );

		return array_merge( $this->url->getPriceArgs(), [ 'scale' => $scale ] );
	}

	/**
	 * The slider's scale over every product these query vars reach, whatever their price.
	 *
	 * @param array $query_vars The list's resolved query vars.
	 *
	 * @return array{max:float,step:float}|null Null when there is nothing to slide.
	 */
	protected function getPriceScale( array $query_vars ) {
		unset( $query_vars['meta_query'][ self::PRICE_CLAUSE ] );
		if ( empty( $query_vars['meta_query'] ) ) {
			unset( $query_vars['meta_query'] );
		}

		$query_vars = $this->toScopedQueryVars( $query_vars );
		$cache_key  = md5( (string) wp_json_encode( $query_vars ) );

		if ( ! array_key_exists( $cache_key, self::$price_bounds_cache ) ) {
			self::$price_bounds_cache[ $cache_key ] = \SureCart::priceFilter()->priceBounds( $this->scopeSql( $query_vars ) );
		}

		return \SureCart::priceFilter()->sliderScale( self::$price_bounds_cache[ $cache_key ] );
	}

	/**
	 * The SQL WP_Query would run for these query vars, without running it.
	 *
	 * Option counts and price bounds aggregate against it as a subquery, keeping
	 * every product id in MySQL instead of round-tripping them through PHP.
	 *
	 * @param array $query_vars Query vars with `fields => ids` and no paging.
	 *
	 * @return string
	 */
	protected function scopeSql( array $query_vars ) {
		$query = new \WP_Query();

		// WP_Query has built `request` by the time this runs; an empty result skips the database.
		$capture = static function ( $posts, $current ) use ( $query ) {
			return $current === $query ? [] : $posts;
		};

		add_filter( 'posts_pre_query', $capture, PHP_INT_MAX, 2 );
		$query->query( $query_vars );
		remove_filter( 'posts_pre_query', $capture, PHP_INT_MAX );

		return (string) $query->request;
	}

	/**
	 * Offset the found posts.
	 * See: https://codex.wordpress.org/Making_Custom_Queries_using_Offset_and_Pagination
	 *
	 * @param int $found_posts The found posts.
	 *
	 * @return int The found posts with offset.
	 */
	public function offsetFoundPosts( $found_posts ) {
		$query  = $this->getQueryContext();
		$offset = absint( $query['offset'] ?? 0 );

		return $found_posts - $offset;
	}

	/**
	 * Run the query
	 *
	 * @return $this|\WP_Error
	 */
	public function query() {
		$query_vars = $this->parse_query();

		/**
		 * Filter whether a query already run for these exact query vars may be reused.
		 *
		 * @param bool      $reuse      Whether to reuse the query.
		 * @param array     $query_vars The resolved query vars.
		 * @param \WP_Block $block      The block asking for the query.
		 */
		$reuse     = apply_filters( 'surecart/product_list/reuse_query', true, $query_vars, $this->block );
		$cache_key = md5( (string) wp_json_encode( $query_vars ) );

		// Runs on both paths: a reused query must leave the global post state
		// exactly as a freshly run one would.
		wp_reset_postdata();

		if ( $reuse && isset( self::$query_cache[ $cache_key ] ) ) {
			$this->query = self::$query_cache[ $cache_key ];
			// A block that stopped part way through the loop must not leave the pointer there.
			$this->query->rewind_posts();
			return $this;
		}

		add_filter( 'found_posts', [ $this, 'offsetFoundPosts' ], 1 );
		$this->query = new \WP_Query( $query_vars );
		remove_filter( 'found_posts', [ $this, 'offsetFoundPosts' ], 1 );

		$this->primeAttachmentCaches();

		if ( $reuse ) {
			self::$query_cache[ $cache_key ] = $this->query;
		}

		return $this;
	}
}
