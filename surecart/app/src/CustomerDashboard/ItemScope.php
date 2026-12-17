<?php

namespace SureCart\CustomerDashboard;

/**
 * The item a list template is rendering, so field and action blocks inside it read that item
 * instead of the record the URL points at.
 */
class ItemScope {
	/**
	 * Item stacks, keyed by resource name.
	 *
	 * @var array
	 */
	protected $stacks = [];

	/**
	 * Render with an item in scope.
	 *
	 * @param string   $resource Resource name.
	 * @param object   $item     Item.
	 * @param callable $render   Renders while the item is in scope.
	 *
	 * @return string
	 */
	public function with( string $resource, $item, callable $render ): string {
		$this->stacks[ $resource ][] = $item;
		try {
			return (string) $render();
		} finally {
			array_pop( $this->stacks[ $resource ] );
		}
	}

	/**
	 * The innermost item in scope.
	 *
	 * @param string $resource Resource name.
	 *
	 * @return object|null
	 */
	public function current( string $resource ) {
		return empty( $this->stacks[ $resource ] ) ? null : end( $this->stacks[ $resource ] );
	}
}
