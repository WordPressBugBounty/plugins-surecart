<?php

namespace SureCart\CustomerDashboard\Resources;

use SureCart\CustomerDashboard\Markup;
use SureCart\Models\License;

/**
 * The customer's license keys.
 */
class LicenseResource extends AbstractResource {
	/**
	 * Model class.
	 *
	 * @var string
	 */
	protected $model = License::class;

	/**
	 * Capability noun.
	 *
	 * @var string
	 */
	protected $capability = 'license';

	/**
	 * List expands.
	 *
	 * @var string[]
	 */
	protected $list_with = [ 'purchase', 'purchase.product' ];

	/**
	 * Record expands.
	 *
	 * @var string[]
	 */
	protected $with = [ 'purchase', 'purchase.product' ];

	/**
	 * List columns.
	 *
	 * @var string[]
	 */
	protected $columns = [ 'product', 'key', 'status', 'activations' ];

	/**
	 * Stacked row layout.
	 *
	 * @var array
	 */
	protected $stacked = [
		'title'   => 'product',
		'details' => [ 'status', 'activations' ],
	];

	/**
	 * Empty list icon.
	 *
	 * @var string
	 */
	protected $icon = 'key';

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'license';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Licenses', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function emptyMessage(): string {
		return __( "You don't have any licenses.", 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function fieldDefinitions(): array {
		return [
			'product'     => [
				'label'  => __( 'Product Name', 'surecart' ),
				'sample' => __( 'Product name', 'surecart' ),
				'render' => fn( $license ) => esc_html( $license->purchase->product->name ?? '' ),
			],
			'key'         => [
				'label'   => __( 'License Key', 'surecart' ),
				'sample'  => 'XXXX-XXXX-XXXX-XXXX',
				'preview' => fn() => $this->key( (object) [ 'key' => 'XXXX-XXXX-XXXX-XXXX' ] ),
				'render'  => [ $this, 'key' ],
			],
			'status'      => [
				'label'  => __( 'License Status', 'surecart' ),
				'sample' => __( 'Active', 'surecart' ),
				'badge'  => 'success',
				'render' => [ $this, 'status' ],
			],
			'activations' => [
				'label'  => __( 'Activations Count', 'surecart' ),
				/* translators: 1: activations used, 2: activation limit */
				'sample' => sprintf( __( '%1$s of %2$s Activations Used', 'surecart' ), 1, 3 ),
				'render' => function ( $license ) {
					$limit = ! empty( $license->activation_limit ) ? (string) $license->activation_limit : '∞';
					/* translators: 1: activations used, 2: activation limit */
					return esc_html( sprintf( __( '%1$s of %2$s Activations Used', 'surecart' ), (int) ( $license->activation_count ?? 0 ), $limit ) );
				},
			],
			'date'        => [
				'label'  => __( 'Date', 'surecart' ),
				'sample' => date_i18n( get_option( 'date_format' ) ),
				'render' => fn( $license ) => esc_html( $license->created_at_date ?? '' ),
			],
			'mode'        => [
				'label'  => __( 'Test Mode Badge', 'surecart' ),
				'sample' => __( 'Test Mode', 'surecart' ),
				'badge'  => 'warning',
				'render' => fn( $license ) => false === ( $license->live_mode ?? true ) ? Markup::badge( __( 'Test Mode', 'surecart' ), 'warning' ) : '',
			],
		];
	}

	/**
	 * License key with a copy button.
	 *
	 * @param object $license License.
	 *
	 * @return string
	 */
	public function key( $license ): string {
		if ( empty( $license->key ) ) {
			return '';
		}

		return sprintf(
			'<span class="sc-customer-copy" data-wp-interactive=\'{ "namespace": "surecart/customer-dashboard" }\' %s><code class="sc-customer-license-key">%s</code><button type="button" class="sc-button sc-button--standard sc-button--default sc-button--small sc-button--has-label sc-button-reset" data-wp-on--click="actions.copy"><span class="sc-button__label" data-wp-text="state.copyLabel">%s</span></button><span class="sc-screen-reader-text" role="status" data-wp-text="state.copyStatus"></span></span>',
			wp_interactivity_data_wp_context(
				[
					'copyText'    => $license->key,
					'copied'      => false,
					'copyAttempt' => 0,
				]
			),
			esc_html( $license->key ),
			esc_html__( 'Copy', 'surecart' )
		);
	}

	/**
	 * License status badge.
	 *
	 * @param object $license License.
	 *
	 * @return string
	 */
	public function status( $license ): string {
		$statuses = [
			'active'   => [ __( 'Active', 'surecart' ), 'success' ],
			'revoked'  => [ __( 'Revoked', 'surecart' ), 'danger' ],
			'inactive' => [ __( 'Not Activated', 'surecart' ), 'info' ],
		];

		[ $label, $type ] = $statuses[ $license->status ?? '' ] ?? [ (string) ( $license->status ?? '' ), 'info' ];
		return Markup::badge( $label, $type );
	}
}
