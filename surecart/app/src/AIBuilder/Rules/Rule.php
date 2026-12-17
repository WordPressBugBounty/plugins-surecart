<?php

namespace SureCart\AIBuilder\Rules;

/**
 * One whole-document check. Checks that need the open-tag stack stay in `ContentCompiler`.
 */
interface Rule {
	/**
	 * Everything wrong with this document, as far as this rule is concerned.
	 *
	 * @param string $document    The authored document.
	 * @param string $destination one of `ContentCompiler::destinations()`.
	 *
	 * @return Problem[]
	 */
	public function check( $document, $destination );
}
