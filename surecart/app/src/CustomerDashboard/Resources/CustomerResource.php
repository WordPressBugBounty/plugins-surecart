<?php

namespace SureCart\CustomerDashboard\Resources;

use SureCart\CustomerDashboard\Markup;
use SureCart\Models\Customer;

/**
 * The customer's billing details (one customer record per live/test mode).
 */
class CustomerResource extends AbstractResource {
	/**
	 * Model class.
	 *
	 * @var string
	 */
	protected $model = Customer::class;

	/**
	 * Capability noun.
	 *
	 * @var string
	 */
	protected $capability = 'customer';

	/**
	 * Record expands.
	 *
	 * @var string[]
	 */
	protected $with = [ 'shipping_address', 'billing_address', 'tax_identifier' ];

	/**
	 * List expands.
	 *
	 * @var string[]
	 */
	protected $list_with = [ 'shipping_address', 'billing_address', 'tax_identifier' ];

	/**
	 * List columns.
	 *
	 * @var string[]
	 */
	protected $columns = [ 'name', 'email', 'mode' ];

	/**
	 * Empty list icon.
	 *
	 * @var string
	 */
	protected $icon = 'user';

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'customer';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Billing Details', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function emptyMessage(): string {
		return __( 'You do not have any billing details yet.', 'surecart' );
	}

	/**
	 * The customer permission reads the id from an args array.
	 *
	 * @param string $id Customer id.
	 *
	 * @return bool
	 */
	protected function canRead( string $id ): bool {
		return current_user_can( 'read_sc_customer', [ 'id' => $id ] );
	}

	/**
	 * The current user's live and test customers; the customer API filters on `ids`.
	 *
	 * @param array $args List args.
	 *
	 * @return array|\WP_Error
	 */
	public function items( array $args ) {
		return $this->memo(
			'items',
			function () {
				$ids = $this->customerIds();
				if ( empty( $ids ) ) {
					return $this->page( [], 1, 0 );
				}

				if ( ! current_user_can( 'read_sc_customers', [ 'ids' => $ids ] ) ) {
					return $this->forbidden();
				}

				$customers = Customer::where( [ 'ids' => $ids ] )->with( $this->list_with )->get();

				return is_wp_error( $customers ) ? $customers : $this->page( (array) $customers, 1, 1 );
			}
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function fieldDefinitions(): array {
		return [
			'name'             => [
				'label'  => __( 'Name', 'surecart' ),
				'sample' => 'Jane Doe',
				'render' => fn( $customer ) => Markup::text( $customer->name ?? '' ),
			],
			'email'            => [
				'label'  => __( 'Email', 'surecart' ),
				'sample' => 'jane@example.com',
				'render' => fn( $customer ) => Markup::text( $customer->email ?? '' ),
			],
			'phone'            => [
				'label'  => __( 'Phone', 'surecart' ),
				'sample' => '+1 555 0100',
				'render' => fn( $customer ) => Markup::text( $customer->phone ?? '' ),
			],
			'billing_address'  => [
				'label'  => __( 'Billing Address', 'surecart' ),
				'sample' => '1 Main St, Springfield',
				'render' => fn( $customer ) => $this->address( ! empty( $customer->billing_matches_shipping ) ? ( $customer->shipping_address ?? null ) : ( $customer->billing_address ?? null ) ),
			],
			'shipping_address' => [
				'label'  => __( 'Shipping Address', 'surecart' ),
				'sample' => '1 Main St, Springfield',
				'render' => fn( $customer ) => $this->address( $customer->shipping_address ?? null ),
			],
			'tax_id'           => [
				'label'  => __( 'Tax ID', 'surecart' ),
				'sample' => 'EU123456789',
				'render' => fn( $customer ) => Markup::text( $customer->tax_identifier->number ?? '' ),
			],
			'details'          => [
				'label'   => __( 'Billing Details Table', 'surecart' ),
				'sample'  => __( 'Name, email, addresses and tax ID', 'surecart' ),
				'preview' => fn() => Markup::table(
					[
						__( 'Billing Name', 'surecart' )     => esc_html__( 'Jane Doe', 'surecart' ),
						__( 'Billing Email', 'surecart' )    => 'jane@example.com',
						__( 'Shipping Address', 'surecart' ) => esc_html__( '1 Main Street', 'surecart' ) . '<br />' . esc_html__( 'New York, NY 10001', 'surecart' ),
						__( 'Billing Address', 'surecart' )  => esc_html__( '1 Main Street', 'surecart' ) . '<br />' . esc_html__( 'New York, NY 10001', 'surecart' ),
					]
				),
				'render'  => [ $this, 'details' ],
			],
			'mode'             => [
				'label'  => __( 'Test Mode Badge', 'surecart' ),
				'sample' => __( 'Test Mode', 'surecart' ),
				'badge'  => 'warning',
				'render' => fn( $customer ) => empty( $customer->live_mode ) ? Markup::badge( __( 'Test Mode', 'surecart' ), 'warning' ) : '',
			],
		];
	}

	/**
	 * Update opens the first listed customer, as the classic billing screen did.
	 *
	 * @param array $items The listed customers.
	 *
	 * @return array
	 */
	protected function listActionDefinitions( array $items ): array {
		$customer = $items[0] ?? null;
		$edit     = $this->actions()['edit'] ?? null;

		// A filter may have removed or changed this action.
		if ( ! $customer || empty( $edit['href'] ) || ( isset( $edit['visible'] ) && ! call_user_func( $edit['visible'], $customer ) ) ) {
			return [];
		}

		return [
			'edit' => [
				'label' => $edit['label'] ?? '',
				'icon'  => 'edit-2',
				'href'  => call_user_func( $edit['href'], $customer ),
			],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function actionDefinitions(): array {
		return [
			'edit' => [
				'label'   => __( 'Update', 'surecart' ),
				'visible' => fn( $customer ) => current_user_can( 'edit_sc_customer', $customer->id ?? '', [] ),
				'href'    => fn( $customer ) => \SureCart::customerDashboard()->url(
					[
						'model'  => 'customer',
						'action' => 'edit',
						'id'     => $customer->id,
					]
				),
			],
		];
	}

	/**
	 * A postal address, one line per part.
	 *
	 * @param object|null $address Address.
	 *
	 * @return string
	 */
	public function address( $address ): string {
		if ( ! is_object( $address ) ) {
			return '';
		}

		// The API already formats the address for its country.
		if ( ! empty( $address->formatted_string ) ) {
			return nl2br( esc_html( $address->formatted_string ) );
		}

		$lines = array_filter(
			[
				$address->name ?? '',
				$address->line_1 ?? '',
				$address->line_2 ?? '',
				trim( implode( ' ', array_filter( [ $address->city ?? '', $address->state ?? '', $address->postal_code ?? '' ] ) ) ),
				$address->country ?? '',
			]
		);

		return implode( '<br />', array_map( 'esc_html', $lines ) );
	}

	/**
	 * Label/value rows of the customer's billing details, like the classic billing screen.
	 *
	 * @param object $customer Customer.
	 *
	 * @return string
	 */
	public function details( $customer ): string {
		$fields = $this->fieldDefinitions();
		$tax    = $customer->tax_identifier ?? null;
		$labels = [
			'eu_vat' => __( 'VAT Number', 'surecart' ),
			'gb_vat' => __( 'VAT Number', 'surecart' ),
			'ca_gst' => __( 'GST Number', 'surecart' ),
			'au_abn' => __( 'ABN Number', 'surecart' ),
		];
		$type   = $tax->number_type ?? '';
		$number = ! empty( $tax->number ) ? Markup::isolate( $tax->number ) . ( isset( $tax->{"valid_$type"} ) && false === $tax->{"valid_$type"} ? ' ' . Markup::badge( __( 'Invalid', 'surecart' ), 'warning' ) : '' ) : '';

		return Markup::table(
			[
				__( 'Billing Name', 'surecart' )     => call_user_func( $fields['name']['render'], $customer ),
				__( 'Billing Email', 'surecart' )    => call_user_func( $fields['email']['render'], $customer ),
				__( 'Shipping Address', 'surecart' ) => call_user_func( $fields['shipping_address']['render'], $customer ),
				__( 'Billing Address', 'surecart' )  => call_user_func( $fields['billing_address']['render'], $customer ),
				__( 'Phone', 'surecart' )            => call_user_func( $fields['phone']['render'], $customer ),
				$labels[ $type ] ?? __( 'Tax ID', 'surecart' ) => $number,
			]
		);
	}
}
