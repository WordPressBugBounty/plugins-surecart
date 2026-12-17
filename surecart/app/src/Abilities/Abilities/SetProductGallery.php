<?php

namespace SureCart\Abilities\Abilities;

use SureCart\Models\Product;

/**
 * Set a product's image gallery from WordPress media library attachments.
 */
class SetProductGallery extends AbstractAbility {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/set-product-gallery';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Set Product Gallery', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( "Set a product's image gallery. Each image is either an existing WordPress media library attachment id, or an external image URL to download into the media library first. The first image in the list becomes the product's featured image.", 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_annotations(): array {
		return array(
			'readonly'    => false,
			'destructive' => false,
			'idempotent'  => false,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_instructions(): string {
		return 'Order matters: the first item in `images` becomes the product\'s featured/primary image. mode "replace" (default) sets the gallery to exactly this list; mode "add" appends to the existing gallery, replacing any existing entry with the same resulting attachment id. Give either attachment_id (already in the WordPress media library) or image_url (a reachable image URL to download into the media library) per image, not both — image_url creates a new attachment on every call, so prefer attachment_id when the image was already uploaded or downloaded earlier. Set variant_option to the exact value used in set-product-variants (e.g. "Chocolate Milk") to have the gallery swap to this image when a shopper picks that variant option value.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function check_permission(): bool {
		return current_user_can( 'edit_sc_products' ) && current_user_can( 'upload_files' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_input_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'product' => array(
					'type'        => 'string',
					'description' => __( 'The product id to set the gallery on.', 'surecart' ),
				),
				'images'  => array(
					'type'        => 'array',
					'description' => __( 'The gallery images, in display order.', 'surecart' ),
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'attachment_id'  => array(
								'type'        => 'integer',
								'description' => __( 'An existing WordPress media library attachment id.', 'surecart' ),
							),
							'image_url'      => array(
								'type'        => 'string',
								'description' => __( 'A reachable image URL to download into the media library.', 'surecart' ),
							),
							'variant_option' => array(
								'type'        => 'string',
								'description' => __( 'Show this image when a shopper selects this variant option value, e.g. "Chocolate Milk".', 'surecart' ),
							),
						),
					),
				),
				'mode'    => array(
					'type'        => 'string',
					'enum'        => array( 'replace', 'add' ),
					'default'     => 'replace',
					'description' => __( 'replace (default): the gallery becomes exactly this list. add: append these to the existing gallery.', 'surecart' ),
				),
			),
			'required'   => array( 'product', 'images' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_output_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'success'        => array( 'type' => 'boolean' ),
				'product'        => array( 'type' => 'object' ),
				'attachment_ids' => array(
					'type'        => 'array',
					'description' => __( 'The final, ordered attachment ids making up the gallery.', 'surecart' ),
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The input data.
	 */
	public function execute( array $input ) {
		$id = sanitize_text_field( $input['product'] ?? '' );
		if ( empty( $id ) ) {
			return $this->error( 'missing_product', __( 'A product id is required.', 'surecart' ) );
		}

		$images = $input['images'] ?? array();
		if ( empty( $images ) || ! is_array( $images ) ) {
			return $this->error( 'missing_images', __( 'At least one image is required.', 'surecart' ) );
		}

		// Check every item before downloading anything, so a bad item never leaves earlier downloads behind.
		foreach ( $images as $image ) {
			$attachment_id = ! empty( $image['attachment_id'] ) ? absint( $image['attachment_id'] ) : 0;

			if ( ! $attachment_id && empty( $image['image_url'] ) ) {
				return $this->error( 'missing_image_source', __( 'Each image needs either an attachment_id or an image_url.', 'surecart' ) );
			}

			if ( $attachment_id && 'attachment' !== get_post_type( $attachment_id ) ) {
				return $this->error(
					'invalid_attachment',
					sprintf(
						/* translators: %d: WordPress attachment id */
						__( '%d is not a media library attachment.', 'surecart' ),
						$attachment_id
					)
				);
			}
		}

		$gallery_items = array();
		$downloaded    = array();

		foreach ( $images as $image ) {
			$attachment_id = ! empty( $image['attachment_id'] ) ? absint( $image['attachment_id'] ) : 0;

			if ( ! $attachment_id ) {
				$attachment_id = $this->sideload( esc_url_raw( $image['image_url'] ) );

				if ( is_wp_error( $attachment_id ) ) {
					$this->discard( $downloaded );
					return $attachment_id;
				}

				$downloaded[] = $attachment_id;
			}

			$item = array( 'id' => $attachment_id );

			if ( ! empty( $image['variant_option'] ) ) {
				$item['variant_option'] = sanitize_text_field( $image['variant_option'] );
			}

			$gallery_items[] = $item;
		}

		$mode = in_array( $input['mode'] ?? 'replace', array( 'replace', 'add' ), true ) ? $input['mode'] : 'replace';

		if ( 'add' === $mode ) {
			$existing_product = Product::find( $id );
			if ( is_wp_error( $existing_product ) ) {
				$this->discard( $downloaded );
				return $existing_product;
			}

			$new_ids = array_column( $gallery_items, 'id' );
			$kept    = array_values(
				array_filter(
					(array) ( $existing_product->gallery_ids ?? array() ),
					function ( $item ) use ( $new_ids ) {
						return ! in_array( $this->item_id( $item ), $new_ids, true );
					}
				)
			);

			$gallery_items = array_merge( $kept, $gallery_items );
		}

		$product = Product::update(
			array(
				'id'          => $id,
				'gallery_ids' => $gallery_items,
			)
		);

		if ( is_wp_error( $product ) ) {
			$this->discard( $downloaded );
			return $product;
		}

		return $this->success(
			array(
				'product'        => $this->model_to_array( $product ),
				'attachment_ids' => array_values(
					array_filter(
						array_map(
							function ( $item ) {
								return $this->item_id( $item );
							},
							$gallery_items
						),
						'is_int'
					)
				),
			)
		);
	}

	/**
	 * Download an image into the media library.
	 *
	 * @param string $image_url The image URL.
	 * @return int|\WP_Error The attachment id.
	 */
	protected function sideload( $image_url ) {
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$downloaded = media_sideload_image( $image_url, 0, null, 'id' );

		if ( is_wp_error( $downloaded ) ) {
			return $this->error(
				'download_failed',
				sprintf(
					/* translators: 1: the image URL, 2: the underlying download error */
					__( 'Could not download %1$s into the media library: %2$s', 'surecart' ),
					$image_url,
					$downloaded->get_error_message()
				)
			);
		}

		return (int) $downloaded;
	}

	/**
	 * Delete images this call downloaded, when the gallery they were for was never saved.
	 *
	 * @param int[] $attachment_ids The downloaded attachment ids.
	 * @return void
	 */
	protected function discard( array $attachment_ids ) {
		foreach ( $attachment_ids as $attachment_id ) {
			wp_delete_attachment( $attachment_id, true );
		}
	}

	/**
	 * The id a gallery item points at.
	 *
	 * Items are stored three ways: a bare attachment id, a platform media id string (what the
	 * gallery falls back to when none was ever saved), or an object with `id`.
	 *
	 * @param mixed $item The gallery item.
	 * @return int|string|null An attachment id as int, a media id as string.
	 */
	protected function item_id( $item ) {
		$id = is_scalar( $item ) ? $item : ( ( (array) $item )['id'] ?? null );

		return is_numeric( $id ) ? (int) $id : $id;
	}
}
