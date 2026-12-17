<?php

namespace SureCart\BlockLibrary;

use SureCart\Support\Currency;

/**
 * The rules behind the storefront price filter.
 *
 * Shoppers type and see prices in their display currency; product price meta
 * is stored in the store currency (whole units). This converts between the two,
 * sizes the slider, and formats the applied-filter label.
 */
class PriceFilterService {
	/**
	 * The shopper's display currency, once resolved.
	 *
	 * @var string|null
	 */
	protected $currency = null;

	/**
	 * The display currency's exchange rate, once resolved.
	 *
	 * @var float|null
	 */
	protected $rate = null;

	/**
	 * Stops a price slider aims for between zero and its top.
	 *
	 * @var int
	 */
	const SLIDER_STOPS = 100;

	/**
	 * The shopper's display currency: the one product prices are shown in.
	 *
	 * Resolved like Currency::getCurrentCurrency() while converting, but without
	 * depending on which block flipped the conversion flag last, so every block
	 * of a list reads the same range.
	 *
	 * @return string Lowercase currency code.
	 */
	public function currency() {
		if ( null === $this->currency ) {
			$this->currency = Currency::getCurrencyFromRequest() ?? Currency::getCurrencyFromGeolocation() ?? Currency::getDefaultCurrency();
		}

		return $this->currency;
	}

	/**
	 * Display-currency units per store-currency unit.
	 *
	 * @return float
	 */
	public function rate() {
		if ( null === $this->rate ) {
			$rate       = Currency::getDefaultCurrency() === $this->currency() ? 1.0 : (float) Currency::getExchangeRate( $this->currency() );
			$this->rate = $rate > 0 ? $rate : 1.0;
		}

		return $this->rate;
	}

	/**
	 * Decimal places the display currency uses.
	 *
	 * @return int
	 */
	public function precision() {
		return Currency::isZeroDecimal( $this->currency() ) ? 0 : 2;
	}

	/**
	 * Convert a display-currency range to store-currency bounds for the query.
	 *
	 * Each bound is widened by half a display unit: a $30 product shows as
	 * €27.30, and 27.30 / rate lands a hair above 30 — without the margin the
	 * price a shopper reads off the page would exclude that very product.
	 *
	 * @param array{min:float|null,max:float|null} $range Display-currency range.
	 *
	 * @return array{min:float|null,max:float|null}
	 */
	public function toStoreRange( array $range ) {
		$half = 0 === $this->precision() ? 0.5 : 0.005;
		$rate = $this->rate();

		return [
			'min' => null === ( $range['min'] ?? null ) ? null : round( max( 0, ( $range['min'] - $half ) / $rate ), 4 ),
			'max' => null === ( $range['max'] ?? null ) ? null : round( ( $range['max'] + $half ) / $rate, 4 ),
		];
	}

	/**
	 * Convert a store-currency amount to the display currency.
	 *
	 * @param float $amount Store-currency amount.
	 *
	 * @return float
	 */
	public function toDisplay( $amount ) {
		return (float) $amount * $this->rate();
	}

	/**
	 * Format a display-currency amount for the shopper.
	 *
	 * @param float $amount Display-currency amount.
	 *
	 * @return string
	 */
	public function format( $amount ) {
		$minor = 0 === $this->precision() ? $amount : $amount * 100;

		return Currency::format( (int) round( $minor ), $this->currency(), [ 'convert' => false ] );
	}

	/**
	 * A display amount as a plain number for an input: "10", not "10.00".
	 *
	 * @param float|null $amount Display-currency amount.
	 *
	 * @return string
	 */
	public function inputValue( $amount ) {
		if ( null === $amount ) {
			return '';
		}

		// Two decimals even for a zero-decimal display currency: converted prices ("¥4,486.50") have cents.
		return floor( $amount ) === (float) $amount ? (string) (int) $amount : number_format( $amount, 2, '.', '' );
	}

	/**
	 * The From and To fields' `step`.
	 *
	 * A converted display price keeps the store currency's cents, so any step is allowed then.
	 *
	 * @return string
	 */
	public function inputStep() {
		if ( Currency::getDefaultCurrency() !== $this->currency() ) {
			return 'any';
		}

		return 0 === $this->precision() ? '1' : '0.01';
	}

