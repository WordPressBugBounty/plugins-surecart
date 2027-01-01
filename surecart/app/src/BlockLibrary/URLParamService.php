<?php

namespace SureCart\BlockLibrary;

/**
 * Provide URL params related functionality.
 */
class URLParamService {
	/**
	 * Prefix.
	 *
	 * @var string
	 */
	protected $prefix = 'query';

	/**
	 * Pagination Key.
	 *
	 * @var string
	 */
	protected $pagination_key = 'page';

	/**
	 * Search Key.
	 *
	 * @var string
	 */
	protected $search_key = 'search';

	/**
	 * Variant option key prefix: `products-option-color[]=Red`.
	 *
	 * @var string
	 */
	protected $variant_option_key = 'option';

	/**
	 * Price range keys: `products-price_min=10&products-price_max=50`.
	 *
	 * @var array<string,string>
	 */
	protected $price_keys = [
		'min' => 'price_min',
		'max' => 'price_max',
	];

	/**
	 * Largest price the meta query can compare: DECIMAL(12,2).
	 *
	 * @var float
	 */
	const MAX_PRICE = 9999999999.99;

	/**
	 * Most variant options one URL may filter by.
	 *
	 * Each one becomes a sub-select, so a crafted URL must not be able to stack hundreds.
	 *
	 * @var int
	 */
	const MAX_VARIANT_OPTIONS = 10;

	/**
	 * Most values one variant option may filter by, and lists (as on Shopify).
	 *
	 * One number for both, so every value a shopper can see can also be ticked.
	 *
	 * @var int
	 */
	const MAX_VARIANT_OPTION_VALUES = 100;

	/**
	 * Parsed variant option args, per instance.
	 *
	 * @var array<string,array>
	 */
	protected $variant_option_args = [];

	/**
	 * Unique instance ID.
	 *
	 * @var string
	 */
	protected $instance_id = '';

	/**
	 * URL.
	 *
	 * @var string|false
	 */
	protected $url = false;

	/**
	 * Set the prefix.
	 *
	 * @param string $prefix Prefix.
	 */
	public function __construct( $prefix = 'query' ) {
		global $sc_query_id;
		$this->prefix      = $prefix;
		$this->instance_id = $sc_query_id;
	}

	/**
	 * Set the block ID.
	 *
	 * @param string $prefix Prefix.
	 */
	public function setPrefix( $prefix ) {
		$this->prefix = $prefix;
		return $this;
	}

	/**
	 * Set the block ID.
	 *
	 * @param string $instance_id Unique instance ID.
	 */
	public function setInstanceId( $instance_id ) {
		$this->instance_id = $instance_id;
		return $this;
	}

	/**
	 * Get a unique key for a block.
	 *
	 * @param  string $name Name.
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return string
	 */
	public function getKey( $name = '', $instance_id = '' ) {
		$instance_id = $instance_id ? $instance_id : $this->instance_id;
		$prefix      = ! empty( $this->prefix ) ? ( $this->prefix . '-' ) : '';
		if ( ! $instance_id ) {
			return trim( $prefix . strtolower( $name ), '-' );
		}
		return trim( $prefix . $instance_id . '-' . strtolower( $name ), '-' );
	}

	/**
	 * Get the name of a key.
	 *
	 * @param  string $key Key.
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return string
	 */
	public function getName( $key = '', $instance_id = '' ) {
		$instance_id = $instance_id ? $instance_id : $this->instance_id;
		$prefix      = ! empty( $this->prefix ) ? ( $this->prefix . '-' ) : '';

		// Strip the prefix if it exists.
		if ( ! empty( $prefix ) && strpos( $key, $prefix ) === 0 ) {
			$key = substr( $key, strlen( $prefix ) );
		}

		// Strip the instance ID if it exists.
		if ( ! empty( $instance_id ) && strpos( $key, $instance_id . '-' ) === 0 ) {
			$key = substr( $key, strlen( $instance_id . '-' ) );
		}

		// Return the original name.
		return $key;
	}

