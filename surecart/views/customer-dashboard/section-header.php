<?php
/**
 * A section heading with links beside it, shared by list and record blocks.
 *
 * @var string $title    Heading (may hold basic formatting); '' for none.
 * @var array  $links    Each [ label, icon, href ].
 * @var string $view_all "View all" URL, or ''.
 * @var string $name     What "View all" names for screen readers; the title by default.
 */

$title    = $title ?? '';
$links    = (array) ( $links ?? [] );
$view_all = $view_all ?? '';
$name     = $name ?? $title;

if ( '' === $title && ! $links && ! $view_all ) {
	return;
}
?>
<header class="sc-customer-list__header">
	<?php if ( '' !== $title ) : ?>
		<h2 class="sc-customer-list__title"><?php echo wp_kses_post( $title ); ?></h2>
	<?php endif; ?>
	<?php if ( $links ) : ?>
		<div class="sc-customer-list__actions">
			<?php foreach ( $links as $link ) : ?>
				<a class="sc-customer-list__view-all" href="<?php echo esc_url( $link['href'] ?? '' ); ?>">
					<?php if ( ! empty( $link['icon'] ) ) : ?>
						<?php echo wp_kses( \SureCart::svg()->get( $link['icon'], [ 'aria-hidden' => 'true' ] ), sc_allowed_svg_html() ); ?>
					<?php endif; ?>
					<?php echo esc_html( $link['label'] ?? '' ); ?>
				</a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
	<?php if ( $view_all ) : ?>
		<?php /* translators: %s: list title, e.g. "Order History" */ ?>
		<a class="sc-customer-list__view-all" href="<?php echo esc_url( $view_all ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'View all %s', 'surecart' ), wp_strip_all_tags( $name ) ) ); ?>">
			<?php esc_html_e( 'View all', 'surecart' ); ?>
			<?php echo wp_kses( \SureCart::svg()->get( is_rtl() ? 'chevron-left' : 'chevron-right', [ 'aria-hidden' => 'true' ] ), sc_allowed_svg_html() ); ?>
		</a>
	<?php endif; ?>
</header>
