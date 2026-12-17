<?php

namespace SureCart\Abilities\Abilities;

use SureCart\AIBuilder\ContentCompiler;
use SureCart\AIBuilder\ContentService;
use SureCart\Abilities\Concerns\DescribesContentWorkflow;

/**
 * Change part of an AI Content Builder document without resending all of it.
 */
class PatchContent extends AbstractAbility {
	use DescribesContentWorkflow;

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/patch-content';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Patch Content', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Edit an existing AI Content Builder document by replacing exact strings in it, the way a file editor does. Use this for every change after the first apply-content: it avoids resending the whole document, and it keeps a change to one section from rewriting the rest.', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_annotations(): array {
		return array(
			'readonly'    => false,
			'destructive' => false,
			'idempotent'  => false,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_instructions(): string {
		return 'Read the current document with list-content and copy old_str out of what it returns. A document is reformatted when it is stored, so the indentation you last sent is usually not the indentation on disk — matching against your own draft is the most common reason an edit is rejected.

Each old_str has to appear exactly once. When a string repeats — a class name, a closing tag — extend it with the lines around it until it is unique rather than sending the shortest match. All edits in one call either apply together or none do, so a rejected edit leaves the page exactly as it was.

Send several edits in one call when you are making several changes: it is one validation pass, and the page is never left half-updated between them. To insert new markup, anchor on a string that is already there and repeat it inside new_str.

Read `problems` the same way as on apply-content: it is written for you to act on, not to quote at the merchant. This never changes the page status, so a published page stays published — say what changed and let them look.' . $this->content_workflow();
	}

	/**
	 * {@inheritDoc}
	 */
	public function check_permission(): bool {
		return current_user_can( 'publish_pages' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_input_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'document_id' => array(
					'type'        => 'string',
					'description' => __( 'The id the document was applied under.', 'surecart' ),
				),
				'edits'       => array(
					'type'        => 'array',
					'description' => __( 'The replacements to make, in order.', 'surecart' ),
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'old_str' => array(
								'type'        => 'string',
								'description' => __( 'The exact text to replace. Must appear exactly once in the stored document.', 'surecart' ),
							),
							'new_str' => array(
								'type'        => 'string',
								'description' => __( 'What to put in its place. Empty deletes the text.', 'surecart' ),
							),
						),
						'required'   => array( 'old_str' ),
					),
				),
				'destination' => array(
					'type'        => 'string',
					'enum'        => ContentCompiler::destinations(),
					'description' => __( 'Only needed to correct the destination this document was applied with. It is remembered from apply-content, so normally leave it out.', 'surecart' ),
				),
			),
			'required'   => array( 'document_id', 'edits' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_output_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'success'      => array( 'type' => 'boolean' ),
				'document_id'  => array( 'type' => 'string' ),
				'page_id'      => array( 'type' => 'integer' ),
				'edits'        => array(
					'type'        => 'integer',
					'description' => __( 'How many replacements were applied.', 'surecart' ),
				),
				'bytes_before' => array( 'type' => 'integer' ),
				'bytes_after'  => array( 'type' => 'integer' ),
				'url'          => array( 'type' => 'string' ),
				'edit_url'     => array( 'type' => 'string' ),
				'problems'     => array( 'type' => 'array' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The input data.
	 */
	public function execute( array $input ) {
		$content = new ContentService();
		$page_id = $content->findPage( sanitize_key( $input['document_id'] ?? '' ) );
		$denied  = $page_id ? $this->forbid_unless_can( 'edit_post', (int) $page_id ) : null;

		if ( $denied ) {
			return $denied;
		}

		$result = $content->patch(
			$input['document_id'] ?? '',
			$input['edits'] ?? array(),
			$input['destination'] ?? null
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->success( $result );
	}
}