	/**
	 * Get the filter arguments.
	 *
	 * @param  string $name Name.
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return array
	 */
	public function getArg( $name, $instance_id = '' ) {
		$instance_id = $instance_id ? $instance_id : $this->instance_id;
		$key         = $this->getKey( $name, $instance_id );
		return $_GET[ $key ] ?? null;
	}

	/**
	 * Get the filter arguments.
	 *
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return array
	 */
	public function getArgs( $instance_id = '' ) {
		$instance_id = $instance_id ? $instance_id : $this->instance_id;
		$args        = [];
		foreach ( $_GET as $key => $value ) {
			if ( strpos( $key, $this->getKey( '', $instance_id ) ) === 0 ) {
				$args[ $key ] = $value;
			}
		}
		return $args;
	}

	/**
	 * Coerce a raw filter value into a list.
	 *
	 * Crawlers routinely drop the `[0]` out of a faceted URL, so
	 * `?products-sc_collection=slug` arrives as a bare string where callers
	 * expect the list that `?products-sc_collection[0]=slug` produces.
	 *
	 * @param  mixed $value Raw filter value.
	 *
	 * @return array
	 */
	protected function toList( $value ) {
		return array_values(
			array_filter(
				is_array( $value ) ? $value : [ $value ],
				fn( $item ) => is_scalar( $item ) && '' !== $item
			)
		);
	}

	/**
	 * Percent-encode any shortcode brackets left in a built link.
	 *
	 * add_query_arg() copies a URL fragment and nested query keys back
	 * unencoded, and these links are printed where do_shortcode() runs.
	 *
	 * @param string $url Built URL.
	 *
	 * @return string
	 */
	private function encodeBrackets( string $url ): string {
		return str_replace( [ '[', ']' ], [ '%5B', '%5D' ], $url );
	}

	/**
	 * Give a set of filters one URL, whatever order they were picked in.
	 *
	 * Otherwise every click order is a separate, uncached page for crawlers.
	 *
	 * @param  array $filters Filter values.
	 *
	 * @return array Unique values, sorted and reindexed.
	 */
	protected function normalizeFilters( array $filters ): array {
		$filters = array_unique( $filters );
		sort( $filters, SORT_STRING );
		return $filters;
	}

	/**
	 * Get the filter arguments.
	 *
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return array Map of taxonomy name to a list of term slugs.
	 */
	public function getAllTaxonomyArgs( $instance_id = '' ) {
		$instance_id   = $instance_id ? $instance_id : $this->instance_id;
		$args          = $this->getArgs( $instance_id ); // Use getArgs to get filtered arguments.
		$taxonomy_args = [];

		foreach ( $args as $key => $value ) {
			$taxonomy_name = $this->getName( $key, $instance_id );
			$terms         = $this->toList( $value );

			if ( taxonomy_exists( $taxonomy_name ) && ! empty( $terms ) ) {
				$taxonomy_args[ $taxonomy_name ] = $terms;
			}
		}

		return $taxonomy_args;
	}

	/**
	 * Get the star rating arguments.
	 *
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return array Map of 'ratings' to a list of values.
	 */
	public function getAllStarArgs( $instance_id = '' ): array {
		$instance_id = $instance_id ? $instance_id : $this->instance_id;
		$args        = $this->getArgs( $instance_id ); // Use getArgs to get filtered arguments.
		$star_args   = [];

		foreach ( $args as $key => $value ) {
			$star_name = $this->getName( $key, $instance_id );
			$ratings   = $this->toList( $value );

			if ( 'ratings' === $star_name && ! empty( $ratings ) ) {
				$star_args[ $star_name ] = $ratings;
			}
		}

		return $star_args;
	}

