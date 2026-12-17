<?php

namespace SureCart\CustomerDashboard\Resources;

use SureCart\CustomerDashboard\Markup;
use SureCart\Models\Purchase;

/**
 * Files of the download being viewed, one row each, so name, size, version and button
 * are separate blocks.
 */
class FileResource extends AbstractResource {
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
	 * List columns.
	 *
	 * @var string[]
	 */
	protected $columns = [ 'name', 'size', 'version' ];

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
		return 'download_file';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Files', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function emptyMessage(): string {
		return __( "You don't have any downloads.", 'surecart' );
	}

	/**
	 * Files of the download on screen. DownloadResource::record() already checks ownership.
	 *
	 * @param array $args List args; needs `download_ids`, set when the list shows only the current record's items.
	 *
	 * @return array|\WP_Error
	 */
	public function items( array $args ) {
		$downloads = \SureCart::customerDashboard()->resources()->get( 'download' );
		$purchase  = ! empty( $args['download_ids'] ) && $downloads ? $downloads->record() : null;

		if ( is_wp_error( $purchase ) ) {
			return $purchase;
		}
		if ( ! $purchase || ! $downloads instanceof DownloadResource ) {
			return $this->page( [], 1, 0 );
		}

		$customer_id = is_object( $purchase->customer ?? null ) ? ( $purchase->customer->id ?? '' ) : (string) ( $purchase->customer ?? '' );
		$files       = [];
		foreach ( $downloads->downloads( $purchase ) as $download ) {
			if ( empty( $download->media->id ) ) {
				continue;
			}
			// A copy, so the purchase record cached for other blocks stays untouched.
			$file              = clone $download;
			$file->customer_id = $customer_id;
			$files[]           = $file;
		}

		return $this->page( $files, 1, 1 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function title( $item ): string {
		return (string) ( $item->media->filename ?? $item->name ?? '' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function fieldDefinitions(): array {
		return [
			'name'    => [
				'label'  => __( 'File Name', 'surecart' ),
				'sample' => 'file.zip',
				'render' => fn( $file ) => esc_html( $this->title( $file ) ),
			],
			'size'    => [
				'label'  => __( 'File Size', 'surecart' ),
				'sample' => '2.1 MB',
				'render' => fn( $file ) => esc_html( Markup::bytes( (int) ( $file->media->byte_size ?? 0 ) ) ),
			],
			'version' => [
				'label'  => __( 'Version', 'surecart' ),
				'sample' => 'v1.0.0',
				'badge'  => 'primary',
				'render' => fn( $file ) => empty( $file->media->release_json->version ) ? '' : sprintf( '<span class="sc-tag sc-tag--primary sc-tag--small sc-customer-files__version">%s</span>', esc_html( 'v' . $file->media->release_json->version ) ),
			],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function actionDefinitions(): array {
		return [
			'download' => [
				'label'               => __( 'Download', 'surecart' ),
				'visible'             => fn( $file ) => ! empty( $file->customer_id ) && ! empty( $file->media->id ),
				// Fetch a signed link (valid 60s) on click, then follow it.
				'request'             => fn( $file ) => [
					'path'   => add_query_arg( 'expose_for', 60, 'surecart/v1/customers/' . rawurlencode( $file->customer_id ) . '/expose/' . rawurlencode( $file->media->id ) ),
					'method' => 'GET',
				],
				'follow_response_url' => true,
			],
		];
	}
}
