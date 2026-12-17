<?php

namespace SureCart\WordPress\Posts;

use WP_Post;

/**
 * Handles Post related services.
 */
class PostService {
	/**
	 * The post.
	 *
	 * @var WP_Post|null
	 */
	public $post;

	/**
	 * The blocks a post renders, including those a block draws from elsewhere (such as a designed
	 * page's stored document), so lookups like "which form is on the checkout page" still find them.
	 *
	 * @param WP_Post|int|null $post The post.
	 * @return array Parsed blocks.
	 */
	public function blocks( $post = null ) {
		$post = get_post( $post );

		if ( empty( $post->ID ) ) {
			return array();
		}

		/**
		 * Filter the blocks a post renders.
		 *
		 * @param array   $blocks Blocks parsed from the post content.
		 * @param WP_Post $post   The post.
		 */
		return (array) apply_filters( 'surecart/post/blocks', parse_blocks( $post->post_content ), $post );
	}

	/**
	 * Whether a post renders a block.
	 *
	 * @param string           $block_name The block name.
	 * @param WP_Post|int|null $post       The post.
	 * @return bool
	 */
	public function hasBlock( $block_name, $post = null ) {
		return has_block( $block_name, $post ) || ! empty( wp_get_first_block( $this->blocks( $post ), $block_name ) );
	}

	/**
	 * Get the form post.
	 *
	 * @param WP_Post|int|null $post The form or post type post.
	 *
	 * @return WP_Post|null
	 */
	public function getFormPost( $post = null ) {
		return $this->getFormPostFromBlock( $post ) ?? $this->getFormPostFromShortcode( $post );
	}

	/**
	 * Get the form post from a page.
	 *
	 * @param WP_Post|int|null $post The form or post type post.
	 *
	 * @return WP_Post|null
	 */
	public function getFormPostFromBlock( $post = null ) {
		$this->post = get_post( $post ?? $this->post );

		// we don't have a post.
		if ( empty( $this->post->ID ) ) {
			return null;
		}

		// get the checkout form block.
		$block = wp_get_first_block( $this->blocks( $this->post ), 'surecart/checkout-form' );

		if ( empty( $block['attrs']['id'] ) ) {
			return null;
		}

		// get the post.
		return get_post( $block['attrs']['id'] ?? null );
	}

	/**
	 * Get the form post from a shortcode.
	 *
	 * @param WP_Post|null $post The form or post type post.
	 *
	 * @return WP_Post|null
	 */
	public function getFormPostFromShortcode( $post = null ) {
		$this->post = get_post( $post ?? $this->post );

		if ( empty( $this->post->ID ) ) {
			return null;
		}

		if ( has_shortcode( $this->post->post_content, 'sc_form' ) ) {
			$shortcode = get_shortcode_regex( ['sc_form'] );
			preg_match( "/$shortcode/", $this->post->post_content, $matches );
			$attrs = shortcode_parse_atts( $matches[3] ?? '' );
			return ! empty( $attrs['id'] ) ? get_post( $attrs['id'] ) : null;
		}

		return null;
	}

	/**
	 * Get the form block.
	 *
	 * @param WP_Post|null $post The form or post type post.
	 * @return array|null
	 */
	public function getFormBlock( $post = null ) {
		$this->post = get_post( $post ?? $this->post );

		// we don't have a post.
		if ( empty( $this->post->ID ) ) {
			return null;
		}

		// this is not the block we are are looking for.
		$blocks = $this->blocks( $this->post );
		$block  = wp_get_first_block( $blocks, 'surecart/checkout-form' );

		if ( empty( $block ) && empty( wp_get_first_block( $blocks, 'surecart/form' ) ) ) {
			return null;
		}

		// we have a checkout form block.
		if ( ! empty( $block ) ) {
			// Get the form post id.
			$this->post = get_post( $block['attrs']['id'] ?? null );
		}

		$blocks = parse_blocks( $this->post->post_content );

		return wp_get_first_block( $blocks, 'surecart/form' );
	}
}
