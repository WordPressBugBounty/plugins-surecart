<?php
$width_class = in_array( (int) ( $attributes['width'] ?? 0 ), [ 25, 50, 75, 100 ], true ) ? 'has-custom-width wp-block-button__width-' . (int) $attributes['width'] : '';
$styles      = sc_get_block_styles();

// Typography is outside sc_get_block_styles(), and a <button> doesn't inherit font from the wrapper,
// so put it on the button itself. Presets ("XL") are top-level attributes, not under style.
$typography = $attributes['style']['typography'] ?? [];
if ( ! empty( $attributes['fontSize'] ) ) {
	$typography['fontSize'] = 'var:preset|font-size|' . $attributes['fontSize'];
}
if ( ! empty( $attributes['fontFamily'] ) ) {
	$typography['fontFamily'] = 'var:preset|font-family|' . $attributes['fontFamily'];
}
if ( ! empty( $typography ) ) {
	$typography_styles   = wp_style_engine_get_styles( [ 'typography' => $typography ], [ 'context' => 'block-supports' ] );
	$styles['css']        = trim( ( $styles['css'] ?? '' ) . ';' . ( $typography_styles['css'] ?? '' ), ';' );
	$styles['classnames'] = trim( ( $styles['classnames'] ?? '' ) . ' ' . ( $typography_styles['classnames'] ?? '' ) );
}
$text        = ! empty( $attributes['text'] ) ? $attributes['text'] : __( 'Apply', 'surecart' );

return 'file:./view.php';
