<?php
$customer = \SureCart::customerDashboard()->item( 'customer' );

// Same gate as the classic edit screen.
if ( ! $customer || ! current_user_can( 'edit_sc_customer', $customer->id, [] ) ) {
	return '';
}

$locale    = substr( get_locale(), 0, 2 );
$atlas     = \SureCart::request( 'public/atlas', [ 'query' => [ 'locale' => $locale ] ], true, 'customer_dashboard_atlas_' . $locale );
$countries = [ '' => __( 'Country', 'surecart' ) ];
foreach ( (array) ( is_wp_error( $atlas ) ? [] : ( $atlas->data ?? [] ) ) as $country ) {
	$countries[ $country->code ?? '' ] = $country->name ?? '';
}

// Only country and street are required: which of city, region and postal code a country uses needs its
// address format, so the API validates those and the form shows its field errors.
$address_fields = static function ( string $kind, $address, array $required = [] ) use ( $countries ) {
	// Autocomplete section tokens are `shipping` / `billing`, not the API's `shipping_address`.
	$section = str_replace( '_address', '', $kind );
	return [
		[ "{$kind}.name", __( 'Name or Company Name', 'surecart' ), $address->name ?? '', 'text', "{$section} name" ],
		[ "{$kind}.country", __( 'Country', 'surecart' ), $address->country ?? '', 'select', "{$section} country", $countries, $required ],
		[ "{$kind}.line_1", __( 'Address', 'surecart' ), $address->line_1 ?? '', 'text', "{$section} address-line1", null, $required ],
		[ "{$kind}.line_2", __( 'Address Line 2', 'surecart' ), $address->line_2 ?? '', 'text', "{$section} address-line2" ],
		[ "{$kind}.city", __( 'City', 'surecart' ), $address->city ?? '', 'text', "{$section} address-level2" ],
		[ "{$kind}.state", __( 'State / Province / Region', 'surecart' ), $address->state ?? '', 'text', "{$section} address-level1" ],
		[ "{$kind}.postal_code", __( 'Postal Code / Zip', 'surecart' ), $address->postal_code ?? '', 'text', "{$section} postal-code" ],
	];
};

$address_keys = [ 'name', 'country', 'line_1', 'line_2', 'city', 'state', 'postal_code' ];
$pick         = static fn( $address ) => array_map( fn( $key ) => (string) ( $address->{$key} ?? '' ), array_combine( $address_keys, $address_keys ) );

$title    = ! empty( $attributes['title'] ) ? $attributes['title'] : __( 'Update Billing Details', 'surecart' );
$shipping = $address_fields( 'shipping_address', $customer->shipping_address ?? null );
// Required as in the classic form, but only while shown: a hidden required field can't be submitted.
$billing = $address_fields(
	'billing_address',
	$customer->billing_address ?? null,
	[
		'required'      => empty( $customer->billing_matches_shipping ),
		'required_bind' => '!context.data.billing_matches_shipping',
	]
);
$tax_id   = [
	[ 'tax_identifier.number_type', __( 'Tax ID Type', 'surecart' ), $customer->tax_identifier->number_type ?? 'other', 'select', '', [
		'other'  => __( 'Tax ID', 'surecart' ),
		'eu_vat' => __( 'EU VAT', 'surecart' ),
		'gb_vat' => __( 'UK VAT', 'surecart' ),
		'ca_gst' => __( 'CA GST', 'surecart' ),
		'au_abn' => __( 'AU ABN', 'surecart' ),
	] ],
	[ 'tax_identifier.number', __( 'Tax ID', 'surecart' ), $customer->tax_identifier->number ?? '', 'text', '' ],
];
$contact  = [
	[ 'first_name', __( 'First Name', 'surecart' ), $customer->first_name ?? '', 'text', 'given-name' ],
	[ 'last_name', __( 'Last Name', 'surecart' ), $customer->last_name ?? '', 'text', 'family-name' ],
	[ 'phone', __( 'Phone', 'surecart' ), $customer->phone ?? '', 'tel', 'tel' ],
];

$data = [
	'first_name'               => (string) ( $customer->first_name ?? '' ),
	'last_name'                => (string) ( $customer->last_name ?? '' ),
	'phone'                    => (string) ( $customer->phone ?? '' ),
	'billing_matches_shipping' => ! empty( $customer->billing_matches_shipping ),
	'shipping_address'         => $pick( $customer->shipping_address ?? null ),
	'billing_address'          => $pick( $customer->billing_address ?? null ),
];
// An empty tax id is rejected by the API, so it is only sent once one exists or is typed.
if ( ! empty( $customer->tax_identifier->number ) ) {
	$data['tax_identifier'] = [
		'number'      => $customer->tax_identifier->number,
		'number_type' => $customer->tax_identifier->number_type ?? 'other',
	];
}

$context = [
	'request'  => [
		'path'   => 'surecart/v1/customers/' . rawurlencode( $customer->id ) . '?expand[]=tax_identifier',
		'method' => 'PATCH',
	],
	'data'     => $data,
	'redirect' => \SureCart::customerDashboard()->url(
		[
			'model'  => 'customer',
			'action' => 'show',
			'id'     => $customer->id,
		]
	),
	'busy'     => false,
	'error'    => '',
];

$render_fields = static function ( array $fields ) {
	foreach ( $fields as $field ) {
		\SureCart::render(
			'customer-dashboard/form-field',
			[
				'name'         => $field[0],
				'label'        => $field[1],
				'value'        => $field[2],
				'type'         => 'select' === $field[3] ? 'text' : $field[3],
				'autocomplete' => $field[4],
				'options'      => $field[5] ?? null,
			] + ( $field[6] ?? [] )
		);
	}
};

return 'file:./view.php';
