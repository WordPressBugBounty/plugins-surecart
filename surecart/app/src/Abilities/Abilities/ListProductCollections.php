<?php

namespace SureCart\Abilities\Abilities;

/**
 * List the product collections a document can filter a list by.
 */
class ListProductCollections extends AbstractAbility {

	/**
	 * The taxonomy that holds product collections.
	 *
	 * @var string
	 */
	const TAXONOMY = 'sc_collection';

	/**
	 * A collection term's platform id, or '' for one created locally that was never synced.
	 *
	 * @param \WP_Term $term The collection term.
	 * @return string
	 */
	public static function platform_id( $term ): string {
		return (string) get_term_meta( $term->term_id, 'sc_id', true );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'surecart/list-product-collections';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'List Product Collections', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'List this store\'s product collections with the slug, id and product count for each. These are the values a SureCart AI Content Builder document uses to build a category section.', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_annotations(): array {
		return array(
			'readonly'    => true,
			'destructive' => false,
			'idempotent'  => true,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_instructions(): string {
		return 'Two different ids come back and they are not interchangeable: `id` is the WordPress term id, and `slug` is what a document\'s `collection` attribute takes. `collection_id` is the platform id, and it is the one assign-product-collections needs. An empty `collection_id` means this collection exists only in WordPress — usually added through Products > Collections in wp-admin, which does not create it on the platform — so it can group a document\'s lists but cannot be assigned to a product.

Call this before building any category or "shop by collection" section, and pass a returned `slug` to a product list\'s `collection` attribute. Never invent a collection name: an unknown one matches nothing, and a product list that matches nothing returns the whole catalogue rather than failing, so a five-panel category section silently shows the same products in every panel. Read `count` too — a collection with no products makes a panel that renders empty, which is worth telling the merchant about before you build it rather than after.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function check_permission(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_input_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'include_empty' => array(
					'type'        => 'boolean',
					'default'     => true,
					'description' => __( 'Include collections with no products. They are worth seeing, so they are returned by default.', 'surecart' ),
				),
			),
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
				'collections' => array( 'type' => 'array' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The input data.
	 */
	public function execute( array $input ) {
		$terms = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => false === ( $input['include_empty'] ?? true ),
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		return $this->success(
			array(
				'collections' => array_map(
					function ( $term ) {
						$url = get_term_link( $term );

						return array(
							'name'          => $term->name,
							'slug'          => $term->slug,
							'id'            => (int) $term->term_id,
							'collection_id' => self::platform_id( $term ),
							'count'         => (int) $term->count,
							'url'           => is_wp_error( $url ) ? '' : $url,
						);
					},
					$terms
				),
			)
		);
	}
}
