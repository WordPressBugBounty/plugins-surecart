<ul <?php echo get_block_wrapper_attributes( [ 'class' => 'sc-customer-list__items' ] ); ?> role="list">
	<?php foreach ( $rows as $row ) : ?>
		<li class="sc-customer-list__item<?php echo $row['url'] ? ' sc-customer-list__item--linked' : ''; ?>">
			<?php echo $row['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php if ( $row['url'] ) : ?>
				<a class="sc-customer-list__link" href="<?php echo esc_url( $row['url'] ); ?>"><span class="sc-screen-reader-text">
					<?php
					/* translators: %s: item name, e.g. an order number */
					echo esc_html( $row['title'] ? sprintf( __( 'View %s', 'surecart' ), $row['title'] ) : __( 'View details', 'surecart' ) );
					?>
				</span></a>
			<?php endif; ?>
		</li>
	<?php endforeach; ?>
</ul>
