<?php

namespace SureCart\Abilities\Concerns;

use SureCart\Models\ProductCollection;

/**
 * Name matching shared by the abilities that create and rename collections, so neither makes a duplicate.
 */
trait FindsProductCollections {
	/**
	 * The collection with this name, matched case-insensitively, if there is one.
	 *
	 * @param string $name The collection name.
	 * @return object|null
	 */
	protected function collection_named( $name ) {
		$results = ProductCollection::where(
			array(
				'query' => $name,
				'limit' => 20,
			)
		)->get();

		if ( is_wp_error( $results ) || ! is_array( $results ) ) {
			return null;
		}

		foreach ( $results as $collection ) {
			if ( empty( $collection->id ) || empty( $collection->name ) ) {
				continue;
			}

			if ( strtolower( trim( $collection->name ) ) === strtolower( trim( $name ) ) ) {
				return $collection;
			}
		}

		return null;
	}

	/**
	 * The fields every collection ability returns about the collection it touched.
	 *
	 * @param object $collection The collection.
	 * @return array
	 */
	protected function collection_summary( $collection ): array {
		return array(
			'collection_id' => (string) $collection->id,
			'name'          => (string) $collection->name,
			'slug'          => (string) ( $collection->slug ?? '' ),
		);
	}
}
