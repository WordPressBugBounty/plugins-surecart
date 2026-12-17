<?php

$option_value = $block->context['surecart/variantOption/value'] ?? null;

// Outside a pill there is no option value to name.
if ( ! isset( $option_value ) ) {
	return '';
}

return 'file:./view.php';
