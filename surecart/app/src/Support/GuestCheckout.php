<?php

namespace SureCart\Support;

/**
 * What a guest may ask for and read on a checkout they reach by its ID alone.
 *
 * The checkout routes proxy anonymous callers with the store's secret token, so the
 * ID is the only credential. A finished checkout (paid, processing, canceled, or
 * payment_failed with an order) is shown in full only for a short window after it
 * finished; after that a guest gets enough to render a confirmation, and no buyer
 * data. Drafts are not reduced: the cart and abandoned-checkout links read them by ID.
 */
class GuestCheckout {
	/**
	 * Seconds a guest can read a finished checkout in full.
	 *
	 * @var int
	 */
	const WINDOW = 3600;

	/**
	 * Statuses a guest no longer gets in full once the window has passed.
	 *
	 * @var string[]
	 */
	const FINISHED_STATUSES = array( 'paid', 'processing', 'canceled', 'payment_failed' );

	/**
	 * Expands the storefront sends, from the legacy components, the next-gen
	 * checkout form, the thank-you page and the upsell funnel, including paths
	 * only older cached scripts still send.
	 *
	 * @var string[]
	 */
	const ALLOWED_EXPANDS = array(
		'billing_address',
		'bump.price',
		'bundle_item.component_product',
		'bundle_item.price',
		'bundle_item.product',
		'bundle_item.variant',
		'checkout',
		'checkout_fees',
		'current_upsell',
		'discount',
		'discount.coupon',
		'discount.promotion',
		'fees',
		'invoice',
		'ip_geo_address',
		'line_item.bundle_components',
		'line_item.bundle_line_item',
		'line_item.bundle_parent',
		'line_item.component_line_items',
		'line_item.fees',
		'line_item.price',
		'line_item.swap',
		'line_item.variant',
		'line_items',
		'manual_payment_method',
		'order',
		'payment_intent',
		'price.bundle_items',
		'price.current_swap',
		'price.product',
		'product.bundle_items',
		'product.featured_product_media',
		'product.product_collections',
		'product.product_medias',
		'product.variants',
		'product_media.media',
		'recommended_bumps',
		'recommended_upsells',
		'shipping_address',
		'shipping_choice.shipping_method',
		'shipping_choices',
		'shipping_fees',
		'swap.swap_price',
		'tax_identifier',
		'upsell_funnel',
		'upsell_funnel.upsell',
		'variant.image',
	);

	/**
	 * Fields that locate the buyer. The platform returns them, the checkout schema
	 * does not declare them, and the view context passes undeclared fields through.
	 *
	 * @var string[]
	 */
	const LOCATION_FIELDS = array( 'ip_address', 'latitude', 'longitude', 'geo_address', 'ip_geo_address' );

	/**
	 * Top-level fields of the reduced response. Amounts are kept by suffix.
	 *
	 * @var string[]
	 */
	const REDUCED_FIELDS = array(
		'id',
		'object',
		'status',
		'number',
		'currency',
		'current_currency',
		'live_mode',
		'manual_payment',
		'paid_at',
		'paid_at_date',
		'created_at',
		'updated_at',
		'upsells_expire_at',
		'tax_status',
		'tax_behavior',
		'tax_label',
		'tax_rate',
		'tax_percent',
		'tax_breakdown',
		'discounts_display',
		'human_discount',
		'human_discount_with_duration',
		'has_subtotal_scratch_amount',
		'show_converted_total',
		'has_recurring',
		'is_installment',
		'line_items_count',
		'line_items',
		'discount',
		'checkout_fees',
		'shipping_fees',
		'selected_shipping_choice',
		'manual_payment_method',
		'current_upsell',
	);

	/**
	 * Line item fields the buyer typed.
	 *
	 * @var string[]
	 */
	const LINE_ITEM_BUYER_FIELDS = array( 'note', 'display_note' );

