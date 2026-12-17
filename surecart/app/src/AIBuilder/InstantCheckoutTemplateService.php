<?php

namespace SureCart\AIBuilder;

use SureCart\Models\BuyLink;

/**
 * Put an AI Content Builder document behind a product's instant checkout (buy link) page.
 *
 * Same storage as the product template — a row under SureCart's theme term, named by product
 * metadata — so only the slugs, the metadata key and the wrapper differ.
 */
class InstantCheckoutTemplateService extends ProductTemplateService {
	/**
	 * Slug prefix the product admin's "New" instant checkout template uses, so these rows show in its picker.
	 *
	 * @var string
	 */
	const SLUG_PREFIX = 'sc-instant-checkout-';

	/**
	 * {@inheritDoc}
	 */
	public function page() {
		return 'instant-checkout';
	}

	/**
	 * {@inheritDoc}
	 */
	public function destination() {
		return 'instant-checkout';
	}

	/**
	 * {@inheritDoc}
	 */
	public function globalSlug() {
		return basename( BuyLink::templateConfig()['default_id'] );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function slugPrefix() {
		return self::SLUG_PREFIX;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function metaKey() {
		return BuyLink::templateConfig()['meta_key'];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function globalTitle() {
		return __( 'Instant Checkout', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function globalReplaces() {
		return __( 'SureCart\'s own instant checkout layout, for every product without its own template, including its header with the store logo and the shopper\'s account menu — the document has them only if it adds sc-buy-logo and sc-buy-customer-dropdown. Checkout behaviour — payment, totals, order bumps, success — is unchanged, because it comes from the same checkout elements.', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param object $model   The product.
	 * @param int    $post_id Its synced post.
	 */
	public function urlFor( $model, $post_id ) {
		return $model->buyLink()->url();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param object $model The product.
	 */
	public function templateFor( $model ) {
		// While templates are off the static view renders instead, so no document is on the page.
		return BuyLink::isCustomizable() ? $model->buyLink()->resolveTemplate() : null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $post_id The product post.
	 */
	public function previewUrl( $post_id ) {
		// The buy page only renders templates with this on, so a preview link would show the static view.
		if ( ! BuyLink::isCustomizable() ) {
			return new \WP_Error(
				'instant_checkout_not_customizable',
				sprintf(
					/* translators: 1: the "Customizable Instant Checkout" setting, 2: the "Use The Stripe Card Element" setting. */
					__( 'Instant checkout pages are not built from templates on this store yet, so nothing designed here would show. The merchant turns on "%1$s" in SureCart → Settings → Design & Branding (and keeps "%2$s" off in Advanced settings). Ask them to, then preview again.', 'surecart' ),
					// The settings screens' own labels, so a translation of either stays one string.
					__( 'Customizable Instant Checkout', 'surecart' ),
					__( 'Use The Stripe Card Element', 'surecart' )
				),
				array( 'status' => 409 )
			);
		}

		$model = sc_get_product( $post_id );

		if ( empty( $model->id ) || is_wp_error( $model ) ) {
			return new \WP_Error( 'unsynced_product', __( 'That post has no SureCart product attached to it yet, so it has no checkout to preview on.', 'surecart' ), array( 'status' => 404 ) );
		}

		return $this->urlFor( $model, $post_id );
	}

	/**
	 * The static checkout view renders instead of any template while customizable instant checkout is off.
	 *
	 * @return string `classic-checkout`, or empty when templates render.
	 */
	public function drawnBy() {
		return BuyLink::isCustomizable() ? '' : 'classic-checkout';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param object $model The product.
	 */
	protected function productFacts( $model ) {
		// A disabled link 404s for shoppers; only people who can read products see the page.
		return array( 'buy_link_enabled' => $model->buyLink()->isEnabled() );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $marker The builder block naming the document.
	 */
	protected function wrap( $marker ) {
		// The shipped template is a standalone page with no theme header or footer, so neither is this.
		return '<!-- wp:surecart/instant-checkout-form {"align":"full","lock":{"remove":true}} -->'
			. $marker
			. '<!-- /wp:surecart/instant-checkout-form -->';
	}
}
