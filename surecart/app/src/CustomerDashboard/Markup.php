<?php

namespace SureCart\CustomerDashboard;

/**
 * Small escaped fragments shared by resource fields.
 */
class Markup {
	/**
	 * A status badge, using the next-gen `sc-tag` styles.
	 *
	 * @param string $label Label.
	 * @param string $type  default, primary, success, info, warning or danger.
	 *
	 * @return string
	 */
	public static function badge( string $label, string $type = 'default' ): string {
		if ( '' === $label ) {
			return '';
		}
		return sprintf( '<span class="sc-tag sc-tag--%s">%s</span>', esc_attr( $type ), esc_html( $label ) );
	}

	/**
	 * Label/value rows, skipping rows without a value.
	 *
	 * @param array    $rows     label => value (escaped HTML).
	 * @param string[] $emphasis Labels of rows shown larger, like the total.
	 *
	 * @return string
	 */
	public static function rows( array $rows, array $emphasis = [] ): string {
		return self::rowList( self::pairs( $rows, $emphasis ) );
	}

	/**
	 * A label => value map as the pairs `rowList()` takes.
	 *
	 * @param array    $rows     label => value (escaped HTML).
	 * @param string[] $emphasis Labels of rows shown larger.
	 *
	 * @return array
	 */
	public static function pairs( array $rows, array $emphasis = [] ): array {
		return array_map( fn( $label, $value ) => [ $label, $value, in_array( $label, $emphasis, true ) ], array_keys( $rows ), $rows );
	}

	/**
	 * Label/value rows from a list, so repeated labels (e.g. two fees) each keep their row.
	 *
	 * @param array $pairs Each [ label, value (escaped HTML), emphasised ].
	 *
	 * @return string
	 */
	public static function rowList( array $pairs ): string {
		$html = '';
		foreach ( $pairs as $pair ) {
			[ $label, $value ] = $pair;
			if ( '' === (string) $value ) {
				continue;
			}
			$html .= sprintf( '<div class="sc-customer-rows__row%s"><dt>%s</dt><dd><bdi>%s</bdi></dd></div>', ! empty( $pair[2] ) ? ' sc-customer-rows__row--total' : '', esc_html( (string) $label ), $value );
		}
		return '' === $html ? '' : '<dl class="sc-customer-rows">' . $html . '</dl>';
	}

	/**
	 * A bordered two-column table of label/value rows, skipping rows without a value.
	 *
	 * @param array $rows label => value (escaped HTML).
	 *
	 * @return string
	 */
	public static function table( array $rows ): string {
		$html = '';
		foreach ( array_filter( $rows, fn( $value ) => '' !== (string) $value ) as $label => $value ) {
			$html .= sprintf( '<div class="sc-customer-table__row"><dt>%s</dt><dd>%s</dd></div>', esc_html( $label ), $value );
		}
		return '' === $html ? '' : '<dl class="sc-customer-table">' . $html . '</dl>';
	}

	/**
	 * Escaped text isolated from the surrounding direction, so "#1001" or "**** 4242" keep their
	 * order in right-to-left languages.
	 *
	 * @param string $text Text.
	 *
	 * @return string
	 */
	public static function isolate( string $text ): string {
		return '' === $text ? '' : '<bdi>' . esc_html( $text ) . '</bdi>';
	}

	/**
	 * A price's billing interval as the classic dashboard words it: "every month", not "every 1 month".
	 *
	 * @param object $price Price.
	 *
	 * @return string
	 */
	public static function interval( $price ): string {
		$units = [
			'day'   => __( 'day', 'surecart' ),
			'week'  => __( 'week', 'surecart' ),
			'month' => __( 'month', 'surecart' ),
			'year'  => __( 'year', 'surecart' ),
		];
		$text  = 1 === (int) ( $price->recurring_interval_count ?? 0 ) && isset( $units[ $price->recurring_interval ?? '' ] )
			/* translators: %s: billing period, e.g. "month" */
			? sprintf( __( 'every %s', 'surecart' ), $units[ $price->recurring_interval ] )
			: (string) ( $price->interval_text ?? '' );
		return trim( $text . ' ' . ( $price->interval_count_text ?? '' ) );
	}

	/**
	 * A file size the way the classic dashboard shows it: decimal units, three significant digits.
	 *
	 * @param int $bytes Size in bytes.
	 *
	 * @return string e.g. "3.11 MB".
	 */
	public static function bytes( int $bytes ): string {
		if ( $bytes <= 0 ) {
			return '';
		}
		$units = [ 'B', 'kB', 'MB', 'GB', 'TB' ];
		$index = min( (int) floor( log10( $bytes ) / 3 ), count( $units ) - 1 );
		$value = $bytes / pow( 1000, $index );
		$fixed    = sprintf( '%.' . max( 0, 2 - (int) floor( log10( $value ) ) ) . 'f', $value );
		$fixed    = false === strpos( $fixed, '.' ) ? $fixed : rtrim( rtrim( $fixed, '0' ), '.' );
		$decimals = false === strpos( $fixed, '.' ) ? 0 : strlen( $fixed ) - strpos( $fixed, '.' ) - 1;
		return number_format_i18n( (float) $fixed, $decimals ) . ' ' . $units[ $index ];
	}

	/**
	 * Escaped plain text, or '' for empty values.
	 *
	 * @param mixed $value Value.
	 *
	 * @return string
	 */
	public static function text( $value ): string {
		return is_scalar( $value ) ? esc_html( (string) $value ) : '';
	}

	/**
	 * A sample checkout for editor previews of order and plan fields.
	 *
	 * @return object
	 */
	public static function sampleCheckout() {
		return (object) [
			'currency'                  => 'usd',
			'subtotal_amount'           => 2400,
			'total_amount'              => 2640,
			'amount_due'                => 2640,
			'tax_amount'                => 240,
			'subtotal_display_amount'   => '$24.00',
			'tax_display_amount'        => '$2.40',
			'total_display_amount'      => '$26.40',
			'amount_due_display_amount' => '$26.40',
			'line_items'                => (object) [
				'data' => [
					(object) [
						'quantity'                => 1,
						'subtotal_display_amount' => '$24.00',
						'price'                   => (object) [ 'product' => (object) [ 'name' => __( 'Product name', 'surecart' ) ] ],
					],
				],
			],
		];
	}

	/**
	 * Render a view partial to a string.
	 *
	 * @param string $view View name under views/.
	 * @param array  $data Variables for the view.
	 *
	 * @return string
	 */
	public static function view( string $view, array $data = [] ): string {
		ob_start();
		\SureCart::render( $view, $data );
		return (string) ob_get_clean();
	}
}