	/**
	 * Get the variant option filter arguments.
	 *
	 * Keyed by option handle (VariantOptionFilterService::handle()), not by option name:
	 * PHP mangles spaces and dots in query keys, and WordPress does not re-encode
	 * nested keys when it rebuilds a URL, so a raw "Size & Fit" would break links.
	 *
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return array<string,string[]> Map of option handle to selected values.
	 */
	public function getAllVariantOptionArgs( $instance_id = '' ) {
		$instance_id = $instance_id ? $instance_id : $this->instance_id;

		// Every option link on a filter re-reads this, so parse once per instance.
		if ( isset( $this->variant_option_args[ $instance_id ] ) ) {
			return $this->variant_option_args[ $instance_id ];
		}

		$option_args = [];

		foreach ( $this->getVariantOptionKeys( $instance_id ) as $handle => $key ) {
			if ( count( $option_args ) >= self::MAX_VARIANT_OPTIONS ) {
				break;
			}

			$values = [];
			foreach ( $this->toList( $_GET[ $key ] ?? null ) as $value ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- normalized below, only ever used as a prepared SQL value or escaped output.
				// Stop before de-duplicating a crafted list of thousands; that is quadratic.
				if ( count( $values ) >= self::MAX_VARIANT_OPTION_VALUES ) {
					break;
				}

				$value = $this->normalizeVariantOptionValue( $value );
				if ( '' !== $value && ! \SureCart::variantOptionFilters()->contains( $values, $value ) ) {
					$values[] = $value;
				}
			}

			if ( ! empty( $values ) ) {
				$option_args[ $handle ] = $values;
			}
		}

		$this->variant_option_args[ $instance_id ] = $option_args;

		return $option_args;
	}

	/**
	 * Check if a variant option value is selected in the URL.
	 *
	 * @param  string $handle      Option handle.
	 * @param  string $value       Option value.
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return bool
	 */
	public function hasVariantOptionArg( $handle, $value, $instance_id = '' ) {
		$selected = $this->getAllVariantOptionArgs( $instance_id )[ (string) $handle ] ?? [];
		return \SureCart::variantOptionFilters()->contains( $selected, (string) $value );
	}

	/**
	 * Get the URL with a variant option value selected.
	 *
	 * @param  string $handle      Option handle.
	 * @param  string $value       Option value.
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return string
	 */
	public function addVariantOptionArg( $handle, $value, $instance_id = '' ) {
		$selected = $this->getAllVariantOptionArgs( $instance_id )[ (string) $handle ] ?? [];

		if ( ! \SureCart::variantOptionFilters()->contains( $selected, (string) $value ) ) {
			$selected[] = (string) $value;
		}

		return $this->withVariantOptionValues( $handle, $selected, $instance_id );
	}

	/**
	 * Get the URL with a variant option value deselected.
	 *
	 * @param  string $handle      Option handle.
	 * @param  string $value       Option value.
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return string
	 */
	public function removeVariantOptionArg( $handle, $value, $instance_id = '' ) {
		$selected = $this->getAllVariantOptionArgs( $instance_id )[ (string) $handle ] ?? [];
		$selected = array_filter(
			$selected,
			fn( $item ) => ! \SureCart::variantOptionFilters()->equals( $item, (string) $value )
		);

		return $this->withVariantOptionValues( $handle, $selected, $instance_id );
	}

