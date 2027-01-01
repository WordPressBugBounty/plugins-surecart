<?php

namespace SureCart\Controllers\Rest;

/**
 * Handle direct upload (blob) requests through the REST API.
 */
class DirectUploadController extends RestController {
	/**
	 * Create the blob on the platform and return its S3 upload details.
	 *
	 * @param \WP_REST_Request $request Rest Request.
	 *
	 * @return object|\WP_Error
	 */
	public function create( \WP_REST_Request $request ) {
		$blob = array_intersect_key(
			(array) $request->get_param( 'blob' ),
			array_flip( [ 'filename', 'byte_size', 'checksum', 'content_type' ] )
		);

		// keep the blob nested: top-level strings get urlencoded, which would mangle the checksum.
		return \SureCart::request(
			'direct_upload/' . $request->get_param( 'service' ),
			[
				'method' => 'POST',
				'body'   => [
					'blob' => $blob,
				],
			]
		);
	}
}
