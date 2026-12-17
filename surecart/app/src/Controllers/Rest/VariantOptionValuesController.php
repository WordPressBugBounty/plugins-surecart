<?php

namespace SureCart\Controllers\Rest;

/**
 * Serves the store's variant option names and values from the local sync table.
 */
class VariantOptionValuesController extends RestController {
	/**
	 * List every option name with its values, for the block editor's filter picker.
	 *
	 * @param \WP_REST_Request $request Rest Request.
	 *
	 * @return \WP_REST_Response
	 */
	public function index( \WP_REST_Request $request ) {
		return rest_ensure_response( \SureCart::variantOptionFilters()->catalog() );
	}
}
