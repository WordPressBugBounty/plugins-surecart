<?php

namespace SureCart\Abilities\Concerns;

/**
 * The document format and ability order, appended to every builder ability since an agent can start at any of them.
 */
trait DescribesContentWorkflow {

	/**
	 * What the document is, and the order the abilities run in. Repeated per ability, so keep it short.
	 *
	 * @return string
	 */
	protected function content_workflow(): string {
		return '

A document is plain HTML for layout with `sc-*` tags where SureCart data goes, and a `<style>` block for its design. The plugin compiles it into real SureCart blocks, so you never write block markup, JavaScript, or inline styles on an `sc-*` element. Layout and CSS are yours to invent; the `sc-*` elements are a closed catalogue, and one you invent is dropped silently at render. To style an `sc-*` element, give it a `class` and target that: the tag itself never reaches the page, so an `sc-*` tag name in a CSS selector matches nothing.

The order: get-design-guide (once) → get-content-vocabulary (list-content too, if you are changing an existing page) → write the document → preview-content and fix every problem → apply-content as a draft. For a product page, get-product-template and apply-product-template follow; for a product\'s instant checkout (buy link) page, the same two with page "instant-checkout"; for the customer dashboard, destination "customer-dashboard" and apply-site-part with part "dashboard" (it must be turned on first — rules.customer_dashboard says whether it is). Ask the merchant about intent — which page, what is on the card, their brand — before designing; ask the vocabulary about mechanics.';
	}
}
