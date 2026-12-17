<?php

namespace SureCart\Abilities\Abilities;

/**
 * Bulk update multiple products in one call.
 *
 * Composes UpdateProduct so field support and sanitization stay
 * single-sourced — any field added there is bulk-editable here.
 */
class BulkUpdateProducts extends AbstractAbility {

	/**
	 * Seconds of processing allowed per call. Updates run sequentially
	 * against the API, so instead of capping the item count we stop
	 * before typical PHP timeouts and return the rest as `remaining`
	 * for a follow-up call.
	 *
	 * @var int Time in seconds
	 */
	protected $time_budget = 20;

	/**
	 * The single-product update ability used per item.
	 *
	 * @var \SureCart\Abilities\Abilities\UpdateProduct
	 */
	private $update_product;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->update_product = new UpdateProduct();
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/bulk-update-products';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Bulk Update Products', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Update multiple SureCart products in a single call. Each entry needs a product ID plus the fields to change; omitted fields remain unchanged. Items are processed independently — a processing failure on one product does not stop the rest.', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_annotations(): array {
		return array(
			'readonly'    => false,
			'destructive' => false,
			// stock_adjustment is relative, so a retried call adjusts stock twice.
			'idempotent'  => false,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_instructions(): string {
		return 'Use this instead of repeated update-product calls when changing two or more products. Before calling, confirm the list of products and the changes with the user — especially status or slug changes, which affect product visibility and URLs. Each entry supports the same fields as update-product and MUST include an id — a schema-invalid entry rejects the whole call before anything is applied. To apply the same change to many products, repeat the fields in each entry. Each product ID may appear only once — merge all changes for a product into a single entry. Any number of products can be submitted: as many as fit in the time budget are processed per call, and any not reached are returned in "remaining" — resubmit that array as-is to continue until it is empty. Do not resubmit items already processed: stock_adjustment is relative and would be applied again. Processing failures (e.g. a product not found) are isolated per item, so check the per-item results: some items may fail while others succeed. success is false only when no product was updated; when it is true, fix and resubmit only the failed items. Whenever remaining_count is above zero, continue with remaining regardless of success. To archive products, use archive-product instead.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function check_permission(): bool {
		return $this->update_product->check_permission();
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_input_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'updates' => array(
					'type'        => 'array',
					'description' => __( 'The product updates to apply. Each item requires an ID and at least one field to change.', 'surecart' ),
					'minItems'    => 1,
					'items'       => $this->update_product->get_input_schema(),
				),
			),
			'required'   => array( 'updates' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_output_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'success'         => array(
					'type'        => 'boolean',
					'description' => __( 'True if at least one product was updated. Check failed_count and results for per-item failures.', 'surecart' ),
				),
				'updated_count'   => array( 'type' => 'integer' ),
				'failed_count'    => array( 'type' => 'integer' ),
				'remaining_count' => array( 'type' => 'integer' ),
				'remaining'       => array(
					'type'        => 'array',
					'description' => __( 'Updates not processed within this call\'s time budget. Resubmit this array to continue.', 'surecart' ),
					'items'       => array( 'type' => 'object' ),
				),
				'results'         => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'id'      => array( 'type' => 'string' ),
							'success' => array( 'type' => 'boolean' ),
							'name'    => array( 'type' => 'string' ),
							'error'   => array( 'type' => 'string' ),
						),
					),
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The input data.
	 */
	public function execute( array $input ) {
		$updates = $this->parse_json_or_array( $input['updates'] ?? null );

		if ( empty( $updates ) ) {
			return $this->error( 'missing_updates', __( 'An array of product updates is required.', 'surecart' ) );
		}

		$updates = array_values( $updates );

		// A repeated ID would apply a relative stock_adjustment twice. Compare IDs as
		// UpdateProduct sanitizes them, case-folded since the API matches case-insensitively.
		$seen       = array();
		$duplicates = array();
		foreach ( $updates as $update ) {
			$id = is_array( $update ) && is_string( $update['id'] ?? null ) ? sanitize_text_field( $update['id'] ) : '';
			if ( '' === $id ) {
				continue;
			}
			$key = strtolower( $id );
			if ( isset( $seen[ $key ] ) ) {
				$duplicates[ $key ] = $id;
			}
			$seen[ $key ] = true;
		}
		if ( ! empty( $duplicates ) ) {
			/* translators: %s: comma-separated list of product IDs */
			return $this->error( 'duplicate_ids', sprintf( __( 'Each product may appear only once. Merge the changes for: %s', 'surecart' ), implode( ', ', $duplicates ) ) );
		}

		$started_at    = microtime( true );
		$results       = array();
		$remaining     = array();
		$updated_count = 0;
		$failed_count  = 0;

		foreach ( $updates as $index => $update ) {
			// Out of time budget: hand the rest back instead of risking a mid-request timeout.
			if ( microtime( true ) - $started_at > $this->time_budget ) {
				$remaining = array_slice( $updates, $index );
				break;
			}

			if ( ! is_array( $update ) ) {
				++$failed_count;
				$results[] = array(
					'id'      => '',
					'success' => false,
					'error'   => __( 'Each update must be an object with an ID and fields to change.', 'surecart' ),
				);
				continue;
			}

			$id     = sanitize_text_field( $update['id'] ?? '' );
			$result = $this->update_product->execute( $update );

			if ( is_wp_error( $result ) ) {
				++$failed_count;
				$results[] = array(
					'id'      => $id,
					'success' => false,
					'error'   => $this->extract_detailed_error( $result )->get_error_message(),
				);
				continue;
			}

			++$updated_count;
			$results[] = array(
				'id'      => $id,
				'success' => true,
				'name'    => $result['product']['name'] ?? '',
			);
		}

		return $this->success(
			array(
				// False only when nothing was applied; true on partial failure so a
				// caller doesn't resubmit applied items and double a stock_adjustment.
				'success'         => $updated_count > 0,
				'updated_count'   => $updated_count,
				'failed_count'    => $failed_count,
				'remaining_count' => count( $remaining ),
				'remaining'       => $remaining,
				'results'         => $results,
			)
		);
	}
}
