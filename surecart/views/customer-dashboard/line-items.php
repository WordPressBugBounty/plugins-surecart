<?php
/**
 * Read-only line items. Bundle parents come first and list their components; components the
 * API also returns at the top level are skipped, as they render nested.
 *
 * @var array $line_items Line item models.
 */

$line_items = array_values( array_filter( (array) ( $line_items ?? [] ), fn( $item ) => is_object( $item ) && empty( $item->component_line_item ) ) );
usort( $line_items, fn( $a, $b ) => (int) empty( $a->is_bundle_parent ) <=> (int) empty( $b->is_bundle_parent ) );

if ( empty( $line_items ) ) {
	return;
}
?>
<ul class="sc-customer-line-items" role="list">
	<?php foreach ( $line_items as $line_item ) : ?>
		<?php
		$product  = $line_item->price->product ?? null;
		$image    = $line_item->image ?? null;
		$interval = trim( ( $line_item->price->short_interval_text ?? '' ) . ' ' . ( $line_item->price->short_interval_count_text ?? '' ) );
		$children = ! empty( $line_item->is_bundle_parent ) ? (array) ( $line_item->component_line_items->data ?? [] ) : [];
		?>
		<li class="sc-product-line-item">
			<div class="sc-product-line-item__item<?php echo ! empty( $image->src ) ? ' sc-product-line-item__item--has-image' : ''; ?>">
				<?php if ( ! empty( $image->src ) ) : ?>
					<img class="sc-product-line-item__image" src="<?php echo esc_url( $image->src ); ?>" alt="<?php echo esc_attr( $image->alt ?? '' ); ?>" loading="lazy" />
				<?php endif; ?>
				<div class="sc-product-line-item__text">
					<div class="sc-product-line-item__text-details">
						<span class="sc-product-line-item__title"><?php echo esc_html( $product->name ?? '' ); ?></span>
						<?php if ( ! empty( $line_item->variant_display_options ) ) : ?>
							<span class="sc-product-line-item__description"><?php echo esc_html( $line_item->variant_display_options ); ?></span>
						<?php endif; ?>
						<?php if ( ! empty( $line_item->price->name ) ) : ?>
							<span class="sc-product-line-item__description"><?php echo esc_html( $line_item->price->name ); ?></span>
						<?php endif; ?>
						<?php if ( ! empty( $line_item->purchasable_status_display ) ) : ?>
							<span class="sc-product-line-item__description"><?php echo esc_html( $line_item->purchasable_status_display ); ?></span>
						<?php endif; ?>
						<?php foreach ( (array) ( $line_item->fees->data ?? [] ) as $fee ) : ?>
							<span class="sc-product-line-item__description"><?php echo esc_html( trim( ( $fee->display_amount ?? '' ) . ' ' . ( $fee->description ?? '' ) ) ); ?></span>
						<?php endforeach; ?>
						<?php /* translators: %d: quantity */ ?>
						<span class="sc-product-line-item__description"><?php echo esc_html( sprintf( __( 'Qty: %d', 'surecart' ), (int) ( $line_item->quantity ?? 1 ) ) ); ?></span>
						<?php if ( ! empty( $line_item->display_note ) ) : ?>
							<span class="sc-product-line-item__description"><?php echo esc_html( $line_item->display_note ); ?></span>
						<?php endif; ?>
					</div>
				</div>
				<div class="sc-product-line-item__price">
					<?php if ( ! empty( $line_item->scratch_display_amount ) && $line_item->scratch_display_amount !== ( $line_item->subtotal_display_amount ?? '' ) ) : ?>
						<span class="sc-product-line-item__item__scratch-price"><?php echo esc_html( $line_item->scratch_display_amount ); ?></span>
					<?php endif; ?>
					<span class="sc-product-line-item__amount">
						<?php echo esc_html( $line_item->subtotal_display_amount ?? '' ); ?>
						<?php if ( '' !== $interval ) : ?>
							<span class="sc-product-line-item__description"><?php echo esc_html( $interval ); ?></span>
						<?php endif; ?>
					</span>
					<?php if ( ! empty( $line_item->price->trial_text ) ) : ?>
						<span class="sc-product-line-item__description"><?php echo esc_html( $line_item->price->trial_text ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $product->review_url ) ) : ?>
						<a class="sc-button sc-button--standard sc-button--default sc-button--small sc-button--has-label sc-button-reset sc-customer-line-items__review" href="<?php echo esc_url( $product->review_url ); ?>" target="_blank" rel="noopener">
							<span class="sc-button__label"><?php esc_html_e( 'Review Product', 'surecart' ); ?></span>
							<span class="sc-screen-reader-text"><?php echo esc_html( $product->name ?? '' ); ?></span>
						</a>
					<?php endif; ?>
				</div>
			</div>
			<?php if ( $children ) : ?>
				<ul class="sc-customer-line-items__components" role="list">
					<?php foreach ( $children as $child ) : ?>
						<li>
							<?php echo esc_html( $child->price->product->name ?? '' ); ?>
							<?php /* translators: %d: quantity */ ?>
							<span class="sc-product-line-item__description"><?php echo esc_html( sprintf( __( 'Qty: %d', 'surecart' ), (int) ( $child->quantity ?? 1 ) ) ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</li>
	<?php endforeach; ?>
</ul>
