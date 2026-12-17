<?php
/**
 * One dashboard navigation link.
 *
 * @var array  $item       [ icon_name, name, active, href ].
 * @var string $label      Label; may hold basic formatting.
 * @var bool   $show_icons Whether to show the icon.
 * @var string $wrapper    Optional wrapper attributes (already escaped).
 */

$active = ! empty( $item['active'] );
?>
<li <?php echo $wrapper ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<a class="sc-customer-nav__item<?php echo $active ? ' is-active' : ''; ?>" href="<?php echo esc_url( $item['href'] ?? '' ); ?>"<?php echo $active ? ' aria-current="page"' : ''; ?>>
		<?php if ( ! empty( $show_icons ) && ! empty( $item['icon_name'] ) ) : ?>
			<?php echo wp_kses( \SureCart::svg()->get( $item['icon_name'], [ 'class' => 'sc-customer-nav__icon', 'aria-hidden' => 'true' ] ), sc_allowed_svg_html() ); ?>
		<?php endif; ?>
		<span><?php echo wp_kses( $label ?? ( $item['name'] ?? '' ), [ 'strong' => [], 'em' => [] ] ); ?></span>
	</a>
</li>
