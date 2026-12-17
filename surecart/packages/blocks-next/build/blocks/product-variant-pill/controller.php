<?php

// Namespaced first, bare as a fallback — see the context comment in product-variant-pills/radio.php.
$option_value = $block->context['surecart/variantOption/value'] ?? $block->context['value'] ?? null;
$option_name  = $block->context['surecart/variantOption/name'] ?? $block->context['name'] ?? '';

if ( ! isset( $option_value ) ) {
	return;
}

return 'file:./view.php';
