<?php

namespace SureCart\Abilities\Abilities;

use SureCart\AIBuilder\ContentService;
use SureCart\Abilities\Concerns\DescribesContentWorkflow;

/**
 * Delete a page built with the AI Content Builder.
 */
class DeleteContent extends AbstractAbility {
	use DescribesContentWorkflow;

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/delete-content';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Delete Content', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Delete a page built with the SureCart AI Content Builder. Moves it to the trash by default so it can be restored.', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_annotations(): array {
		return array(
			'readonly'    => false,
			'destructive' => true,
			'idempotent'  => false,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_instructions(): string {
		return 'Use this to clean up a scratch page you created while testing, so you never leave a merchant with an orphan draft to find. Prefer `preview-content`, which renders the document, over creating a throwaway page in the first place — it answers the same questions and writes nothing. Trash rather than force-delete unless the merchant asks for permanent removal; a trashed page is recoverable and a deleted one is not.' . $this->content_workflow();
	}

	/**
	 * {@inheritDoc}
	 */
	public function check_permission(): bool {
		return current_user_can( 'delete_pages' );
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
					'description' => __( 'The stable id of the page to delete.', 'surecart' ),
				),
				'force'       => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => __( 'Delete permanently instead of trashing. Only when the merchant has asked for it.', 'surecart' ),
				),
				'confirm'     => array(
					'type'        => 'boolean',
					'description' => __( 'Warning: this removes the page and the document on it. Tell the user which page you are about to delete and set confirm to true only after they agree.', 'surecart' ),
				),
			),
			'required'   => array( 'document_id', 'confirm' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_output_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'success'     => array( 'type' => 'boolean' ),
				'document_id' => array( 'type' => 'string' ),
				'page_id'     => array( 'type' => 'integer' ),
				'trashed'     => array( 'type' => 'boolean' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The input data.
	 */
	public function execute( array $input ) {
		if ( empty( $input['confirm'] ) ) {
			return $this->error( 'confirmation_required', __( 'Warning: this removes the page and the document on it. Please set confirm to true to proceed.', 'surecart' ) );
		}

		$content = new ContentService();
		$page_id = $content->findPage( sanitize_key( $input['document_id'] ?? '' ) );
		$denied  = $page_id ? $this->forbid_unless_can( 'delete_post', (int) $page_id ) : null;

		if ( $denied ) {
			return $denied;
		}

		$result = $content->delete(
			$input['document_id'] ?? '',
			! empty( $input['force'] )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->success( $result );
	}
}