	/**
	 * The price range in the URL, in the shopper's display currency.
	 *
	 * Unusable values (text, negative, beyond what the query can compare) are
	 * dropped, and a reversed range is swapped rather than matching nothing.
	 *
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return array{min:float|null,max:float|null}
	 */
	public function getPriceArgs( $instance_id = '' ) {
		$keys = $this->getPriceKeys( $instance_id );
		$min  = $this->normalizePrice( $_GET[ $keys['min'] ] ?? null ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated as a number.
		$max  = $this->normalizePrice( $_GET[ $keys['max'] ] ?? null ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated as a number.

		if ( null !== $min && null !== $max && $min > $max ) {
			[ $min, $max ] = [ $max, $min ];
		}

		// "From 0" filters nothing, and as a clause it would drop products with no price meta.
		if ( null !== $min && $min <= 0 ) {
			$min = null;
		}

		return [
			'min' => $min,
			'max' => $max,
		];
	}

	/**
	 * Whether a price range is applied.
	 *
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return bool
	 */
	public function hasPriceArgs( $instance_id = '' ) {
		return array_filter( $this->getPriceArgs( $instance_id ), fn( $value ) => null !== $value ) !== [];
	}

	/**
	 * The query keys a price form submits, per list instance.
	 *
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return array{min:string,max:string}
	 */
	public function getPriceKeys( $instance_id = '' ) {
		$instance_id = $instance_id ? $instance_id : $this->instance_id;

		return [
			'min' => $this->getKey( $this->price_keys['min'], $instance_id ),
			'max' => $this->getKey( $this->price_keys['max'], $instance_id ),
		];
	}

	/**
	 * Every price bound key in the current request, for any product list on the page.
	 *
	 * Bounds are in the shopper's display currency, so switching currency must drop them:
	 * "$10–$50" read as yen would match a different set of products.
	 *
	 * @return string[]
	 */
	public static function getAllPriceKeys() {
		return array_values(
			array_filter(
				array_map( 'strval', array_keys( (array) $_GET ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only key names are read.
				fn( $key ) => (bool) preg_match( '/^products(?:-.+)?-price_(?:min|max)$/', $key )
			)
		);
	}

	/**
	 * Get the URL with the price range removed.
	 *
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return string
	 */
	public function removePriceArgs( $instance_id = '' ) {
		$instance_id = $instance_id ? $instance_id : $this->instance_id;

		return $this->encodeBrackets(
			remove_query_arg(
				array_merge( array_values( $this->getPriceKeys( $instance_id ) ), [ $this->getKey( $this->pagination_key, $instance_id ) ] ),
				$this->url
			)
		);
	}

	/**
	 * Every current query arg as flat form fields, except the given keys and the page.
	 *
	 * A GET form replaces the whole query string, so a filter form re-submits
	 * everything else (other filters, sort, search, currency) as hidden fields.
	 *
	 * @param  string[] $exclude     Top-level query keys to leave out.
	 * @param  string   $instance_id Unique instance ID.
	 *
	 * @return array<int,array{name:string,value:string}>
	 */
	public function getFormFieldsExcept( array $exclude, $instance_id = '' ) {
		$instance_id = $instance_id ? $instance_id : $this->instance_id;
		$exclude[]   = $this->getKey( $this->pagination_key, $instance_id );
		$fields      = [];

		foreach ( wp_unslash( $_GET ) as $key => $value ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- echoed back escaped, never trusted.
			if ( ! in_array( (string) $key, $exclude, true ) ) {
				$this->flattenFormField( (string) $key, $value, $fields );
			}
		}

		return $fields;
	}

	/**
	 * Flatten a nested query value into `name[key]` form fields.
	 *
	 * @param  string $name   Field name so far.
	 * @param  mixed  $value  Value.
	 * @param  array  $fields Fields collected so far.
	 *
	 * @return void
	 */
	protected function flattenFormField( $name, $value, array &$fields ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$this->flattenFormField( $name . '[' . $key . ']', $item, $fields );
			}
			return;
		}

		if ( is_scalar( $value ) ) {
			$fields[] = [
				'name'  => $name,
				'value' => (string) $value,
			];
		}
	}

	/**
	 * Normalize a price read from the URL.
	 *
	 * @param  mixed $value Raw value.
	 *
	 * @return float|null The price, or null when unusable.
	 */
	protected function normalizePrice( $value ) {
		if ( ! is_scalar( $value ) ) {
			return null;
		}

		$value = trim( wp_unslash( (string) $value ) );
		if ( '' === $value || ! is_numeric( $value ) ) {
			return null;
		}

		$value = (float) $value;

		return is_finite( $value ) && $value >= 0 && $value <= self::MAX_PRICE ? $value : null;
	}

	/**
	 * Whether any product filter (taxonomy, variant option or price) is applied.
	 *
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return bool
	 */
	public function hasActiveFilters( $instance_id = '' ) {
		if ( ! empty( $this->getAllTaxonomyArgs( $instance_id ) ) || $this->hasPriceArgs( $instance_id ) ) {
			return true;
		}

		$option_args = $this->getAllVariantOptionArgs( $instance_id );

		// Only values the store has: the list ignores the rest, so they show no tag either.
		return ! empty( $option_args ) && ! empty( \SureCart::variantOptionFilters()->resolveArgs( $option_args ) );
	}

	/**
	 * Map each variant option handle in the URL to its raw query key.
	 *
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return array<string,string>
	 */
	protected function getVariantOptionKeys( $instance_id = '' ) {
		$instance_id = $instance_id ? $instance_id : $this->instance_id;
		$prefix      = $this->variant_option_key . '-';
		$keys        = [];

		foreach ( array_keys( $this->getArgs( $instance_id ) ) as $key ) {
			$name = $this->getName( (string) $key, $instance_id );

			if ( 0 === strpos( $name, $prefix ) && strlen( $name ) > strlen( $prefix ) ) {
				$keys[ substr( $name, strlen( $prefix ) ) ] = (string) $key;
			}
		}

		return $keys;
	}

	/**
	 * Build the URL for a variant option with exactly these values selected.
	 *
	 * @param  string $handle      Option handle.
	 * @param  array  $values      Selected values; empty removes the option.
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return string
	 */
	protected function withVariantOptionValues( $handle, array $values, $instance_id = '' ) {
		$instance_id = $instance_id ? $instance_id : $this->instance_id;

		// Appended after getKey(), which would strtolower() a multibyte handle byte by byte.
		$key = $this->getKey( $this->variant_option_key, $instance_id ) . '-' . $handle;

		// add_query_arg() re-encodes the existing query but not new values, so encode ours.
		return $this->encodeBrackets(
			remove_query_arg(
				[ $this->getKey( $this->pagination_key, $instance_id ) ],
				add_query_arg( $key, empty( $values ) ? false : urlencode_deep( $this->normalizeFilters( $values ) ), $this->url )
			)
		);
	}

	/**
	 * Normalize a variant option value read from the URL.
	 *
	 * Validated rather than sanitize_text_field()'d: that collapses whitespace and
	 * entity-encodes a lone "<", so a real value like "<5 kg" would never match its row.
	 *
	 * @param  string $value Raw value.
	 *
	 * @return string The value, or '' when unusable.
	 */
	protected function normalizeVariantOptionValue( $value ) {
		$value = trim( wp_check_invalid_utf8( wp_unslash( (string) $value ) ) );

		// The column is varchar(155); anything longer can never match.
		return mb_strlen( $value ) <= 155 ? $value : '';
	}

	/**
	 * Get the current page.
	 *
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return int
	 */
	public function getCurrentPage( $instance_id = '' ) {
		$instance_id = $instance_id ? $instance_id : $this->instance_id;
		$key         = $this->getKey( $this->pagination_key, $instance_id );
		return max( 1, absint( $_GET[ $key ] ?? 1 ) );
	}

	/**
	 * Add a generic argument to the URL.
	 *
	 * @param  string       $key Key.
	 * @param  string|array $value Value.
	 * @param  string       $instance_id Unique instance ID.
	 * @return string
	 */
	public function addArg( $key, $value, $instance_id = '' ) {
		// get the instance ID.
		$instance_id = $instance_id ? $instance_id : $this->instance_id;
		// get the key for this filter argument.
		$key = $this->getKey( $key, $instance_id );
		// make sure the value is always lowercase.
		$value = is_array( $value ) ? array_map( 'strtolower', $value ) : strtolower( $value );
		// return the new URL without pagination for filtering.
		$this->url = $this->encodeBrackets( add_query_arg( strtolower( $key ), $value, $this->url ) );
		// return this.
		return $this;
	}

	/**
	 * Get the URL.
	 *
	 * @return string
	 */
	public function url() {
		return $this->url;
	}

	/**
	 * Add a pagination argument to the URL.
	 *
	 * @param  int    $page Page.
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return string
	 */
	public function addPageArg( $page, $instance_id = '' ) {
		return $this->addArg( $this->pagination_key, $page, $instance_id );
	}

	/**
	 * Add a filter argument to the URL.
	 *
	 * @param  string $key Key.
	 * @param  string $value Value.
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return string
	 */
	public function addFilterArg( $key, $value, $instance_id = '' ) {
		// get the instance ID.
		$instance_id = $instance_id ? $instance_id : $this->instance_id;

		// get the key for this filter argument.
		$key = $this->getKey( $key, $instance_id );

		// get the existing filters.
		$existing_filters = $this->toList( $_GET[ $key ] ?? null );

		// a stored slug is already percent-encoded when non-Latin, so decode it to sort and encode like the rest.
		if ( ! in_array( strval( $value ), $existing_filters, true ) ) {
			$existing_filters[] = rawurldecode( strval( $value ) );
		}

		// add_query_arg() does not encode what it adds.
		$filters = rawurlencode_deep( $this->normalizeFilters( $existing_filters ) );

		// return the new URL without pagination for filtering, preserving search.
		return $this->encodeBrackets(
			remove_query_arg(
				[
					$this->getKey( $this->pagination_key, $instance_id ),
				],
				add_query_arg( $key, $filters, $this->url )
			)
		);
	}

	/**
	 * Check if a filter argument exists in the URL.
	 *
	 * @param  string $key Key.
	 * @param  string $value Value.
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return bool
	 */
	public function hasFilterArg( $key, $value, $instance_id = '' ) {
		// get the instance ID.
		$instance_id = $instance_id ? $instance_id : $this->instance_id;

		// get the key for this filter argument.
		$key = $this->getKey( $key, $instance_id );

		// get the existing filters.
		$existing_filters = $this->toList( $_GET[ $key ] ?? null );

		// check if the value exists in the existing filters.
		return in_array( strval( $value ), $existing_filters, false );
	}

	/**
	 * Remove all specified arguments from the URL.
	 *
	 * @param  array  $existing_filters Existing filters to remove.
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return string
	 */
	protected function removeAllArgs( $existing_filters, $instance_id = '' ) {
		// get the instance ID.
		$instance_id = $instance_id ? $instance_id : $this->instance_id;

		// prepare keys to remove.
		$keys_to_remove = [
			$this->getKey( $this->pagination_key, $instance_id ),
			$this->getKey( $this->search_key, $instance_id ),
		];

		// gather keys to remove using existing filter keys.
		foreach ( array_keys( $existing_filters ) as $filter_key ) {
			$keys_to_remove[] = $this->getKey( $filter_key, $instance_id );
		}

		// return the new URL without pagination for filtering.
		return $this->encodeBrackets( remove_query_arg( $keys_to_remove, $this->url ) );
	}

	/**
	 * Remove all filter arguments from the URL.
	 *
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return string
	 */
	public function removeAllFilterArgs( $instance_id = '' ) {
		$instance_id      = $instance_id ? $instance_id : $this->instance_id;
		$existing_filters = $this->getAllTaxonomyArgs( $instance_id );
		$url              = $this->removeAllArgs( $existing_filters, $instance_id );
		$filter_keys      = array_merge( array_values( $this->getVariantOptionKeys( $instance_id ) ), array_values( $this->getPriceKeys( $instance_id ) ) );

		return $this->encodeBrackets( remove_query_arg( $filter_keys, $url ) );
	}

	/**
	 * Remove all star rating arguments from the URL.
	 *
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return string
	 */
	public function removeAllStarArgs( $instance_id = '' ) {
		$instance_id      = $instance_id ? $instance_id : $this->instance_id;
		$existing_filters = $this->getAllStarArgs( $instance_id );
		return $this->removeAllArgs( $existing_filters, $instance_id );
	}

	/**
	 * Remove a filter argument from the URL.
	 *
	 * @param  string $key Key.
	 * @param  string $value Value.
	 * @param  string $instance_id Unique instance ID.
	 *
	 * @return string
	 */
	public function removeFilterArg( $key, $value, $instance_id = '' ) {
		// get the instance ID.
		$instance_id = $instance_id ? $instance_id : $this->instance_id;

		// get the key for this filter argument.
		$key = $this->getKey( $key, $instance_id );

		// get the existing filters.
		$existing_filters = $this->toList( $_GET[ $key ] ?? null );

		// remove the filter, and encode what is left since add_query_arg() will not.
		$filters = rawurlencode_deep( $this->normalizeFilters( array_diff( $existing_filters, [ $value ] ) ) );

		// return the new URL without pagination for filtering, preserving search.
		return $this->encodeBrackets(
			remove_query_arg(
				[
					$this->getKey( $this->pagination_key, $instance_id ),
				],
				add_query_arg( $key, $filters, $this->url )
			)
		);
	}
}
