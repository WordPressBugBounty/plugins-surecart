<?php

namespace SureCart\Concerns;

use SureCart\Rest\BatchesRestServiceProvider;

/**
 * The read gate for batch operations, shared by the two routes that can hand
 * them to a client.
 *
 * `/batch_operations` returns them directly; `/batches` embeds them whenever
 * the caller expands `batch_operations`, and query params are forwarded to the
 * platform verbatim. Both routes must apply the same rule, and neither may
 * return an expanded `batch`, or the expand is a way around the gate.
 */
trait ReadsBatchOperations {
	/**
	 * Whether the current user could have created (and so may read) the operation.
	 *
	 * @param object|array $operation Batch operation (model or array shape).
	 *
	 * @return bool
	 */
	protected function currentUserCanReadOperation( $operation ) {
		$method = is_object( $operation ) ? ( $operation->http_method ?? '' ) : ( $operation['http_method'] ?? '' );
		$path   = is_object( $operation ) ? ( $operation->path ?? '' ) : ( $operation['path'] ?? '' );

		$cap = BatchesRestServiceProvider::requiredCapabilityFor( (string) $method, (string) $path );

		return $cap && current_user_can( $cap );
	}

	/**
	 * Replace an expanded `batch` on an operation with its id.
	 *
	 * An expanded batch can embed its sibling operations, which never pass
	 * through {@see currentUserCanReadOperation()}, so `batch.batch_operations`
	 * would be a way around the gate on either route.
	 *
	 * @param mixed $operation Batch operation (model, object or array shape).
	 *
	 * @return mixed The operation, with `batch` reduced to an id.
	 */
	protected function collapseExpandedBatch( $operation ) {
		$batch = is_array( $operation ) ? ( $operation['batch'] ?? null ) : ( is_object( $operation ) ? ( $operation->batch ?? null ) : null );
		if ( ! is_array( $batch ) && ! is_object( $batch ) ) {
			return $operation;
		}

		$id = is_object( $batch ) ? ( $batch->id ?? null ) : ( $batch['id'] ?? null );
		if ( is_array( $operation ) ) {
			$operation['batch'] = $id;
		} else {
			$operation->batch = $id;
		}

		return $operation;
	}
}
