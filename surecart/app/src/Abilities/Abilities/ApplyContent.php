<?php

namespace SureCart\Abilities\Abilities;

use SureCart\AIBuilder\ContentCompiler;
use SureCart\AIBuilder\ContentService;
use SureCart\Abilities\Concerns\DescribesContentWorkflow;

/**
 * Create or replace the page an AI Content Builder document renders on.
 */
class ApplyContent extends AbstractAbility {
	use DescribesContentWorkflow;

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/apply-content';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Apply Content', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Write a SureCart AI Content Builder document to a page. Creates the page the first time and replaces it on every later call with the same document_id, so a rerun never duplicates it. A new page is saved as a draft; a replaced page keeps its status.', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_annotations(): array {
		return array(
			'readonly'    => false,
			'destructive' => false,
			'idempotent'  => true,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_instructions(): string {
		return 'Call preview-content first and resolve its problems. Choose a document_id once and reuse it for every later change to that page — it is what makes this an upsert, so a repeated or resumed run replaces the page instead of creating a second copy. Leave status out: a new page is saved as a draft and a replaced page keeps the status it has, so tell the user where to review it. Publishing is their decision, not yours. For the product-template, instant-checkout and customer-dashboard destinations the page only stores the document, which a template then references, so it stays a draft: do not ask the merchant to publish it.

If `problems` comes back non-empty, that is yours to fix, not theirs to read. The text is written for you: it names the cause and the consequence so you can correct the document and apply again. Do not paste it at the merchant — a line like `button-type="secondary" is not a value <sc-product-review-add-button> accepts` is meaningless to someone who did not write the document, and quoting it makes a bug you can fix look like a decision they have to make. Fix it, re-apply, and say what the page now does. The only thing worth raising with them is a choice that is genuinely theirs: something the platform cannot do, or data their store does not have.' . $this->content_workflow();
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
					'description' => __( 'A stable id you choose for this page, in kebab-case. Reuse it to update the same page.', 'surecart' ),
				),
				'document'    => array(
					'type'        => 'string',
					'maxLength'   => ContentService::MAX_LENGTH,
					'description' => __( 'The document: HTML for layout, sc-* elements for SureCart data.', 'surecart' ),
				),
				'destination' => array(
					'type'        => 'string',
					'enum'        => ContentCompiler::destinations(),
					'default'     => 'page',
					'description' => __( 'Where this document will be rendered. product-template means it will go inside a product template, which already provides the sc-product-page wrapper — so the wrapper must be absent and the elements that need it are still legal without it. instant-checkout is the same for a product\'s instant checkout (buy link) page: the template provides sc-instant-checkout-form, so write the checkout\'s contents — sc-checkout-* fields, and an sc-product-page with no product id for the product summary. Follow either with apply-product-template (page product or instant-checkout) to put the document behind that page. customer-dashboard is the customizable customer dashboard\'s layout or one of its screens; follow it with apply-site-part, part dashboard.', 'surecart' ),
				),
				'title'       => array(
					'type'        => 'string',
					'description' => __( 'The page title. Required when creating.', 'surecart' ),
				),
				'slug'        => array(
					'type'        => 'string',
					'description' => __( 'Optional page slug. Used only when creating.', 'surecart' ),
				),
				'confirm'     => array(
					'type'        => 'boolean',
					'description' => __( 'With page_id: true takes the page over. Omit it first to get a preview of the design on that page.', 'surecart' ),
				),
				'page_id'     => array(
					'type'        => array( 'integer', 'string' ),
					'description' => __( 'An existing page to redesign, by id or URL — the store\'s checkout, customer dashboard, About or Contact page — instead of creating a new one. Used only the first time a document_id is applied; its old content is replaced and kept as a revision. The page keeps its id, so store settings that point at it keep working. The first call writes nothing and returns a preview_url showing the design on that page; send it to the merchant and pass confirm: true once they approve.', 'surecart' ),
				),
				'status'      => array(
					'type'        => 'string',
					'enum'        => array( 'draft', 'publish' ),
					'description' => __( 'A new page is created as a draft, so the merchant can review it before it goes live. Omit it when replacing a page: the page keeps its current status, so a published page stays published.', 'surecart' ),
				),
			),
			'required'   => array( 'document_id', 'document' ),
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
				'status'      => array( 'type' => 'string' ),
				'url'         => array( 'type' => 'string' ),
				'edit_url'    => array( 'type' => 'string' ),
				'created'     => array( 'type' => 'boolean' ),
				'applied'     => array( 'type' => 'boolean' ),
				'preview_url' => array( 'type' => 'string' ),
				'replaces'    => array( 'type' => 'string' ),
				'adopted'     => array( 'type' => 'boolean' ),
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
		$content  = new ContentService();
		$existing = $content->findPage( sanitize_key( $input['document_id'] ?? '' ), true );
		$adopt    = $existing ? 0 : $this->pageId( $input['page_id'] ?? 0 );
		$target   = $existing ? $existing : $adopt;
		$denied   = $target ? $this->forbid_unless_can( 'edit_post', (int) $target ) : null;

		if ( $denied ) {
			return $denied;
		}

		// Checked before the preview: an unknown URL would otherwise create a new page, and a product or
		// post would get as far as a preview of being replaced.
		if ( ! $existing && ! empty( $input['page_id'] ) && 'page' !== get_post_type( $adopt ) ) {
			return new \WP_Error( 'not_a_page', __( 'page_id must be an existing page, by id or URL.', 'surecart' ), array( 'status' => 404 ) );
		}

		// Taking over a page changes what its visitors see at once, so the first call only previews it there.
		if ( $adopt && empty( $input['confirm'] ) ) {
			$preview = $content->preview( (string) ( $input['document'] ?? '' ), $adopt, $input['destination'] ?? 'page' );

			if ( is_wp_error( $preview ) ) {
				return $preview;
			}

			return $this->success(
				array(
					'applied'     => false,
					'page_id'     => $adopt,
					'preview_url' => $preview['url'],
					'replaces'    => sprintf(
						/* translators: 1: page title, 2: post status. */
						__( '"%1$s" (%2$s). Its current content is kept as a revision.', 'surecart' ),
						get_the_title( $adopt ),
						get_post_status( $adopt )
					),
					'problems'    => $preview['problems'],
				)
			);
		}

		$result = $content->apply(
			array(
				'document_id' => $input['document_id'] ?? '',
				'document'    => $input['document'] ?? '',
				'title'       => $input['title'] ?? '',
				'slug'        => $input['slug'] ?? '',
				'status'      => $input['status'] ?? '',
				'destination' => $input['destination'] ?? 'page',
				'page_id'     => $adopt,
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->success( $result );
	}

	/**
	 * A page given by id or by URL, since a merchant names a page by where it lives.
	 *
	 * @param int|string $page An id or a URL on this site.
	 * @return int
	 */
	protected function pageId( $page ) {
		return is_numeric( $page ) ? (int) $page : url_to_postid( esc_url_raw( (string) $page ) );
	}
}
