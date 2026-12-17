<span
	<?php
	echo get_block_wrapper_attributes(
		array(
			'class' => $class,
			'style' => $style,
		)
	);
	?>
>
	<?php
	// withLightbox( false ): a swatch is a control. Opening a lightbox would swallow the click
	// that selects the variant.
	echo wp_kses(
		$media->withLightbox( false )->html(
			$attributes['size'] ?? 'thumbnail',
			array(
				'loading' => 'lazy',
				'alt'     => $block->context['surecart/variantOption/value'] ?? '',
			)
		),
		sc_allowed_svg_html()
	);
	?>
</span>
