<?php

$media = $block->context['surecart/variantOption/image'] ?? null;

// No tagged image, no swatch: a featured-image fallback would give every swatch the same picture.
if ( empty( $media ) ) {
	return '';
}

$class = 'sc-pill-option__image ' . ( 'contain' === ( $attributes['sizing'] ?? 'cover' ) ? 'sc-is-contained' : 'sc-is-covered' );

// Each value is filtered as its own declaration: a raw "72px;position:fixed" would add rules.
$style = implode(
	';',
	array_filter(
		array_map(
			fn( $property, $value ) => '' === (string) $value ? '' : safecss_filter_attr( $property . ':' . $value ),
			array( 'aspect-ratio', 'width', 'height' ),
			array( $attributes['aspectRatio'] ?? '', $attributes['width'] ?? '', $attributes['height'] ?? '' )
		)
	)
);

return 'file:./view.php';
