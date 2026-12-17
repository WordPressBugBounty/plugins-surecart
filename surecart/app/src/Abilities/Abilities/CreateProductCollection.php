<?php

namespace SureCart\Abilities\Abilities;

use SureCart\Abilities\Concerns\FindsProductCollections;
use SureCart\Models\ProductCollection;

/**
 * Create a product collection, or return the one that already has that name.
 */
class CreateProductCollection extends AbstractAbility {
	use FindsProductCollections;

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/create-product-collection';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Create Product Collection', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Create a product collection on the store, or return the existing one if a collection with that name is already there. Safe to call repeatedly — it never creates a second collection with the same name.', 'surecart' );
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
		return 'Create collections before assigning products to them, then pass the returned `collection_id` to assign-product-collections. `created: false` means one already existed and was returned instead — that is a normal outcome, not a failure, and it is what makes this safe to retry.

This writes to the store, not to WordPress. The WordPress term that a document\'s `collection` attribute filters by is created by the sync a moment later, so a collection made here may not appear in list-product-collections immediately. Do not work around that by adding a collection under Products > Collections in wp-admin: that makes a WordPress-only term with no platform id, which can never be assigned to a product, and it is the most common way a store ends up with two collections of the same name.

Matching is by name, case-insensitively, because that is what a merchant means by "the Watches collection". Two collections with the same name split a catalogue in half and the storefront shows each panel missing products, with nothing to indicate why — so a near-duplicate name like "Watches" and "Watch" is worth confirming with the merchant rather than creating.';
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
				'name'        => array(
					'type'        => 'string',
					'description' => __( 'The collection name, as a shopper sees it.', 'surecart' ),
				),
				'slug'        => array(
					'type'        => 'string',
					'description' => __( 'Optional URL slug. Derived from the name when omitted.', 'surecart' ),
				),
				'description' => array(
					'type'        => 'string',
					'description' => __( 'Optional description, shown on the collection page by some themes.', 'surecart' ),
				),
			),
			'required'   => array( 'name' ),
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
				'created'       => array(
					'type'        => 'boolean',
					'description' => __( 'False when a collection with this name already existed and was returned instead.', 'surecart' ),
				),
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
		$name = sanitize_text_field( $input['name'] ?? '' );

		if ( '' === trim( $name ) ) {
			return $this->error( 'missing_name', __( 'A collection name is required.', 'surecart' ) );
		}

		$existing = $this->collection_named( $name );

		if ( $existing ) {
			return $this->success( array( 'created' => false ) + $this->collection_summary( $existing ) );
		}

		$data = array(
			'name' => $name,
			'slug' => ! empty( $input['slug'] ) ? sanitize_title( $input['slug'] ) : sanitize_title( $name ),
		);

		if ( ! empty( $input['description'] ) ) {
			$data['description'] = sanitize_textarea_field( $input['description'] );
		}

		$collection = ProductCollection::create( $data );

		if ( is_wp_error( $collection ) ) {
			return $collection;
		}

		return $this->success( array( 'created' => true ) + $this->collection_summary( $collection ) );
	}
}
