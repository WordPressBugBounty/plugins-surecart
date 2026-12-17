<?php

namespace SureCart\CustomerDashboard\Resources;

use SureCart\Models\Activation;

/**
 * A license's activations, listed on the license screen.
 */
class ActivationResource extends AbstractResource {
	/**
	 * Model class.
	 *
	 * @var string
	 */
	protected $model = Activation::class;

	/**
	 * Capability noun.
	 *
	 * @var string
	 */
	protected $capability = 'activation';

	/**
	 * List columns.
	 *
	 * @var string[]
	 */
	protected $columns = [ 'date', 'name', 'fingerprint' ];

	/**
	 * Empty list icon.
	 *
	 * @var string
	 */
	protected $icon = 'monitor';

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'activation';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Activations', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function emptyMessage(): string {
		return __( 'No activations present.', 'surecart' );
	}

	/**
	 * Activations are scoped by license, not customer: read_sc_activations checks the licenses.
	 *
	 * @param array $args List args; needs `license_ids`.
	 *
	 * @return array|\WP_Error
	 */
	public function items( array $args ) {
		return $this->memo(
			'items:' . md5( wp_json_encode( $args ) ),
			function () use ( $args ) {
				if ( empty( $args['license_ids'] ) ) {
					return $this->page( [], 1, 0 );
				}

				$query = [
					'license_ids' => array_values( (array) $args['license_ids'] ),
					'page'        => $args['page'] ?? 1,
					'per_page'    => $args['per_page'] ?? 10,
				];

				if ( ! current_user_can( 'read_sc_activations', $query ) ) {
					return $this->forbidden();
				}

				return $this->fetch( $query );
			}
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function fieldDefinitions(): array {
		return [
			'date'        => [
				'label'  => __( 'Date', 'surecart' ),
				'sample' => date_i18n( get_option( 'date_format' ) ),
				'render' => fn( $activation ) => esc_html( $activation->created_at_date ?? '' ),
			],
			'name'        => [
				'label'  => __( 'Name', 'surecart' ),
				'sample' => 'example.com',
				'render' => fn( $activation ) => esc_html( $activation->name ?? '' ),
			],
			'fingerprint' => [
				'label'  => __( 'Fingerprint', 'surecart' ),
				'sample' => 'a1b2c3',
				'render' => fn( $activation ) => esc_html( $activation->fingerprint ?? '' ),
			],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function actionDefinitions(): array {
		return [
			'remove' => [
				'label'   => __( 'Delete Activation', 'surecart' ),
				'visible' => fn( $activation ) => ! empty( $activation->id ),
				'confirm' => __( 'Are you sure you want to delete activation?', 'surecart' ),
				'request' => fn( $activation ) => [
					'path'   => 'surecart/v1/activations/' . rawurlencode( $activation->id ),
					'method' => 'DELETE',
				],
			],
		];
	}
}
