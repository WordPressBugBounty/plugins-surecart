<?php

namespace SureCart\Support;

/**
 * Checks a GTIN against the platform's rules before it is sent.
 *
 * These copy the platform's `Gtin` model (app/models/gtin.rb in the API), which stays the
 * source of truth: if it changes, update this to match, or values it accepts get dropped here.
 */
class Gtin {
	/**
	 * Get the GTIN as the platform would store it, or an empty string if the platform would reject it.
	 *
	 * Spaces and hyphens are removed, and a valid ISBN-10 becomes its ISBN-13, as the platform does.
	 *
	 * @param mixed $value The GTIN as entered.
	 *
	 * @return string
	 */
	public static function normalize( $value ): string {
		$gtin = preg_replace( '/[\s-]/', '', (string) $value );

		if ( preg_match( '/^\d{9}[\dXx]$/', $gtin ) ) {
			if ( ! self::isValidIsbn10( $gtin ) ) {
				return '';
			}
			$gtin = '978' . substr( $gtin, 0, 9 );
			$gtin = $gtin . self::checkDigit( $gtin );
		}

		$length = strlen( $gtin );

		if ( ! ctype_digit( $gtin ) || ! in_array( $length, array( 8, 12, 13, 14 ), true ) || '' === trim( $gtin, '0' ) ) {
			return '';
		}

		if ( self::checkDigit( substr( $gtin, 0, -1 ) ) !== (int) $gtin[ $length - 1 ] ) {
			return '';
		}

		// Bulk packaging indicator.
		if ( 14 === $length && '9' === $gtin[0] ) {
			return '';
		}

		// Restricted and coupon GS1 prefixes, matched against the 13-digit form as the platform does.
		$gtin_13 = array(
			12 => '0' . $gtin,
			13 => $gtin,
			14 => substr( $gtin, 1 ),
		)[ $length ] ?? '';
		foreach ( array( '2', '02', '04', '05', '98', '99' ) as $prefix ) {
			if ( '' !== $gtin_13 && 0 === strpos( $gtin_13, $prefix ) ) {
				return '';
			}
		}

		return $gtin;
	}

	/**
	 * Get the GS1 check digit for a GTIN without its last digit.
	 *
	 * @param string $body The digits before the check digit.
	 *
	 * @return int
	 */
	protected static function checkDigit( string $body ): int {
		// Weights 3 and 1 alternate from the rightmost digit.
		$sum = 0;
		foreach ( str_split( strrev( $body ) ) as $i => $digit ) {
			$sum += (int) $digit * ( 0 === $i % 2 ? 3 : 1 );
		}

		return ( 10 - $sum % 10 ) % 10;
	}

	/**
	 * Whether an ISBN-10 passes its mod 11 check, where X stands for 10.
	 *
	 * @param string $isbn Nine digits followed by a digit or X.
	 *
	 * @return bool
	 */
	protected static function isValidIsbn10( string $isbn ): bool {
		$sum = 0;
		foreach ( str_split( $isbn ) as $i => $char ) {
			$sum += ( 10 - $i ) * ( 'X' === strtoupper( $char ) ? 10 : (int) $char );
		}

		return 0 === $sum % 11;
	}
}
