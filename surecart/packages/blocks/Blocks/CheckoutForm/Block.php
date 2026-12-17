<?php

namespace SureCartBlocks\Blocks\CheckoutForm;

use SureCartBlocks\Blocks\BaseBlock;

/**
 * Logout Button Block.
 */
class Block extends BaseBlock {
	/**
	 * Render the block
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $content Post content.
	 *
	 * @return string
	 */
	public function render( $attributes, $content ) {
		static $seen_forms = array();

		if ( empty( $attributes['id'] ) ) {
			return '';
		}

		// Saved ids point at the source-language form; serve the current language's translation.
		$form_id = (int) apply_filters( 'wpml_object_id', (int) $attributes['id'], 'sc_form', true );

		$form = get_post( $form_id );
		if ( ! $form || 'sc_form' !== $form->post_type ) {
			return '';
		}

		if ( isset( $seen_forms[ $form_id ] ) ) {
			// WP_DEBUG_DISPLAY must only be honored when WP_DEBUG. This precedent
			// is set in `wp_debug_mode()`.
			$is_debug = defined( 'WP_DEBUG' ) && WP_DEBUG &&
			defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY;

			return $is_debug ?
			// translators: Visible only in the front end, this warning takes the place of a faulty block.
			__( '[block rendering halted]', 'surecart' ) :
			'';
		}

		if ( 'publish' !== $form->post_status || ! empty( $form->post_password ) ) {
			return '';
		}

		$seen_forms[ $form_id ] = true;

		global $sc_form_id;
		$sc_form_id         = $form_id;
		$wrapper_attributes = get_block_wrapper_attributes( [ 'class' => $attributes['textalign'] ?? '' ] );
		$result             = do_blocks( $form->post_content );
		unset( $seen_forms[ $form_id ] );
		return '<div ' . $wrapper_attributes . '>' . $result . '</div>';
	}
}
