<?php

namespace SureCart\Abilities\Abilities;

use SureCart\Models\ProductCollection;

/**
 * Permanently delete a product collection.
 */
class DeleteProductCollection extends AbstractAbility {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/delete-product-collection';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Delete Product Collection', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Permanently delete a product collection and its collection page. The products in it are not deleted; they are only taken out of it. Requires explicit confirmation. This action cannot be undone.', 'surecart' );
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
		return 'This is a permanently destructive action. Always warn the user and get explicit confirmation before proceeding. The confirm parameter must be set to true.

Pass the platform `collection_id` from list-product-collections, not the WordPress term `id`. Read the collection\'s `count` first and tell the merchant how many products will leave it. Any page whose product list filters by this collection\'s slug stops matching and shows the whole catalogue instead, so name those pages too.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function check_permission(): bool {
		return current_user_can( 'delete_sc_products' );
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
				'confirm'       => array(
					'type'        => 'boolean',
					'description' => __( 'Must be true to confirm deletion. Before setting this to true, warn the user: "Warning: Deleting this collection will permanently remove it and its collection page. Its products will stay in the store. This action cannot be undone. Are you sure you want to continue?"', 'surecart' ),
				),
			),
			'required'   => array( 'collection_id', 'confirm' ),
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
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The input data.
	 */
	public function execute( array $input ) {
		if ( empty( $input['confirm'] ) ) {
			return $this->error(
				'confirmation_required',
				__( 'Warning: Deleting this collection will permanently remove it and its collection page. Its products will stay in the store. This action cannot be undone. Please set confirm to true to proceed.', 'surecart' )
			);
		}

		$id = sanitize_text_field( $input['collection_id'] ?? '' );
		if ( empty( $id ) ) {
			return $this->error( 'missing_id', __( 'A collection_id is required.', 'surecart' ) );
		}

		$deleted = ProductCollection::delete( $id );
		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}

		return $this->success( array( 'collection_id' => $id ) );
	}
}