	/**
	 * Keep only allowed expand paths. Anything else is dropped silently, since
	 * cached storefront scripts still send paths that are no longer used.
	 *
	 * @param mixed  $expand Expand paths from the request.
	 * @param string $prefix Optional prefix a nesting route puts before each path, such as `checkout.`.
	 *
	 * @return string[]
	 */
	public static function filterExpands( $expand, $prefix = '' ) {
		return array_values(
			array_filter(
				(array) $expand,
				function ( $path ) use ( $prefix ) {
					if ( ! is_string( $path ) ) {
						return false;
					}
					if ( '' !== $prefix && 0 === strpos( $path, $prefix ) ) {
						$path = substr( $path, strlen( $prefix ) );
					}
					return in_array( $path, self::ALLOWED_EXPANDS, true );
				}
			)
		);
	}

	/**
	 * Is the checkout finished, and past the window in which a guest reads it in full?
	 *
	 * With no date to start the window from, it is treated as closed.
	 *
	 * @param array|object $checkout Checkout data, with `order` expanded.
	 *
	 * @return bool
	 */
	public static function isPastWindow( $checkout ) {
		if ( ! self::isFinished( $checkout ) ) {
			return false;
		}

		$start = self::windowStart( $checkout );

		return empty( $start ) || time() > $start + self::WINDOW;
	}

	/**
	 * Is the checkout paid, processing, canceled, or failed with an order?
	 *
	 * The platform gives a failed checkout an order. One without it goes back to a
	 * draft there, so the form must still read it in full to retry the payment.
	 *
	 * @param array|object $checkout Checkout data.
	 *
	 * @return bool
	 */
	public static function isFinished( $checkout ) {
		$status = self::field( $checkout, 'status' );

		if ( 'payment_failed' === $status && empty( self::field( $checkout, 'order' ) ) ) {
			return false;
		}

		return in_array( $status, self::FINISHED_STATUSES, true );
	}

	/**
	 * When the guest window starts, or 0 when nothing dates it.
	 *
	 * The checkout has no finalize timestamp, so the window starts when the order was
	 * created (the checkout became processing, paid or failed) or `paid_at`, whichever is later:
	 * a payment can settle days after finalize. Not the order's `updated_at`: fulfillments,
	 * shipments and returns move it, which would reopen the window.
	 *
	 * Reads single fields: Model::toArray() would run every display-amount accessor,
	 * and those fetch currencies from the platform.
	 *
	 * @param array|object $checkout Checkout data, with `order` expanded.
	 *
	 * @return int
	 */
	public static function windowStart( $checkout ) {
		$order = self::field( $checkout, 'order' );

		return max(
			(int) self::field( $order, 'created_at' ),
			(int) self::field( $checkout, 'paid_at' )
		);
	}

	/**
	 * The response a guest gets for a checkout.
	 *
	 * @param array $data Checkout data, with `order` expanded.
	 *
	 * @return array
	 */
	public static function response( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}

		$past_window = self::isPastWindow( $data );

		$data = self::withoutLocation( $data );

		// forced server-side (confirm) or only used for the window; no guest flow reads them.
		unset( $data['purchases'] );
		if ( isset( $data['order'] ) && ! is_string( $data['order'] ) ) {
			$order         = self::toArray( $data['order'] );
			$data['order'] = $order['id'] ?? null;
		}

		// `line_item.checkout` would carry this same checkout back in, unreduced.
		if ( isset( $data['line_items'] ) ) {
			$data['line_items'] = self::withoutNestedCheckouts( $data['line_items'] );
		}

