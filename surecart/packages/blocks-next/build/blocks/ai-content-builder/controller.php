<?php
/**
 * The document is rendered by ContentBlockService, which owns the carrier/viewed post resolution
 * and the staged-preview lookup. This folder only registers the block and its assets.
 */
$html = \SureCart::resolve( 'surecart.ai_builder.block' )->render( $attributes );

if ( '' === $html ) {
	return '';
}

return 'file:./view.php';
