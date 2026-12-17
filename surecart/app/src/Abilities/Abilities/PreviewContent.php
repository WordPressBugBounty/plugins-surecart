<?php

namespace SureCart\Abilities\Abilities;

use SureCart\AIBuilder\ContentCompiler;
use SureCart\AIBuilder\ContentService;
use SureCart\Abilities\Concerns\DescribesContentWorkflow;

/**
 * Validate an AI Content Builder document without writing anything.
 */
class PreviewContent extends AbstractAbility {
	use DescribesContentWorkflow;

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/preview-content';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Preview Content', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Check a SureCart AI Content Builder document and report its structure and any problems. Writes nothing.', 'surecart' );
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
		return 'Always call this before apply-content, and fix every problem it reports before applying. To check a page as it is stored — after a patch-content, or before editing a page you did not write — pass its document_id and no document: the stored document is checked under the destination it was applied with, so the problems match what apply-content and list-content report. Then READ THE `html` IT RETURNS — an empty `problems` array means the document parsed, not that the page is right. It defaults to `render: outline`, which keeps every tag, class and directive but abbreviates the serialised state payloads, so it is small enough to actually read; `full` is the raw render and will usually overflow the tool result. Check the things validation cannot see: that your layout class landed on the element that repeats (`sc-product-template` renders the `ul`), what heading level your card titles ended up as, and whether an image above the fold is lazy. `rendered.product_items` is the count of cards the lists actually produced — compare it against what you asked for, because an attribute the renderer ignores is still a legal attribute. It touches nothing, so it is free to call repeatedly while drafting, and it removes any reason to create a scratch page. A problem here is a real defect: a misplaced element does not fail loudly on the front end, it renders empty or quietly reads the wrong data — a product title outside a product loop shows the page title instead. Show the user the element outline in plain language before you write anything, so they can reject a wrong structure in seconds rather than after it is live.

Every problem here is addressed to you, not to the merchant. Each one names the cause and the consequence because that is what you need in order to correct the document — so correct it and preview again. Never relay the raw text: it reads as a fault the merchant has to understand when it is a fault you can fix, and it is written in element and attribute names they have never seen. Describe the page you are going to build, not the diagnostics you worked through to get there.' . $this->content_workflow();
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
				'document'    => array(
					'type'        => 'string',
					'maxLength'   => ContentService::MAX_LENGTH,
					'description' => __( 'The document to check: HTML for layout, sc-* elements for SureCart data. Omit it and pass document_id to check the stored document instead.', 'surecart' ),
				),
				'document_id' => array(
					'type'        => 'string',
					'description' => __( 'A page applied earlier. With no document, its stored document is checked; with one, that document is checked under this page\'s destination. Either way destination and post_id default to the page\'s own.', 'surecart' ),
				),
				'destination' => array(
					'type'        => 'string',
					'enum'        => ContentCompiler::destinations(),
					'description' => __( 'Where this document will be rendered. product-template means it will go inside a product template, which already provides the sc-product-page wrapper — so the wrapper must be absent and the elements that need it are still legal without it. instant-checkout is the same for a product\'s instant checkout (buy link) page: the template provides sc-instant-checkout-form, so write the checkout\'s contents — sc-checkout-* fields, and an sc-product-page with no product id for the product summary. customer-dashboard is the customizable customer dashboard\'s layout or one of its screens, built from its sc-customer-* blocks. Defaults to the stored destination when document_id is given, otherwise page.', 'surecart' ),
				),
				'post_id'     => array(
					'type'        => 'integer',
					'description' => __( 'An existing page to borrow loop context from, so product data resolves in the rendered HTML. Defaults to the page document_id names.', 'surecart' ),
				),
				'render'      => array(
					'type'        => 'string',
					'enum'        => array( 'outline', 'full', 'none' ),
					'default'     => 'outline',
					'description' => __( 'outline: the rendered HTML with directive state payloads abbreviated — every tag, class and directive kept, and small enough to read. full: the raw render, which is tens of KB of serialised product JSON and will usually overflow. none: validation only.', 'surecart' ),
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
				'valid'       => array( 'type' => 'boolean' ),
				'destination' => array( 'type' => 'string' ),
				'problems'    => array( 'type' => 'array' ),
				'elements'    => array( 'type' => 'array' ),
				'rendered'    => array( 'type' => 'object' ),
				'bytes'       => array( 'type' => 'integer' ),
				'html'        => array( 'type' => 'string' ),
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
		$document    = (string) ( $input['document'] ?? '' );
		$document_id = sanitize_key( $input['document_id'] ?? '' );
		$destination = (string) ( $input['destination'] ?? '' );
		$post_id     = (int) ( $input['post_id'] ?? 0 );

		if ( '' !== $document_id ) {
			$page_id = $content->findPage( $document_id );

			if ( empty( $page_id ) ) {
				return $this->error( 'not_found', __( 'No page carries that document_id. Call list-content to see what exists.', 'surecart' ) );
			}

			$forbidden = $this->forbid_unless_can( 'edit_post', $page_id );

			if ( $forbidden ) {
				return $forbidden;
			}

			if ( '' === trim( $document ) ) {
				$document = $content->read( $page_id );
			}

			if ( '' === $destination ) {
				$destination = $content->destination( $page_id );
			}

			if ( empty( $post_id ) ) {
				$post_id = $page_id;
			}
		}

		// The render runs in this post's context, so it can surface the post's private or draft content.
		if ( $post_id ) {
			$forbidden = $this->forbid_unless_can( 'read_post', $post_id );

			if ( $forbidden ) {
				return $forbidden;
			}
		}

		if ( '' === trim( $document ) ) {
			return $this->error( 'missing_document', __( 'Pass a document to check, or the document_id of an applied page to check its stored document.', 'surecart' ) );
		}

		if ( '' === $destination ) {
			$destination = 'page';
		}

		$described = $content->describe( $document, $destination );
		$render    = $input['render'] ?? 'outline';
		$html      = 'none' === $render
			? ''
			: $content->renderForInspection( $document, $post_id, 'full' === $render, $destination );

		return $this->success(
			array(
				'valid'       => empty( $described['problems'] ),
				'destination' => $destination,
				'problems'    => $described['problems'],
				'rendered'    => 'none' === $render ? array() : $content->renderedCounts( $html ),
				'elements'    => array_map(
					function ( $element ) {
						return array(
							'tag'     => $element['tag'],
							'depth'   => $element['depth'],
							'repeats' => $element['repeats'],
							'attrs'   => $element['attrs'],
						);
					},
					$described['elements']
				),
				'bytes'       => $described['bytes'],
				'html'        => $html,
			)
		);
	}
}