		return $past_window ? self::reduce( $data ) : $data;
	}

	/**
	 * Drop the fields that locate the buyer.
	 *
	 * A draft keeps the coordinates the buyer's own browser sent and the country of
	 * their IP: the legacy form compares the coordinates to decide whether to re-price
	 * (and would re-send forever without them), and gates the location prompt on the country.
	 *
	 * @param array $data Checkout data.
	 *
	 * @return array
	 */
	public static function withoutLocation( $data ) {
		if ( 'draft' === ( $data['status'] ?? '' ) ) {
			unset( $data['ip_address'], $data['geo_address'] );
			if ( isset( $data['ip_geo_address'] ) ) {
				$address                = self::toArray( $data['ip_geo_address'] );
				$data['ip_geo_address'] = isset( $address['country'] ) ? array( 'country' => $address['country'] ) : null;
			}
			return $data;
		}

		foreach ( self::LOCATION_FIELDS as $field ) {
			unset( $data[ $field ] );
		}
		return $data;
	}

	/**
	 * Enough to confirm the order to its buyer: status, number, totals, line items,
	 * and the store's manual payment instructions. No contact details, addresses,
	 * custom fields (metadata) or receipt link.
	 *
	 * @param array $data Checkout data.
	 *
	 * @return array
	 */
	public static function reduce( $data ) {
		$reduced = array();

		foreach ( $data as $key => $value ) {
			$amount = '_amount' === substr( $key, -7 );
			if ( $amount || in_array( $key, self::REDUCED_FIELDS, true ) ) {
				$reduced[ $key ] = $value;
			}
		}

		// the legacy thank-you page reads it for the PayPal review notice.
		$intent = self::toArray( $data['payment_intent'] ?? null );
		if ( ! empty( $intent['processor_type'] ) ) {
			$reduced['payment_intent'] = array( 'processor_type' => $intent['processor_type'] );
		}

		if ( isset( $reduced['line_items'] ) ) {
			$reduced['line_items'] = self::withoutLineItemBuyerFields( $reduced['line_items'] );
		}

		return $reduced;
	}

	/**
	 * Replace a checkout expanded onto each line item with its id.
	 *
	 * @param mixed $line_items Expanded line items list.
	 *
	 * @return mixed
	 */
	private static function withoutNestedCheckouts( $line_items ) {
		$line_items = self::toArray( $line_items );
		if ( empty( $line_items['data'] ) || ! is_array( $line_items['data'] ) ) {
			return $line_items;
		}

		$line_items['data'] = array_map(
			function ( $item ) {
				$item = self::toArray( $item );
				if ( isset( $item['checkout'] ) && ! is_string( $item['checkout'] ) ) {
					$item['checkout'] = self::toArray( $item['checkout'] )['id'] ?? null;
				}
				return $item;
			},
			$line_items['data']
		);

		return $line_items;
	}

	/**
	 * Drop what the buyer typed on each line item.
	 *
	 * @param mixed $line_items Expanded line items list.
	 *
	 * @return mixed
	 */
	private static function withoutLineItemBuyerFields( $line_items ) {
		$line_items = self::toArray( $line_items );
		if ( empty( $line_items['data'] ) || ! is_array( $line_items['data'] ) ) {
			return $line_items;
		}

		$line_items['data'] = array_map(
			function ( $item ) {
				$item = self::toArray( $item );
				foreach ( self::LINE_ITEM_BUYER_FIELDS as $field ) {
					unset( $item[ $field ] );
				}
				return $item;
			},
			$line_items['data']
		);

		return $line_items;
	}

	/**
	 * Read one field from an array, a model or a plain object.
	 *
	 * @param mixed  $value Value.
	 * @param string $key   Field name.
	 *
	 * @return mixed
	 */
	private static function field( $value, $key ) {
		if ( is_array( $value ) || $value instanceof \ArrayAccess ) {
			return $value[ $key ] ?? null;
		}
		if ( is_object( $value ) ) {
			return $value->$key ?? null;
		}
		return null;
	}

	/**
	 * Read an object or array as an array.
	 *
	 * @param mixed $value Value.
	 *
	 * @return array
	 */
	private static function toArray( $value ) {
		if ( $value instanceof \SureCart\Concerns\Arrayable ) {
			return $value->toArray();
		}
		if ( is_object( $value ) ) {
			return (array) $value;
		}
		return is_array( $value ) ? $value : array();
	}
}
