<?php

namespace SureCart\CustomerDashboard\Resources;

use SureCart\CustomerDashboard\Markup;
use SureCart\Models\Purchase;

/**
 * The customer's purchases that come with files.
 */
class DownloadResource extends AbstractResource {
	/**
	 * Model class.
	 *
	 * @var string
	 */
	protected $model = Purchase::class;

	/**
	 * Capability noun.
	 *
	 * @var string
	 */
	protected $capability = 'purchase';

	/**
	 * List expands.
	 *
	 * @var string[]
	 */
	protected $list_with = [ 'product', 'product.downloads', 'download.media', 'variant', 'variant.downloads' ];

	/**
	 * Record expands.
	 *
	 * @var string[]
	 */
	protected $with = [ 'customer', 'license', 'product', 'product.downloads', 'download.media', 'variant', 'variant.downloads' ];

	/**
	 * List columns.
	 *
	 * @var string[]
	 */
	protected $columns = [ 'product', 'summary' ];

	/**
	 * Stacked row layout.
	 *
	 * @var array
	 */
	protected $stacked = [
		'title'   => 'product',
		'details' => [ 'summary' ],
		'meta'    => true,
	];

	/**
	 * Empty list icon.
	 *
	 * @var string
	 */
	protected $icon = 'download';

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'download';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Downloads', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function emptyMessage(): string {
		return __( "You don't have any downloads.", 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function query(): array {
		return [
			'downloadable' => true,
			'revoked'      => false,
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function fieldDefinitions(): array {
		return [
			'product'     => [
				'label'  => __( 'Product Name', 'surecart' ),
				'sample' => __( 'Product name', 'surecart' ),
				'render' => fn( $purchase ) => esc_html( $purchase->product->name ?? '' ),
			],
			'summary'     => [
				'label'  => __( 'File Count', 'surecart' ),
				/* translators: %s: number of files */
				'sample' => sprintf( _n( '%s file', '%s files', 2, 'surecart' ), 2 ) . ' • 2 MB',
				'render' => [ $this, 'summary' ],
			],
			'files'       => [
				'label'   => __( 'All Files (with Download buttons)', 'surecart' ),
				'sample'  => __( 'file.zip · Download', 'surecart' ),
				// Editor preview: same markup as download-files.php, with a sample file.
				'preview' => fn() => sprintf(
					'<ul class="sc-customer-files" role="list"><li class="sc-customer-files__file"><span class="sc-customer-files__name">file.zip</span><span class="sc-customer-files__size">2.1 MB</span><span class="sc-button sc-button--standard sc-button--default sc-button--small sc-button--has-label sc-button-reset sc-customer-files__download"><span class="sc-button__label">%s</span></span></li></ul>',
					esc_html__( 'Download', 'surecart' )
				),
				'render'  => fn( $purchase ) => Markup::view(
					'customer-dashboard/download-files',
					[
						'downloads'   => $this->downloads( $purchase ),
						'customer_id' => is_object( $purchase->customer ?? null ) ? ( $purchase->customer->id ?? '' ) : (string) ( $purchase->customer ?? '' ),
					]
				),
			],
			'license_key' => [
				'label'  => __( 'License Key', 'surecart' ),
				'sample' => 'XXXX-XXXX-XXXX-XXXX',
				'render' => fn( $purchase ) => empty( $purchase->license->key ) ? '' : '<code>' . esc_html( $purchase->license->key ) . '</code>',
			],
		];
	}

	/**
	 * Revoked purchases have nothing to open.
	 *
	 * @param object $purchase Purchase.
	 *
	 * @return string
	 */
	public function url( $purchase ): string {
		return empty( $purchase->revoked ) ? parent::url( $purchase ) : '';
	}

	/**
	 * The purchase's live files: the variant's own when it has any, else the product's.
	 *
	 * @param object $purchase Purchase.
	 *
	 * @return array
	 */
	public function downloads( $purchase ): array {
		$active  = fn( $downloads ) => array_values( array_filter( (array) $downloads, fn( $download ) => empty( $download->archived ) ) );
		$variant = $active( $purchase->variant->downloads->data ?? [] );
		$has_own = ! empty( $purchase->variant->downloads_enabled ) && $variant;

		return $has_own ? $variant : $active( $purchase->product->downloads->data ?? [] );
	}

	/**
	 * "2 files • 4 MB".
	 *
	 * @param object $purchase Purchase.
	 *
	 * @return string
	 */
	public function summary( $purchase ): string {
		$downloads = $this->downloads( $purchase );
		$bytes     = array_sum( array_map( fn( $download ) => (int) ( $download->media->byte_size ?? 0 ), $downloads ) );
		/* translators: %s: number of files */
		$text = sprintf( _n( '%s file', '%s files', count( $downloads ), 'surecart' ), count( $downloads ) );

		return esc_html( $bytes ? $text . ' • ' . Markup::bytes( (int) $bytes ) : $text );
	}
}
