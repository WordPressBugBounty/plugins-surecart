<?php

namespace SureCart\Abilities\Abilities;

use SureCart\Models\Product;

/**
 * Put a product into collections, or take it out of them.
 */
class AssignProductCollections extends AbstractAbility {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/assign-product-collections';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Assign Product Collections', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'Add a product to collections, remove it from some, or replace its collections outright. Defaults to adding, so an existing assignment is never lost by accident.', 'surecart' );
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
		return 'Get collection ids from list-product-collections (`collection_id`, not `id` — `id` is the WordPress term) or from create-product-collection. A collection that exists only in WordPress has no platform id and cannot be assigned; create it with create-product-collection instead.

Read `mode` before you call. The store stores a product\'s collections as one list, so writing that list is a replacement — `add` and `remove` exist because they read the current list first and merge, which is almost always what "put this in Watches" means. `replace` is the raw behaviour and it will silently drop every collection you did not name: use it only when the merchant has said what the complete set should be.

`unchanged: true` means the product was already in exactly those collections and nothing was written. Merchandising changes are cheap to reverse but visible immediately — a product leaving a collection disappears from that storefront panel — so say which collections a product ended up in, not just that it worked.';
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
				'product'        => array(
					'type'        => 'string',
					'description' => __( 'The product id.', 'surecart' ),
				),
				'collection_ids' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => __( 'Platform collection ids — the `collection_id` from list-product-collections or create-product-collection.', 'surecart' ),
				),
				'mode'           => array(
					'type'        => 'string',
					'enum'        => array( 'add', 'remove', 'replace' ),
					'default'     => 'add',
					'description' => __( 'add (default): keep existing collections and add these. remove: take these away, keep the rest. replace: make these the only collections, dropping any not listed.', 'surecart' ),
				),
			),
			'required'   => array( 'product', 'collection_ids' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_output_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'success'     => array( 'type' => 'boolean' ),
				'product'     => array( 'type' => 'string' ),
				'mode'        => array( 'type' => 'string' ),
				'unchanged'   => array( 'type' => 'boolean' ),
				'was'         => array( 'type' => 'array' ),
				'now'         => array( 'type' => 'array' ),
			),
		);
	}

	/**
	 * Every collection this store knows about, as platform id => term id.
	 *
	 * @return array
	 */
	protected function known_collections(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => ListProductCollections::TAXONOMY,
				'hide_empty' => false,
			)
		);

		if ( is_wp_error( $terms ) ) {
			return array();
		}

		$map = array();

		foreach ( $terms as $term ) {
			$platform_id = ListProductCollections::platform_id( $term );

			if ( '' !== $platform_id ) {
				$map[ $platform_id ] = (int) $term->term_id;
			}
		}

		return $map;
	}

	/**
	 * The platform ids of the collections a product is in, merged with its synced terms since the API relation can come back empty.
	 *
	 * @param object $product The product model.
	 * @return array
	 */
	protected function current_ids( $product ): array {
		$ids = array();

		$collections = $product->product_collections ?? null;
		$data        = is_object( $collections ) ? ( $collections->data ?? array() ) : (array) $collections;

		foreach ( (array) $data as $collection ) {
			$id = is_object( $collection ) ? ( $collection->id ?? '' ) : ( is_array( $collection ) ? ( $collection['id'] ?? '' ) : (string) $collection );

			if ( ! empty( $id ) ) {
				$ids[] = (string) $id;
			}
		}

		$post    = \SureCart::sync()->product()->post()->findByModelId( (string) ( $product->id ?? '' ) );
		$post_id = is_object( $post ) ? ( $post->ID ?? 0 ) : (int) $post;

		if ( $post_id ) {
			$terms = wp_get_post_terms( (int) $post_id, ListProductCollections::TAXONOMY );

			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$platform_id = ListProductCollections::platform_id( $term );

					if ( '' !== $platform_id ) {
						$ids[] = $platform_id;
					}
				}
			}
		}

		return array_values( array_unique( $ids ) );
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

		$requested = array_values(
			array_filter(
				array_map( 'sanitize_text_field', (array) ( $input['collection_ids'] ?? array() ) )
			)
		);

		if ( empty( $requested ) ) {
			return $this->error( 'missing_collections', __( 'At least one collection id is required. To take a product out of collections, use mode remove with their ids.', 'surecart' ) );
		}

		$mode = (string) ( $input['mode'] ?? 'add' );
		$mode = in_array( $mode, array( 'add', 'remove', 'replace' ), true ) ? $mode : 'add';

		// The platform accepts an unknown id silently, so `replace` with a term id would clear the product.
		$known   = $this->known_collections();
		$unknown = array_values( array_diff( $requested, array_keys( $known ) ) );

		if ( ! empty( $unknown ) ) {
			return $this->error(
				'unknown_collection',
				sprintf(
					/* translators: 1: comma-separated unknown ids, 2: comma-separated known platform ids. */
					__( 'These are not collections on this store: %1$s. Nothing was written. Use the `collection_id` from list-product-collections, not `id` — `id` is the WordPress term. Known collection ids: %2$s.', 'surecart' ),
					implode( ', ', $unknown ),
					implode( ', ', array_keys( $known ) ) ? implode( ', ', array_keys( $known ) ) : __( 'none yet — create one with create-product-collection.', 'surecart' )
				)
			);
		}

		$product = Product::with( array( 'product_collections' ) )->find( $id );

		if ( is_wp_error( $product ) ) {
			return $product;
		}

		$was = $this->current_ids( $product );

		if ( 'add' === $mode ) {
			$now = array_values( array_unique( array_merge( $was, $requested ) ) );
		} elseif ( 'remove' === $mode ) {
			$now = array_values( array_diff( $was, $requested ) );
		} else {
			$now = array_values( array_unique( $requested ) );
		}

		sort( $was );
		$sorted_now = $now;
		sort( $sorted_now );

		if ( $was === $sorted_now ) {
			return $this->success(
				array(
					'product'   => $id,
					'mode'      => $mode,
					'unchanged' => true,
					'was'       => $was,
					'now'       => $was,
				)
			);
		}

		$updated = Product::update(
			array(
				'id'                  => $id,
				'product_collections' => $now,
			)
		);

		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		$saved = $this->current_ids( $updated );

		return $this->success(
			array(
				'product'   => $id,
				'mode'      => $mode,
				'unchanged' => false,
				'was'       => $was,
				'now'       => $saved ? $saved : $now,
			)
		);
	}
}
