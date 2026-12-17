<?php

namespace SureCart\BlockLibrary;

use SureCart\Models\VariantOptionValue;

/**
 * The rules behind storefront variant option filters: URL handles, value
 * matching and ordering, and which URL args the store can actually honour.
 *
 * Results are cached for the request, so a sync later in the same request
 * is not reflected until the next one.
 */
class VariantOptionFilterService {
	/**
	 * Rank of common apparel sizes, so "XS, S, M" never sorts alphabetically.
	 *
	 * @var array<string,int>
	 */
	const SIZE_RANKS = [
		'xxxs'        => 0,
		'3xs'         => 0,
		'xxs'         => 1,
		'2xs'         => 1,
		'xs'          => 2,
		'extra small' => 2,
		's'           => 3,
		'sm'          => 3,
		'small'       => 3,
		'm'           => 4,
		'md'          => 4,
		'medium'      => 4,
		'l'           => 5,
		'lg'          => 5,
		'large'       => 5,
		'xl'          => 6,
		'extra large' => 6,
		'xxl'         => 7,
		'2xl'         => 7,
		'xxxl'        => 8,
		'3xl'         => 8,
		'4xl'         => 9,
		'5xl'         => 10,
	];

	/**
	 * Handles already computed, by option name.
	 *
	 * @var array<string,string>
	 */
	protected $handles = [];

	/**
	 * Option names per handle, per site.
	 *
	 * @var array<int,array<string,string[]>>
	 */
	protected $names_by_handle = [];

	/**
	 * Resolved URL args, keyed by site and the args they came from.
	 *
	 * @var array<string,array>
	 */
	protected $resolved_args = [];

	/**
	 * The URL-safe handle for an option name: "Shoe Size" → "shoe-size".
	 *
	 * Non-Latin letters are decoded ("サイズ") the way PHP hands the key back
	 * in $_GET; encoded ASCII ("%5B") is dropped so a name can never smuggle
	 * `[`, `&` or `#` into the key.
	 *
	 * @param string $name The option name.
	 *
	 * @return string
	 */
	public function handle( $name ) {
		$name = (string) $name;

		if ( ! isset( $this->handles[ $name ] ) ) {
			// The fallback keeps a name with no sluggable characters ("!!!") filterable.
			$slug = sanitize_title( $name, substr( md5( $name ), 0, 8 ) );

			$this->handles[ $name ] = urldecode( (string) preg_replace( '/%[0-7][0-9a-f]/i', '', $slug ) );
		}

		return $this->handles[ $name ];
	}

	/**
	 * Whether two names or values are the same, the way the table's
	 * case-insensitive collation compares them.
	 *
	 * @param string $a First value.
	 * @param string $b Second value.
	 *
	 * @return bool
	 */
	public function equals( $a, $b ) {
		return $this->fold( $a ) === $this->fold( $b );
	}

