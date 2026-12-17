<?php

namespace SureCart\AIBuilder\Rules;

/**
 * One thing wrong with a document, and the element it concerns.
 */
class Problem implements \JsonSerializable {
	/**
	 * The sentence shown to whoever fixes the document.
	 *
	 * @var string
	 */
	protected $message;

	/**
	 * The element this is about, or '' for a whole-document problem.
	 *
	 * @var string
	 */
	protected $tag;

	/**
	 * Constructor.
	 *
	 * @param string $message The sentence.
	 * @param string $tag     The element tag, if this is about one.
	 */
	public function __construct( $message, $tag = '' ) {
		$this->message = (string) $message;
		$this->tag     = (string) $tag;
	}

	/**
	 * The sentence.
	 *
	 * @return string
	 */
	public function message() {
		return $this->message;
	}

	/**
	 * The element this concerns, or ''.
	 *
	 * @return string
	 */
	public function tag() {
		return $this->tag;
	}

	/**
	 * Serialize as the bare message, since `problems` is a documented array of strings on the wire.
	 *
	 * @return string
	 */
	#[\ReturnTypeWillChange]
	public function jsonSerialize() {
		return $this->message;
	}

	/**
	 * Stringify as the bare message.
	 *
	 * @return string
	 */
	public function __toString() {
		return $this->message;
	}
}
