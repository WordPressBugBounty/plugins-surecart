<div <?php echo get_block_wrapper_attributes( [ 'class' => 'sc-customer-logo' ] ); ?>>
	<a href="<?php echo esc_url( $home_url ); ?>" rel="home">
		<?php if ( $logo_url ) : ?>
			<img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" style="max-width: <?php echo esc_attr( $width ); ?>" />
		<?php else : ?>
			<?php echo esc_html( get_bloginfo( 'name' ) ); ?>
		<?php endif; ?>
	</a>
</div>