	/**
	 * Whether a list holds a value, compared like equals().
	 *
	 * @param string[] $values List of values.
	 * @param string   $value  Value to find.
	 *
	 * @return bool
	 */
	public function contains( array $values, $value ) {
		foreach ( $values as $item ) {
			if ( $this->equals( $item, $value ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Order option values the way shoppers expect to scan them.
	 *
	 * Known sizes follow the size scale and come first — one "Size" option is
	 * often shared by apparel and other goods ("M", "940g") — then everything
	 * else sorts naturally, so "2" comes before "10". A lone size-like value
	 * ("M" among shoe sizes) is not enough to treat the list as sizes.
	 *
	 * @param string[] $values The values.
	 *
	 * @return string[]
	 */
	public function sortValues( array $values ) {
		$values = array_values( array_map( 'strval', $values ) );
		$rank   = fn( $value ) => self::SIZE_RANKS[ strtolower( trim( $value ) ) ] ?? null;
		$sizes  = count( array_filter( $values, fn( $value ) => null !== $rank( $value ) ) );

		usort(
			$values,
			function ( $a, $b ) use ( $rank, $sizes ) {
				$rank_a = $sizes >= 2 ? $rank( $a ) : null;
				$rank_b = $sizes >= 2 ? $rank( $b ) : null;

				if ( null !== $rank_a && null !== $rank_b && $rank_a !== $rank_b ) {
					return $rank_a <=> $rank_b;
				}
				if ( ( null === $rank_a ) !== ( null === $rank_b ) ) {
					return null === $rank_a ? 1 : -1;
				}

				return strnatcasecmp( $a, $b );
			}
		);

		return $values;
	}

	/**
	 * Every option name on published products, grouped by handle.
	 *
	 * More than one name lands on a handle only when they differ by
	 * punctuation ("Size & Fit", "Size Fit"); filtering treats them as one.
	 *
	 * @return array<string,string[]>
	 */
	public function namesByHandle() {
		$site = get_current_blog_id();

		if ( ! isset( $this->names_by_handle[ $site ] ) ) {
			$this->names_by_handle[ $site ] = [];
			foreach ( VariantOptionValue::publishedNames() as $name ) {
				$this->names_by_handle[ $site ][ $this->handle( $name ) ][] = $name;
			}
		}

		return $this->names_by_handle[ $site ];
	}

	/**
	 * Keep only the options and values published products have, in their stored spelling.
	 *
	 * The query, the applied-filter tags and "Clear all" all read this, so a stale or
	 * crafted link is ignored the same way everywhere — it neither empties the list
	 * nor shows its text as a filter.
	 *
	 * @param array<string,string[]> $option_args Option handle => values, as read from the URL.
	 *
	 * @return array<string,array{names:string[],values:string[]}>
	 */
	public function resolveArgs( array $option_args ) {
		$cache_key = get_current_blog_id() . ':' . md5( (string) wp_json_encode( $option_args ) );
		if ( isset( $this->resolved_args[ $cache_key ] ) ) {
			return $this->resolved_args[ $cache_key ];
		}

		$names_by_handle = $this->namesByHandle();
		$resolved        = [];

		foreach ( $option_args as $handle => $values ) {
			$names = $names_by_handle[ $handle ] ?? [];
			if ( empty( $names ) ) {
				continue;
			}

			$values = VariantOptionValue::existingValues( $names, (array) $values );
			if ( ! empty( $values ) ) {
				$resolved[ $handle ] = [
					'names'  => $names,
					'values' => $values,
				];
			}
		}

		$this->resolved_args[ $cache_key ] = $resolved;

		return $resolved;
	}

	/**
	 * Every option name on published products, with a sample of its values, for the block editor's picker.
	 *
	 * Names come from their own query so a large catalog never drops an option;
	 * values only feed the editor preview, so they are read up to `$value_limit`
	 * name/value pairs. Names are merged by handle ("Color" and "color", "Size & Fit" and
	 * "Size Fit"), so the picker offers exactly the filters the storefront renders.
	 *
	 * @param int $value_limit Most name/value pairs to read for previews.
	 *
	 * @return array<int,array{name:string,values:string[]}>
	 */
	public function catalog( $value_limit = 2000 ) {
		$grouped = [];

		foreach ( VariantOptionValue::publishedNames() as $name ) {
			$key = $this->handle( $name );
			if ( ! isset( $grouped[ $key ] ) ) {
				$grouped[ $key ] = [
					'name'   => $name,
					'values' => [],
				];
			}
		}

		foreach ( VariantOptionValue::publishedPairs( $value_limit ) as $row ) {
			$key = $this->handle( $row->name );
			if ( isset( $grouped[ $key ] ) && ! $this->contains( $grouped[ $key ]['values'], $row->value ) ) {
				$grouped[ $key ]['values'][] = (string) $row->value;
			}
		}

		$catalog = array_values( $grouped );
		usort( $catalog, fn( $a, $b ) => strnatcasecmp( $a['name'], $b['name'] ) );

		return array_map(
			fn( $option ) => [
				'name'   => $option['name'],
				'values' => $this->sortValues( $option['values'] ),
			],
			$catalog
		);
	}

	/**
	 * Fold a name or value for comparison: case and accents, like the table's collation,
	 * so a typed "rose" checks and removes the stored "Rosé".
	 *
	 * @param string $value The value.
	 *
	 * @return string
	 */
	protected function fold( $value ) {
		$value = remove_accents( (string) $value );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
	}
}
