<?php

namespace SureCart\Controllers\Rest;

use SureCart\Concerns\ReadsBatchOperations;
use SureCart\Models\Batch;
use SureCart\Rest\BatchesRestServiceProvider;

/**
 * Handle Batch API requests through the REST proxy.
 */
class BatchesController extends RestController {
	use ReadsBatchOperations;

	/**
	 * Class to make the requests.
	 *
	 * @var string
	 */
	protected $class = Batch::class;

	/**
	 * Resource slug for the dynamic list filter hooks.
	 *
	 * @var string
	 */
	protected $resource = 'batches';

	/**
	 * Create a batch from the operations the permission check approved.
	 *
	 * The payload is built from the operations the permission check read, so
	 * nothing else in the request reaches the platform. The platform lets query
	 * params override the body, so only `expand` is forwarded from the query.
	 *
	 * @param \WP_REST_Request $request Rest Request.
	 *
	 * @return \SureCart\Models\Batch|\WP_Error
	 */
	public function create( \WP_REST_Request $request ) {
		$model = $this->middleware( new $this->class(), $request );
		if ( is_wp_error( $model ) ) {
			return $model;
		}

		$query = array_intersect_key( $this->forwardableQueryParams( $request ), [ 'expand' => true ] );

		return $model->where( $query )->create(
			[
				'batch_operations' => BatchesRestServiceProvider::operationsFrom( $request ),
			]
		);
	}

	/**
	 * List batches, redacting operations the caller may not read.
	 *
	 * Batches have no owner on the platform, so any batch user sees every
	 * batch; the per-operation redaction is what keeps the sensitive bodies out.
	 *
	 * @param \WP_REST_Request $request Rest Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function index( \WP_REST_Request $request ) {
		$response = parent::index( $request );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$response->set_data( array_map( [ $this, 'redactBatchOperations' ], (array) $response->get_data() ) );

		return $response;
	}

	/**
	 * Find a batch, redacting operations the caller may not read.
	 *
	 * A batch response carries every sub-operation's body, which can include
	 * customer PII. Batches have no owner on the platform to check against, so
	 * the route's capability gate plus this redaction is what protects them.
	 *
	 * @param \WP_REST_Request $request Rest Request.
	 *
	 * @return \SureCart\Models\Batch|\WP_Error
	 */
	public function find( \WP_REST_Request $request ) {
		$batch = parent::find( $request );
		if ( is_wp_error( $batch ) ) {
			return $batch;
		}

		return $this->redactBatchOperations( $batch );
	}

	/**
	 * Drop the embedded operations the caller may not read.
	 *
	 * `batch_operations` is absent unless the caller expanded it, and arrives
	 * either as a plain list or wrapped in the platform's
	 * `{ data, pagination }` collection envelope.
	 *
	 * @param mixed $batch Batch model from the platform response.
	 *
	 * @return mixed The batch, with unreadable operations removed.
	 */
	protected function redactBatchOperations( $batch ) {
		if ( ! is_a( $batch, Batch::class ) ) {
			return $batch;
		}

		$operations = $batch->batch_operations;
		if ( empty( $operations ) ) {
			return $batch;
		}

		if ( is_object( $operations ) && isset( $operations->data ) ) {
			$operations->data        = $this->readableOperations( (array) $operations->data );
			$batch->batch_operations = $operations;
		} elseif ( is_array( $operations ) && isset( $operations['data'] ) && is_array( $operations['data'] ) ) {
			$operations['data']      = $this->readableOperations( $operations['data'] );
			$batch->batch_operations = $operations;
		} elseif ( is_array( $operations ) ) {
			$batch->batch_operations = $this->readableOperations( $operations );
		}

		return $batch;
	}

	/**
	 * Keep only the operations the caller may read.
	 *
	 * A scalar entry is an id from an unexpanded list, which holds nothing to
	 * redact, so it stays. A kept operation's expanded `batch` is reduced to
	 * its id, or `batch_operations.batch.batch_operations` would bring the
	 * redacted siblings back.
	 *
	 * @param array $operations Batch operations.
	 *
	 * @return array
	 */
	protected function readableOperations( array $operations ): array {
		$readable = array_filter(
			$operations,
			function ( $operation ) {
				if ( ! is_array( $operation ) && ! is_object( $operation ) ) {
					return true;
				}
				return $this->currentUserCanReadOperation( $operation );
			}
		);

		return array_values( array_map( [ $this, 'collapseExpandedBatch' ], $readable ) );
	}
}
