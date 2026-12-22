<?php

namespace SureCart\Concerns;

use SureCart\Models\User;

/**
 * Keeps a customer away from callers who neither manage customers nor are that customer.
 *
 * The platform attaches an existing customer to a checkout by email alone, and the
 * guest checkout routes proxy anonymous callers with the store's secret token, so
 * knowing an email must not be enough to read or pay with that customer's data.
 */
trait WithholdsCustomer {
	/**
	 * Fields a checkout inherits from its customer.
	 *
	 * `inherited_email` is deliberately absent: a checkout built from a customer,
	 * such as an admin-created invoice, has no `email` of its own, and the
	 * processors' billing email falls back to it.
	 *
	 * @var string[]
	 */
	protected $inherited_customer_fields = [
		'inherited_name',
		'inherited_phone',
		'inherited_billing_address',
		'inherited_shipping_address',
		'inherited_tax_identifier',
	];

	/**
	 * Subtrees that are not platform relationships and are passed through as-is.
	 *
	 * `processor_data` carries the processor's own `customer_id` (Razorpay needs it),
	 * and `metadata` is merchant and shopper defined.
	 *
	 * @var string[]
	 */
	protected $customer_passthrough_keys = [ 'processor_data', 'metadata' ];

	/**
	 * Can the current user work with any customer?
	 *
	 * @return bool
	 */
	protected function canManageCustomers(): bool {
		if ( current_user_can( 'edit_sc_checkouts' ) ) {
			return true;
		}

		return current_user_can( 'edit_sc_customers' );
	}

	/**
	 * Is the current user linked to this customer, in either mode?
	 *
	 * @param mixed $customer Customer id, or the expanded customer.
	 *
	 * @return bool
	 */
	protected function ownsCustomer( $customer ): bool {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		return in_array( $this->customerRelationId( $customer ), User::current()->customerIds(), true );
	}

	/**
	 * Strip the customer relationship, at any depth, from data the caller does not own.
	 *
	 * Walks the tree rather than known paths, so a new expandable relation
	 * (`payment_intent.customer`, `purchases.customer`...) can't reopen the leak.
	 *
	 * @param mixed $data Response data.
	 *
	 * @return mixed
	 */
	protected function withholdCustomer( $data ) {
		if ( $this->canManageCustomers() ) {
			return $data;
		}

		return $this->stripCustomerTree( $data, is_user_logged_in() ? array_values( User::current()->customerIds() ) : [] );
	}

	/**
	 * Drop expands that reach a customer before they are forwarded to the platform.
	 *
	 * A linked customer keeps them: their checkouts are forced to their own customer,
	 * and withholdCustomer() still covers a checkout that is not theirs.
	 *
	 * @param \WP_REST_Request $request Request object.
	 *
	 * @return void
	 */
	protected function withholdCustomerExpands( \WP_REST_Request $request ): void {
		if ( $this->canManageCustomers() ) {
			return;
		}

		if ( is_user_logged_in() && User::current()->isCustomer() ) {
			return;
		}

		// only the query is forwarded, so it is the only source worth keeping.
		$query  = $request->get_query_params();
		$expand = array_values(
			array_filter(
				(array) ( $query['expand'] ?? [] ),
				function ( $path ) {
					return is_string( $path ) && ! $this->expandReachesCustomer( $path );
				}
			)
		);

		// clears every param group, including JSON.
		unset( $request['expand'] );

		if ( ! empty( $expand ) ) {
			$query           = $request->get_query_params();
			$query['expand'] = $expand;
			$request->set_query_params( $query );
		}
	}

	/**
	 * Does an expand path (`customer`, `checkout.customer`, `customer.shipping_address`) reach a customer?
	 *
	 * A denylist that guesses the platform's singularization, so it is only an early cut:
	 * withholdCustomer() on the response is the real backstop.
	 *
	 * @param string $path Expand path.
	 *
	 * @return bool
	 */
	private function expandReachesCustomer( string $path ): bool {
		$blocked = array_merge( [ 'customer' ], $this->inherited_customer_fields );

		foreach ( explode( '.', strtolower( $path ) ) as $segment ) {
			$segment = trim( $segment );

			// the platform singularizes each segment, so `customers` expands the customer too.
			foreach ( [ $segment, preg_replace( '/s$/', '', $segment ), preg_replace( '/es$/', '', $segment ) ] as $singular ) {
				if ( in_array( $singular, $blocked, true ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Depth-first strip of every customer the caller does not own.
	 *
	 * @param mixed    $data Response data.
	 * @param string[] $own  Customer ids linked to the current user.
	 *
	 * @return mixed
	 */
	private function stripCustomerTree( $data, array $own ) {
		if ( $data instanceof Arrayable ) {
			$data = $data->toArray();
		}

		// accessor values can still be raw objects after Model::toArray; keep their JSON shape.
		if ( $data instanceof \stdClass ) {
			return (object) $this->stripCustomerTree( (array) $data, $own );
		}

		if ( ! is_array( $data ) ) {
			return $data;
		}

		// decided per node: an inherited field belongs to the customer beside it.
		if ( ! in_array( $this->customerRelationId( $data['customer'] ?? null ), $own, true ) ) {
			unset( $data['customer'], $data['customer_id'] );
			foreach ( $this->inherited_customer_fields as $field ) {
				unset( $data[ $field ] );
			}
		}

		$is_list = array_values( $data ) === $data;

		foreach ( $data as $key => $value ) {
			if ( in_array( $key, $this->customer_passthrough_keys, true ) ) {
				continue;
			}

			// a customer expanded under any other key.
			if ( $this->isUnownedCustomer( $value, $own ) ) {
				unset( $data[ $key ] );
				continue;
			}

			$data[ $key ] = $this->stripCustomerTree( $value, $own );
		}

		// a gap in the keys would turn a JSON array into an object.
		return $is_list ? array_values( $data ) : $data;
	}

	/**
	 * Is this value an expanded customer the caller does not own?
	 *
	 * @param mixed    $value Response value.
	 * @param string[] $own   Customer ids linked to the current user.
	 *
	 * @return bool
	 */
	private function isUnownedCustomer( $value, array $own ): bool {
		if ( $value instanceof \SureCart\Models\Customer ) {
			return ! in_array( $value['id'] ?? null, $own, true );
		}

		if ( $value instanceof \stdClass ) {
			$value = (array) $value;
		}

		if ( ! is_array( $value ) ) {
			return false;
		}

		if ( 'customer' !== ( $value['object'] ?? null ) ) {
			return false;
		}

		return ! in_array( $value['id'] ?? null, $own, true );
	}

	/**
	 * Get the id from a relation, such as a customer, which is a bare id until expanded.
	 *
	 * @param mixed $customer Customer id, or the expanded customer.
	 *
	 * @return string|null
	 */
	protected function customerRelationId( $customer ) {
		if ( $customer instanceof \stdClass ) {
			$customer = (array) $customer;
		}

		if ( is_array( $customer ) ) {
			$customer = $customer['id'] ?? null;
		} elseif ( $customer instanceof \ArrayAccess ) {
			$customer = $customer['id'] ?? null;
		}

		return is_string( $customer ) && '' !== $customer ? $customer : null;
	}
}
