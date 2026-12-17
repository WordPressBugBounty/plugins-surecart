<?php

namespace SureCart\AIBuilder\Rules;

/**
 * Report script, which is removed on the way into the database.
 */
class ScriptRule implements Rule {
	/**
	 * The sanitizer.
	 *
	 * @var ScriptSanitizer
	 */
	protected $sanitizer;

	/**
	 * Constructor.
	 *
	 * @param ScriptSanitizer|null $sanitizer The sanitizer.
	 */
	public function __construct( $sanitizer = null ) {
		$this->sanitizer = $sanitizer ? $sanitizer : new ScriptSanitizer();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $document    The authored document.
	 * @param string $destination Where it will render.
	 * @return Problem[]
	 */
	public function check( $document, $destination ) {
		if ( $document === $this->sanitizer->clean( $document ) ) {
			return array();
		}

		$problems = array();

		// Usually an icon, not script, so it gets its own fix rather than the script warning.
		$without_svg = (string) preg_replace( '#<svg\b[\s\S]*?</svg\s*>#i', '', $document );

		if ( $without_svg !== $document ) {
			$problems[] = new Problem(
				__( 'This document contains an inline <svg>. SVG can carry script, so it is turned into visible text when the document is saved by anyone without the unfiltered_html capability. For an icon use <sc-icon icon-name="…"></sc-icon> (arrow-right, chevron-left and the other names the vocabulary lists); draw a decorative shape with CSS instead.', 'surecart' )
			);
		}

		if ( $without_svg === $this->sanitizer->clean( $without_svg ) ) {
			return $problems;
		}

		$problems[] = new Problem(
			__( 'This document contains script — a <script> tag, an on* event handler, a javascript: URL, or a data-wp-bind-- directive on an attribute that loads or runs something (href, src, srcdoc, innerHTML; bind only hidden, disabled, aria-*, data-* and similar). It is removed when the document is saved by anyone without the unfiltered_html capability, and for everyone else it would run for every visitor. Use the surecart/ai-content namespace for behaviour: actions.toggle, open, close, select, and actions.railPrev / actions.railNext with callbacks.railInit for carousels. Anything beyond that belongs in a theme or plugin script.', 'surecart' )
		);

		return $problems;
	}
}
