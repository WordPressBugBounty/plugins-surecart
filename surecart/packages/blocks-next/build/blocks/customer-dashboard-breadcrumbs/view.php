<nav <?php echo get_block_wrapper_attributes( [ 'class' => 'sc-customer-breadcrumbs' ] ); ?> aria-label="<?php esc_attr_e( 'Breadcrumb', 'surecart' ); ?>">
	<ol role="list">
		<?php foreach ( $crumbs as [ $label, $url ] ) : ?>
			<li>
				<?php if ( $url ) : ?>
					<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php else : ?>
					<span aria-current="page"><?php echo esc_html( $label ); ?></span>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ol>
</nav>
