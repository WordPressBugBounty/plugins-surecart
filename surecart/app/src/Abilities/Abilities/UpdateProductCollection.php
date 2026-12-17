<?php

namespace SureCart\Abilities\Abilities;

use SureCart\Abilities\Concerns\FindsProductCollections;
use SureCart\Models\ProductCollection;

/**
 * Rename a product collection or change its slug or description.
 */
class UpdateProductCollection extends AbstractAbility {
	use FindsProductCollections;

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/update-product-collection';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Update Product Collection', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Rename a product collection, or change its slug or description. Refuses a name another collection already has. Its products stay in it.', 'surecart' );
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
		return 'Pass the platform `collection_id` from list-product-collections or create-product-collection, not the WordPress term `id`.

Changing `slug` changes the collection page\'s URL and the value a document\'s `collection` attribute matches, so any page built on the old slug stops matching. Change it only when the merchant asks, and say which pages to update.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function check_permission(): bool {
		return current_user_can( 'edit_sc_products' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_input_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'collection_id' => array(
					'type'        => 'string',
					'description' => __( 'The platform collection id — `collection_id` from list-product-collections.', 'surecart' ),
				),
				'name'          => array(
					'type'        => 'string',
					'description' => __( 'New name, as a shopper sees it.', 'surecart' ),
				),
				'slug'          => array(
					'type'        => 'string',
					'description' => __( 'New URL slug. Changes the collection page URL.', 'surecart' ),
				),
				'description'   => array(
					'type'        => 'string',
					'description' => __( 'New description, plain text. An empty string clears it.', 'surecart' ),
				),
			),
			'required'   => array( 'collection_id' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_output_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'success'       => array( 'type' => 'boolean' ),
				'collection_id' => array( 'type' => 'string' ),
				'name'          => array( 'type' => 'string' ),
				'slug'          => array( 'type' => 'string' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The input data.
	 */
	public function execute( array $input ) {
		$id = sanitize_text_field( $input['collection_id'] ?? '' );
		if ( empty( $id ) ) {
			return $this->error( 'missing_id', __( 'A collection_id is required.', 'surecart' ) );
		}

		$data = array();

		if ( isset( $input['name'] ) ) {
			$name = sanitize_text_field( $input['name'] );

			if ( '' === trim( $name ) ) {
				return $this->error( 'missing_name', __( 'A collection name cannot be empty.', 'surecart' ) );
			}

			$existing = $this->collection_named( $name );
			if ( $existing && $existing->id !== $id ) {
				return $this->error(
					'duplicate_name',
					sprintf(
						/* translators: 1: collection name, 2: the other collection's id. */
						__( 'Another collection is already named "%1$s" (collection_id %2$s). Two collections with one name split the catalogue between them; pick another name, or assign products to that collection instead.', 'surecart' ),
						$existing->name,
						$existing->id
					)
				);
			}

			$data['name'] = $name;
		}

		if ( ! empty( $input['slug'] ) ) {
			$data['slug'] = sanitize_title( $input['slug'] );
		}

		if ( isset( $input['description'] ) ) {
			$data['description'] = sanitize_textarea_field( $input['description'] );
		}

		if ( empty( $data ) ) {
			return $this->error( 'missing_fields', __( 'At least one of name, slug or description must be provided.', 'surecart' ) );
		}

		$collection = ProductCollection::update( array( 'id' => $id ) + $data );
		if ( is_wp_error( $collection ) ) {
			return $collection;
		}

		return $this->success( $this->collection_summary( $collection ) );
	}
}