	/**
	 * The display currency's symbol.
	 *
	 * @return string
	 */
	public function symbol() {
		return html_entity_decode( Currency::getCurrencySymbol( $this->currency() ) );
	}

	/**
	 * The applied-filter label: "Price: $10 – $50", "Price: from $10" or "Price: up to $50".
	 *
	 * @param array{min:float|null,max:float|null} $range Display-currency range.
	 *
	 * @return string Empty when no bound is set.
	 */
	public function label( array $range ) {
		$min = $range['min'] ?? null;
		$max = $range['max'] ?? null;

		if ( null !== $min && null !== $max ) {
			/* translators: 1: lowest price, e.g. $10. 2: highest price, e.g. $50. */
			return sprintf( __( 'Price: %1$s – %2$s', 'surecart' ), $this->format( $min ), $this->format( $max ) );
		}

		if ( null !== $min ) {
			/* translators: %s: lowest price, e.g. $10. */
			return sprintf( __( 'Price: from %s', 'surecart' ), $this->format( $min ) );
		}

		if ( null !== $max ) {
			/* translators: %s: highest price, e.g. $50. */
			return sprintf( __( 'Price: up to %s', 'surecart' ), $this->format( $max ) );
		}

		return '';
	}

	/**
	 * The lowest and highest prices among a list's products, in the store currency.
	 *
	 * @param string $scope_sql A `SELECT ID` posts query, built by WP_Query, with no LIMIT.
	 *
	 * @return array{min:float,max:float}|null Null when none has a price.
	 */
	public function priceBounds( $scope_sql ) {
		global $wpdb;

		$scope_sql = trim( (string) $scope_sql );
		if ( '' === $scope_sql ) {
			return null;
		}

		// Price meta and collections only change on sync, which bumps posts and terms.
		$cache_key = 'price_bounds:' . md5( $scope_sql . wp_cache_get_last_changed( 'posts' ) . wp_cache_get_last_changed( 'terms' ) );
		$found     = false;
		$bounds    = wp_cache_get( $cache_key, 'surecart', false, $found );
		if ( $found ) {
			return $bounds;
		}

		// A subquery, not an id list: on a large catalog the ids would make the statement huge.
		// The scope is WP_Query's already-prepared SQL; prepare() would re-escape the `%` in a search's LIKE.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- see above; the rest is literal.
		$row = $wpdb->get_row(
			"SELECT
				MIN( CASE WHEN meta_key = 'min_price_amount' THEN CAST( meta_value AS DECIMAL(12,2) ) END ) AS low,
				MAX( CASE WHEN meta_key = 'max_price_amount' THEN CAST( meta_value AS DECIMAL(12,2) ) END ) AS high
			FROM {$wpdb->postmeta}
			WHERE meta_key IN ( 'min_price_amount', 'max_price_amount' ) AND post_id IN ({$scope_sql})"
		);
		// phpcs:enable

		$bounds = empty( $row ) || null === $row->high ? null : [
			'min' => (float) $row->low,
			'max' => (float) $row->high,
		];

		wp_cache_set( $cache_key, $bounds, 'surecart' );

		return $bounds;
	}

	/**
	 * The slider's scale for the given store-currency bounds, in the display currency.
	 *
	 * Runs from zero to the highest price rounded up to a clean step, with
	 * about SLIDER_STOPS stops in whole currency units.
	 *
	 * @param array{min:float,max:float}|null $bounds Store-currency price bounds.
	 *
	 * @return array{max:float,step:float}|null Null when there is nothing to slide.
	 */
	public function sliderScale( $bounds ) {
		if ( empty( $bounds ) || $bounds['max'] <= 0 || $bounds['min'] >= $bounds['max'] ) {
			return null;
		}

		$top       = $this->toDisplay( $bounds['max'] );
		$raw       = $top / self::SLIDER_STOPS;
		$magnitude = $raw > 0 ? pow( 10, floor( log10( $raw ) ) ) : 1;
		$step      = $magnitude;

		foreach ( [ 1, 2, 5, 10 ] as $multiple ) {
			if ( $multiple * $magnitude >= $raw ) {
				$step = $multiple * $magnitude;
				break;
			}
		}

		$step = max( 1, $step );

		return [
			'max'  => ceil( $top / $step ) * $step,
			'step' => $step,
		];
	}
}
