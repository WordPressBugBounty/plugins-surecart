<div <?php echo get_block_wrapper_attributes( [ 'class' => 'wp-block-button ' . $width_class ] ); ?>>
	<button
		type="submit"
		class="wp-block-button__link wp-element-button sc-button__link <?php echo ! empty( $styles['classnames'] ) ? esc_attr( $styles['classnames'] ) : ''; ?>"
		style="<?php echo ! empty( $styles['css'] ) ? esc_attr( $styles['css'] ) : ''; ?>"
	>
		<span class="sc-button__link-text"><?php echo wp_kses_post( $text ); ?></span>
	</button>
</div>
