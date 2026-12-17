<?php

namespace SureCart\AIBuilder\Rules;

use SureCart\AIBuilder\ContentCompiler;
use SureCart\AIBuilder\ContentVocabulary;
use SureCart\CustomerDashboard\TemplateService;

/**
 * A template-bound document must not declare the wrapper its template provides, and elements
 * that only exist inside one template (the instant checkout form, the dashboard blocks) stay there.
 */
class TemplateScopeRule implements Rule {
	/**
	 * {@inheritDoc}
	 *
	 * @param string $document    The authored document.
	 * @param string $destination Where it will render.
	 * @return Problem[]
	 */
	public function check( $document, $destination ) {
		$problems = array();

		foreach ( (array) ( ContentCompiler::ASSUMED_ANCESTORS[ $destination ] ?? array() ) as $wrapper ) {
			$tag = ContentVocabulary::TAG_PREFIX . $wrapper;

			if ( $this->has( $document, $tag ) ) {
				$problems[] = new Problem(
					sprintf(
						/* translators: 1: the wrapper element, 2: the destination. */
						__( 'Remove <%1$s>. The %2$s template already wraps the document in that block, so declaring it again nests a form inside a form and creates a second interactivity root. Write only what goes inside it — its context is already there.', 'surecart' ),
						$tag,
						$destination
					),
					$tag
				);
			}
		}

		$form = ContentVocabulary::TAG_PREFIX . 'instant-checkout-form';

		// The form seeds its state from the buy page's product, which no other destination has.
		if ( 'instant-checkout' !== $destination && $this->has( $document, $form ) ) {
			$problems[] = new Problem(
				sprintf(
					/* translators: %s: the form element. */
					__( '<%s> only renders on the instant checkout page, and its template supplies it. Build with destination="instant-checkout" and leave the form out; on any other page use sc-checkout-form.', 'surecart' ),
					$form
				),
				$form
			);
		}

		// They read the dashboard router and the signed-in customer, which only its template parts have.
		if ( 'customer-dashboard' !== $destination ) {
			foreach ( TemplateService::BLOCKS as $block ) {
				$tag = ContentVocabulary::TAG_PREFIX . substr( $block, strlen( 'surecart/' ) );

				if ( $this->has( $document, $tag ) ) {
					$problems[] = new Problem(
						sprintf(
							/* translators: %s: a customer dashboard element. */
							__( '<%s> only renders in the customizable customer dashboard. Build with destination="customer-dashboard" and put it there with apply-site-part, part "dashboard"; on any other page use sc-dashboard-area.', 'surecart' ),
							$tag
						),
						$tag
					);
				}
			}
		}

		return $problems;
	}

	/**
	 * Whether the document opens an element.
	 *
	 * @param string $document The authored document.
	 * @param string $tag      The element tag.
	 * @return bool
	 */
	protected function has( $document, $tag ) {
		return (bool) preg_match( '#<' . preg_quote( $tag, '#' ) . '[\s>/]#i', $document );
	}
}
