<?php

namespace SureCart\Abilities\Abilities;

use SureCart\AIBuilder\ContentVocabulary;
use SureCart\AIBuilder\SiteDesign;
use SureCart\Abilities\Concerns\DescribesContentWorkflow;

/**
 * Get the element vocabulary an AI Content Builder document may use.
 */
class GetContentVocabulary extends AbstractAbility {
	use DescribesContentWorkflow;

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/get-content-vocabulary';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Get Content Vocabulary', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Retrieve every element, attribute, placement rule and limitation available to a SureCart AI Content Builder document. Generated from the installed blocks, so it is exact for this site and version.', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_annotations(): array {
		return array(
			'readonly'    => true,
			'destructive' => false,
			'idempotent'  => true,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_instructions(): string {
		return 'Call this before writing any document, and use only the elements and attributes it returns. It defaults to `format: index` — every element with its attribute *names* — because the full catalogue is ~80 KB of JSON that will not fit in a tool result. Read the index, then call get-content-element for the one or two elements you are about to use, which gives you their types, enums and defaults. Never guess an element or attribute name: this catalogue comes from the blocks actually installed, so anything absent from it does not exist and will be dropped with an error. Narrow the response with `scope` when you only need part of the surface: "product-list" for shop and collection layouts, "product-page" for product templates, "root" for elements that need no SureCart ancestor. Read `design` before styling anything: it is this site\'s own palette, fonts, sizes, spacing and content width, with the exact var() for each, plus `tokens` — suggested values for the four --sc-doc-* identity properties. Use those var() references rather than literal colours or guessed preset names, so the page looks native to the theme and follows it when Global Styles change. Read `rules` and `limits` too — `rules` is the grammar the compiler enforces, and `limits` is what to tell the user is not possible rather than approximating it.' . $this->content_workflow();
	}

	/**
	 * {@inheritDoc}
	 */
	public function check_permission(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_input_schema(): array {
		$vocabulary = new ContentVocabulary();

		return array(
			'type'       => 'object',
			'properties' => array(
				'scope'  => array(
					'type'        => 'string',
					'enum'        => $vocabulary->scopes(),
					'description' => __( 'Return only the elements usable in this scope. Omit for everything.', 'surecart' ),
				),
				'format' => array(
					'type'        => 'string',
					'enum'        => array( 'index', 'full' ),
					'default'     => 'index',
					'description' => __( 'index: every element with its attribute names only — small enough to read. full: every attribute schema too, which is large. Use index, then get-content-element for the one you need.', 'surecart' ),
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_output_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'success'  => array( 'type' => 'boolean' ),
				'elements' => array( 'type' => 'array' ),
				'scopes'   => array( 'type' => 'array' ),
				'rules'    => array( 'type' => 'object' ),
				'limits'   => array( 'type' => 'array' ),
				'design'   => array( 'type' => 'object' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The input data.
	 */
	public function execute( array $input ) {
		$vocabulary = new ContentVocabulary();
		$scope      = sanitize_key( $input['scope'] ?? '' );

		if ( ! empty( $scope ) && ! in_array( $scope, $vocabulary->scopes(), true ) ) {
			return $this->error( 'invalid_scope', __( 'That scope does not exist. Call this ability with no scope to see the available ones.', 'surecart' ) );
		}

		$format = 'full' === ( $input['format'] ?? 'index' ) ? 'full' : 'index';

		return $this->success(
			array(
				'format'   => $format,
				'elements' => 'full' === $format
					? array_values( $vocabulary->all( $scope ) )
					: $vocabulary->index( $scope ),
				'scopes'   => $vocabulary->scopes(),
				'rules'    => $vocabulary->rules(),
				'limits'   => $vocabulary->limits(),
				'design'   => ( new SiteDesign() )->describe(),
			)
		);
	}
}
