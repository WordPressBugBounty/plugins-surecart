<?php

namespace SureCart\Abilities\Abilities;

use SureCart\AIBuilder\ContentService;
use SureCart\Abilities\Concerns\DescribesContentWorkflow;

/**
 * List the pages built with the AI Content Builder, and read one back.
 */
class ListContent extends AbstractAbility {
	use DescribesContentWorkflow;

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/list-content';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'List Content', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'List every page built with the SureCart AI Content Builder. Pass a document_id to read that page\'s document back in full.', 'surecart' );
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
		return 'Use this to find an existing page before changing it. Without a document_id it also returns `store_pages` — the checkout, customer dashboard, shop and cart pages SureCart points at — so a redesign can adopt them through apply-content\'s page_id rather than replace them, and to read its current document so an edit builds on what is actually live rather than on a remembered version. Reuse the document_id it returns with apply-content to replace that page instead of creating another. Each page reports the destination it was applied with, and `problems` is checked against that destination — pass the same destination to preview-content and apply-content, or a product-template document will be judged as a page and every element that needs the product wrapper will be reported as misplaced.' . $this->content_workflow();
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
				'document_id' => array(
					'type'        => 'string',
					'description' => __( 'Read back this one document in full. Omit to list them all.', 'surecart' ),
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
				'success'     => array( 'type' => 'boolean' ),
				'pages'       => array( 'type' => 'array' ),
				'store_pages' => array( 'type' => 'object' ),
				'document'    => array( 'type' => 'string' ),
				'destination' => array( 'type' => 'string' ),
				'problems'    => array( 'type' => 'array' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The input data.
	 */
	public function execute( array $input ) {
		$content     = new ContentService();
		$document_id = sanitize_key( $input['document_id'] ?? '' );

		if ( empty( $document_id ) ) {
			$pages = array_filter(
				$content->listPages(),
				fn( $page ) => current_user_can( 'edit_post', $page['page_id'] )
			);

			return $this->success(
				array(
					'pages'       => array_values( $pages ),
					'store_pages' => $this->storePages(),
				)
			);
		}

		$page_id = $content->findPage( $document_id );

		if ( empty( $page_id ) ) {
			return $this->error( 'not_found', __( 'No page carries that document_id.', 'surecart' ) );
		}

		$forbidden = $this->forbid_unless_can( 'edit_post', $page_id );

		if ( $forbidden ) {
			return $forbidden;
		}

		$document    = $content->read( $page_id );
		$destination = $content->destination( $page_id );

		return $this->success(
			array(
				'pages'       => array(
					array(
						'document_id' => $document_id,
						'page_id'     => $page_id,
						'title'       => get_the_title( $page_id ),
						'status'      => get_post_status( $page_id ),
						'destination' => $destination,
						'url'         => (string) get_permalink( $page_id ),
						'bytes'       => strlen( $document ),
					),
				),
				'document'    => $document,
				'destination' => $destination,
				'problems'    => $content->compiler()->for( $destination )->validate( $document ),
			)
		);
	}

	/**
	 * The pages SureCart itself points at, so a redesign can adopt them by id rather than replace them.
	 *
	 * @return array
	 */
	protected function storePages() {
		$pages = array();

		foreach ( ContentService::STORE_PAGES as $name ) {
			$page_id = \SureCart::pages()->getId( $name );

			if ( $page_id && 'page' === get_post_type( $page_id ) && current_user_can( 'edit_post', $page_id ) ) {
				$pages[ $name ] = array(
					'page_id' => $page_id,
					'url'     => (string) get_permalink( $page_id ),
				);
			}
		}

		// The page's own content no longer renders once its template parts take over.
		if ( isset( $pages['dashboard'] ) && \SureCart::customerDashboard()->usesBlocks() ) {
			$pages['dashboard']['note'] = __( 'This store uses the customizable customer dashboard, which renders its own template parts instead of this page\'s content. Do not adopt this page; design it with destination "customer-dashboard" and apply-site-part, part "dashboard".', 'surecart' );
		}

		return $pages;
	}
}
