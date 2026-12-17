<?php

namespace SureCart\Abilities\Abilities;

use SureCart\AIBuilder\ContentPreview;
use SureCart\AIBuilder\ContentService;
use SureCart\AIBuilder\ProductTemplateService;
use SureCart\Abilities\Concerns\DescribesContentWorkflow;

/**
 * Put an AI Content Builder document behind the product page.
 */
class ApplyProductTemplate extends AbstractAbility {
	use DescribesContentWorkflow;

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/apply-product-template';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Apply Product Template', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Render a SureCart AI Content Builder document as the product page, or with page "instant-checkout" as the instant checkout (buy link) page — either for every product, or for one product only. Writes the template the active theme actually uses.', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_annotations(): array {
		return array(
			'readonly'    => false,
			'destructive' => true,
			'idempotent'  => true,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_instructions(): string {
		return 'Two calls come first, in order: apply-content to store the document, then get-product-template to learn what this store uses. Pass the same document_id here — the document is not copied into the template, it is referenced, so editing it later with apply-content updates every product page it backs.

Ask the merchant which scope they want and never guess. `scope: "global"` replaces the product page for EVERY product on the store; `scope: "product"` affects one and leaves the rest alone. Someone who shows you a design for a product usually means that product.

Global scope has two steps and the first one is not optional. Call it without `confirm` and nothing is written: you get back `applied: false` and a `preview_url`, which is one of the store\'s own products rendered with this document. Give that link to the merchant and wait. Do not describe the page instead of linking it, do not summarise what it will look like, and do not set `confirm` on the same turn you were asked to build the page — the whole purpose of the step is that a person sees the design before every product page becomes it. Once they say it is right, call again with `confirm: true`. If they want changes, edit the document with apply-content and call without `confirm` again for a fresh link.

The document must NOT contain sc-product-page. The template already wraps it in that block, which is what supplies the form and the product context every sc-product-* element reads, and a nested form is invalid HTML. Write the document as the contents of a product page, not as a whole one — preview-content reports it if you slip.

Whether you are writing a block template or a template part is decided by the theme, not by you. get-product-template says which.

For a product\'s instant checkout page pass `page: "instant-checkout"`, and store the document with destination "instant-checkout". Everything above holds, with one swap: the template supplies sc-instant-checkout-form instead of sc-product-page, so the document must not contain the form. It is the whole checkout page — header, columns, trust copy — and must keep sc-checkout-email, sc-checkout-payment, sc-checkout-submit and sc-checkout-form-errors. Show the product with an sc-product-page that has no product id: the template supplies the product, and the checkout follows its price and variant selection. The rendered page is the product\'s buy link, which is what `url` and `preview_url` point at.' . $this->content_workflow();
	}

	/**
	 * {@inheritDoc}
	 */
	public function check_permission(): bool {
		// Editing a template is a theme-level change.
		return current_user_can( 'edit_theme_options' );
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
					'description' => __( 'The stable id of a document already stored with apply-content.', 'surecart' ),
				),
				'scope'       => array(
					'type'        => 'string',
					'enum'        => array( 'global', 'product' ),
					'description' => __( 'global: every product without its own template. product: one product only. Ask the merchant — there is no default.', 'surecart' ),
				),
				'product'     => array(
					'type'        => 'string',
					'description' => __( 'Required when scope is product. A product name, SureCart id or WordPress post id.', 'surecart' ),
				),
				'page'        => array(
					'type'        => 'string',
					'enum'        => array( 'product', 'instant-checkout' ),
					'default'     => 'product',
					'description' => __( 'Which page the document backs: the product page, or the product\'s instant checkout (buy link) page.', 'surecart' ),
				),
				'confirm'     => array(
					'type'        => 'boolean',
					'description' => __( 'Required for scope global, because it replaces the product page for every product on the store. Say which scope you are about to use and set this only once the merchant agrees.', 'surecart' ),
				),
			),
			'required'   => array( 'document_id', 'scope' ),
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
				'page'        => array( 'type' => 'string' ),
				'applied'     => array(
					'type'        => 'boolean',
					'description' => __( 'False means nothing was written and preview_url is waiting to be approved.', 'surecart' ),
				),
				'scope'       => array( 'type' => 'string' ),
				'document_id' => array( 'type' => 'string' ),
				'edits'       => array( 'type' => 'string' ),
				'slug'        => array( 'type' => 'string' ),
				'applies_to'  => array( 'type' => 'string' ),
				'url'         => array( 'type' => 'string' ),
				'preview_url' => array(
					'type'        => 'string',
					'description' => __( 'One of the store\'s own products rendered with this document, written nowhere. Give it to the merchant.', 'surecart' ),
				),
				'expires_in'  => array( 'type' => 'integer' ),
				'next_step'   => array( 'type' => 'string' ),
				'problems'    => array( 'type' => 'array' ),
				'replaced'    => array( 'type' => 'string' ),
				'revert'      => array( 'type' => 'string' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The input data.
	 */
	public function execute( array $input ) {
		$scope       = 'global' === ( $input['scope'] ?? '' ) ? 'global' : 'product';
		$document_id = (string) ( $input['document_id'] ?? '' );
		$templates   = ProductTemplateService::forPage( (string) ( $input['page'] ?? '' ) );

		if ( 'global' === $scope && empty( $input['confirm'] ) ) {
			return $this->awaitApproval( $document_id, $templates );
		}

		$result = $templates->apply(
			$document_id,
			$scope,
			(string) ( $input['product'] ?? '' )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->success(
			array_merge(
				array(
					'applied' => true,
					'page'    => $templates->page(),
				),
				$result
			)
		);
	}

	/**
	 * Stage the document on a real product and ask for approval, instead of writing.
	 *
	 * @param string                 $document_id The document to stage.
	 * @param ProductTemplateService $templates   The page the document will back.
	 * @return array|\WP_Error
	 */
	protected function awaitApproval( $document_id, $templates ) {
		$content = new ContentService();
		$page_id = $content->findPage( $document_id );

		if ( empty( $page_id ) ) {
			return $this->error(
				'unknown_document',
				/* translators: %s: the document id. */
				sprintf( __( 'There is no stored document called %s. Call apply-content first — this ability references a document, it does not carry one.', 'surecart' ), $document_id )
			);
		}

		// Checked before staging, so the merchant is never shown a preview that cannot be applied.
		$mismatch = $templates->wrongDestination( $page_id );

		if ( $mismatch ) {
			return $mismatch;
		}

		$staged = $content->preview(
			$content->read( $page_id ),
			0,
			$templates->destination(),
			ContentPreview::APPROVAL_TTL,
			'',
			$document_id
		);

		if ( is_wp_error( $staged ) ) {
			return $staged;
		}

		return $this->success(
			array(
				'applied'     => false,
				'page'        => $templates->page(),
				'document_id' => $document_id,
				'scope'       => 'global',
				'preview_url' => $staged['url'],
				'expires_in'  => $staged['expires'],
				'problems'    => $staged['problems'],
				'next_step'   => __( 'Nothing has been written. Give the merchant this preview_url — it is one of their own products rendered with this document, and the rest of the store is untouched. It expires, so send it now rather than after more work. Once they say the page looks right, call this again with confirm true. If they want changes, change the document with apply-content and call this again; the link is regenerated each time. Also tell them what a preview cannot show — what the global template replaces, in `replaced`.', 'surecart' ),
				'replaced'    => $templates->globalReplaces(),
			)
		);
	}
}
