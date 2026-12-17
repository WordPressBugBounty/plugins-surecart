<?php

namespace SureCart\Abilities\Abilities;

use SureCart\AIBuilder\ContentVocabulary;
use SureCart\Abilities\Concerns\DescribesContentWorkflow;

/**
 * Get one AI Content Builder element's full attribute schema.
 */
class GetContentElement extends AbstractAbility {
	use DescribesContentWorkflow;

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/get-content-element';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Get Content Element', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Retrieve one SureCart AI Content Builder element in full: every attribute with its type, allowed values, default and description, plus where the element is legal.', 'surecart' );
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
		return 'The drill-down half of the vocabulary: browse with get-content-vocabulary, then call this for each element you are about to use. Pass several tags at once in `tags` rather than one call per element. Read `enum` before setting a value — some attributes only mean something as one of a few literals, and a plausible-looking alternative is accepted silently and then ignored by the renderer. Read `ancestors` before placing the element, and `repeats` to know whether its contents render once or once per product.' . $this->content_workflow();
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
		return array(
			'type'       => 'object',
			'properties' => array(
				'tags' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => __( 'Element tags, for example ["sc-product-list","sc-product-title"].', 'surecart' ),
				),
				'tag'  => array(
					'type'        => 'string',
					'description' => __( 'One element tag. Shorthand for tags with a single entry.', 'surecart' ),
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
				'unknown'  => array( 'type' => 'array' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The input data.
	 */
	public function execute( array $input ) {
		$tags = array_merge( (array) ( $input['tags'] ?? array() ), (array) ( $input['tag'] ?? array() ) );
		$tags = array_unique( array_filter( array_map( 'sanitize_text_field', $tags ) ) );

		if ( empty( $tags ) ) {
			return $this->error( 'missing_tags', __( 'At least one element tag is required.', 'surecart' ) );
		}

		$vocabulary = new ContentVocabulary();
		$elements   = array();
		$unknown    = array();

		foreach ( $tags as $tag ) {
			$element = $vocabulary->get( $tag );

			if ( $element ) {
				$element['attributes'] = array_values( $element['attributes'] );
				$elements[]            = $element;
				continue;
			}

			$unknown[] = $tag;
		}

		return $this->success(
			array(
				'elements' => $elements,
				'unknown'  => $unknown,
			)
		);
	}
}
