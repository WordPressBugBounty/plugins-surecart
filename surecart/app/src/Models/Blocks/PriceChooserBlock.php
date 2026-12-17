<?php

namespace SureCart\Models\Blocks;

/**
 * Which choice row a price chooser renders for each price.
 */
class PriceChooserBlock {
	/**
	 * The choice row block name.
	 *
	 * @var string
	 */
	const ROW = 'surecart/product-price-choice-template';

	/**
	 * The chooser's direct inner blocks.
	 *
	 * @var array
	 */
	protected $rows;

	/**
	 * Constructor.
	 *
	 * @param array $rows The chooser's direct inner blocks.
	 */
	public function __construct( $rows = array() ) {
		$this->rows = (array) $rows;
	}

	/**
	 * Whether any row names the prices it is for; otherwise every row renders for every price.
	 *
	 * @return bool
	 */
	public function isScoped() {
		foreach ( $this->rows as $row ) {
			if ( self::ROW === ( $row['blockName'] ?? '' ) && ! empty( $row['attrs']['for'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The row a price renders with: the first that matches, where a row with no `for` matches every price.
	 *
	 * @param object $price The price.
	 *
	 * @return array|null Null when no row covers the price.
	 */
	public function rowFor( $price ) {
		foreach ( $this->rows as $row ) {
			if ( self::ROW !== ( $row['blockName'] ?? '' ) ) {
				continue;
			}

			$for = trim( (string) ( $row['attrs']['for'] ?? '' ) );

			if ( '' === $for || $this->matches( $for, $price ) ) {
				return $row;
			}
		}

		return null;
	}

	/**
	 * Whether a price falls in a row's `for`: `recurring`, `one-time`, or a price id.
	 *
	 * @param string $for   The declared scope.
	 * @param object $price The price.
	 *
	 * @return bool
	 */
	public function matches( $for, $price ) {
		$for       = strtolower( trim( (string) $for ) );
		$recurring = ! empty( $price->recurring_interval );

		if ( 'recurring' === $for ) {
			return $recurring;
		}

		if ( 'one-time' === $for || 'one_time' === $for ) {
			return ! $recurring;
		}

		return ! empty( $price->id ) && strtolower( (string) $price->id ) === $for;
	}
}
