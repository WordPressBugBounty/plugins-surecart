<?php

namespace SureCart\Models;

class Component {
	/**
	 * Holds the data for the component.
	 *
	 * @var array
	 */
	protected $data = [];

	/**
	 * Holds the component tag.
	 *
	 * @var string
	 */
	protected $tag = '';

	/**
	 * Holds the component id selector.
	 *
	 * @var string
	 */
	protected $id = '';

	/**
	 * How many times each id has been rendered in this request.
	 *
	 * @var int[]
	 */
	private static $rendered_ids = [];

	/**
	 * Prevent php warnings.
	 */
	final public function __construct() {}

	/**
	 * Data to pass to the component.
	 *
	 * @param array $args Args to pass.
	 * @return this
	 */
	protected function with( $args ) {
		$this->data = apply_filters( 'surecart/components/props', array_merge( $this->data, $args ), $this->tag, $this );
		return $this;
	}

	/**
	 * Set the tag for the component.
	 *
	 * @param string $tag Tag for the component.
	 * @return this
	 */
	protected function tag( $tag ) {
		$this->tag = $tag;
		return $this;
	}

	/**
	 * Set the id for the component.
	 *
	 * @param string $id The id to set.
	 * @return this
	 */
	protected function id( $id ) {
		$this->id = $id;
		return $this;
	}

	/**
	 * Get an id no other component on the page has.
	 *
	 * Props are assigned by id, so a repeated id leaves every component after the first without data.
	 * The first keeps the plain id, since sites may target it.
	 *
	 * @return string
	 */
	private function uniqueId() {
		$count = ( self::$rendered_ids[ $this->id ] ?? 0 ) + 1;

		self::$rendered_ids[ $this->id ] = $count;

		return 1 === $count ? $this->id : "$this->id-$count";
	}

	/**
	 * Render the component.
	 *
	 * @param string $inner_html Inner html for the component.
	 * @return string
	 */
	protected function render( $inner_html = '' ) {
		$id = $this->uniqueId();
		\SureCart::assets()->addComponentData(
			$this->tag,
			"#$id",
			$this->data
		);
		$inner_html = apply_filters( 'surecart/dashboard/subscription/inner_html', $inner_html, $this->tag, $this->data );
		return "<$this->tag id='$id'>$inner_html</$this->tag>";
	}

	/**
	 * Forward call to method
	 *
	 * @param string $method Method to call.
	 * @param mixed  $params Method params.
	 */
	public function __call( $method, $params ) {
		return call_user_func_array( [ $this, $method ], $params );
	}

	/**
	 * Static Facade Accessor
	 *
	 * @param string $method Method to call.
	 * @param mixed  $params Method params.
	 *
	 * @return mixed
	 */
	public static function __callStatic( $method, $params ) {
		return call_user_func_array( [ new static(), $method ], $params );
	}
}
