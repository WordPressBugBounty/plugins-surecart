<?php
	/*
	 * Render before <head> so block layout styles are collected before wp_head() prints them.
	 */
	$rendered_template = surecart_get_the_block_template_html( $content );
	?>
	<!DOCTYPE html>
	<html <?php language_attributes(); ?>>
	<head>
		<meta charset="<?php bloginfo( 'charset' ); ?>" />
		<?php // Core hooks this tag only when a block template resolved, so classic themes would render zoomed out on phones. ?>
		<?php // has_action() returns the priority, and core hooks the tag at 0. ?>
		<?php if ( false === has_action( 'wp_head', '_block_template_viewport_meta_tag' ) ) : ?>
			<meta name="viewport" content="width=device-width, initial-scale=1" />
		<?php endif; ?>
		<?php wp_head(); ?>
	</head>

	<body <?php body_class(); ?>>
		<?php wp_body_open(); ?>

		<?php echo $rendered_template; // phpcs:ignore WordPress.Security.EscapeOutput ?>

		<?php wp_footer(); ?>
	</body>
</html>
