<?php

namespace SureCart\BlockLibrary;

/**
 * Provide anchor support for blocks.
 */
class BlockAnchorSupportService {
	/**
	 * Register anchor support
	 *
	 * @param WP_Block_Type $block_type Block Type.
	 *
	 * @return void
	 */
	public function registerAnchorSupport( $block_type ) {
		$has_anchor_support = block_has_support( $block_type, 'anchor', false );

		if ( $has_anchor_support ) {
			if ( ! $block_type->attributes ) {
				$block_type->attributes = array();
			}

			if ( ! array_key_exists( 'anchor', $block_type->attributes ) ) {
				$block_type->attributes['anchor'] = array(
					'type' => 'string',
				);
			}
		}
	}

	/**
	 * Add the anchor to the output.
	 *
	 * @param WP_Block_Type $block_type Block Type.
	 * @param array         $block_attributes Block attributes.
	 *
	 * @return array Block CSS classes and inline styles.
	 */
	public function applyAnchorSupport( $block_type, $block_attributes ) {
		// exclude kadence blocks.
		if ( isset( $block_attributes['kbVersion'] ) ) {
			return $block_attributes;
		}

		$has_anchor_support = block_has_support( $block_type, 'anchor', false );
		$attributes         = array();
		if ( $has_anchor_support ) {
			$has_anchor = array_key_exists( 'anchor', $block_attributes );

			if ( $has_anchor ) {
				$attributes['id'] = $block_attributes['anchor'];
			}
		}

		return $attributes;
	}

	/**
	 * Register block support.
	 *
	 * @return void
	 */
	public function bootstrap() {
		\WP_Block_Supports::get_instance()->register(
			'anchor',
			array(
				'register_attribute' => [ $this, 'registerAnchorSupport' ],
				'apply'              => [ $this, 'applyAnchorSupport' ],
			)
		);

		add_filter( 'render_block', [ $this, 'renderAnchor' ], 10, 2 );
	}

	/**
	 * Write a SureCart block's anchor as the id of its first element.
	 *
	 * Block supports only reach markup built with get_block_wrapper_attributes(); many dynamic
	 * blocks build their own wrapper, so the anchor is applied to the rendered output instead.
	 *
	 * @param string $content      The block's rendered markup.
	 * @param array  $parsed_block The parsed block.
	 *
	 * @return string
	 */
	public function renderAnchor( $content, $parsed_block ) {
		if ( 0 !== strpos( $parsed_block['blockName'] ?? '', 'surecart/' ) ) {
			return $content;
		}

		// Kept as authored, like core's anchor support, so `#MySection` links still match.
		$id = preg_replace( '/[\s#]/', '', (string) ( $parsed_block['attrs']['anchor'] ?? '' ) );

		if ( '' === $id ) {
			return $content;
		}

		$processor = new \WP_HTML_Tag_Processor( (string) $content );

		// The wrapper is the first element that renders; a leading template, style or script is not it.
		do {
			if ( ! $processor->next_tag() ) {
				return $content;
			}
		} while ( in_array( $processor->get_tag(), array( 'TEMPLATE', 'STYLE', 'SCRIPT' ), true ) );

		if ( null !== $processor->get_attribute( 'id' ) ) {
			return $content;
		}

		$processor->set_attribute( 'id', $id );

		return $processor->get_updated_html();
	}
}
