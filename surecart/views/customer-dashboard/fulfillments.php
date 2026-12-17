<?php
/**
 * Shipments of an order, or an "Order Received" notice while a shippable order awaits one.
 *
 * @var array $fulfillments      Fulfillment models.
 * @var bool  $awaiting_shipment Whether to show the pre-shipment notice instead.
 */

use SureCart\CustomerDashboard\Markup;

$fulfillments = (array) ( $fulfillments ?? [] );

$labels = [
	'unshipped'       => [ __( 'Not Shipped', 'surecart' ), 'default' ],
	'shipped'         => [ __( 'Shipped', 'surecart' ), 'info' ],
	'delivered'       => [ __( 'Delivered', 'surecart' ), 'success' ],
	'label_purchased' => [ __( 'Preparing to Ship', 'surecart' ), 'info' ],
	'in_transit'      => [ __( 'In Transit', 'surecart' ), 'warning' ],
	'returned'        => [ __( 'Returned', 'surecart' ), 'danger' ],
	'failed'          => [ __( 'Delivery Failed', 'surecart' ), 'danger' ],
	'voided'          => [ __( 'Preparing to Ship', 'surecart' ), 'info' ],
];

$icon = static fn( $name ) => wp_kses( \SureCart::svg()->get( $name, [ 'aria-hidden' => 'true' ] ), sc_allowed_svg_html() );

if ( empty( $fulfillments ) && empty( $awaiting_shipment ) ) {
	return;
}

echo Markup::view( 'customer-dashboard/section-header', [ 'title' => esc_html( _n( 'Shipment', 'Shipments', max( 1, count( $fulfillments ) ), 'surecart' ) ) ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

if ( empty( $fulfillments ) ) : ?>
	<div class="sc-customer-card sc-customer-card--rows">
		<div class="sc-customer-fulfillment__header">
			<?php echo Markup::badge( __( 'Order Received', 'surecart' ), 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span><?php esc_html_e( 'Your item will ship soon.', 'surecart' ); ?></span>
		</div>
	</div>
	<?php
	return;
endif;
?>
<?php foreach ( $fulfillments as $fulfillment ) : ?>
	<?php
	// A purchased label wins over a voided one it replaced.
	$shipments = (array) ( $fulfillment->shipments->data ?? [] );
	$purchased = array_values( array_filter( $shipments, fn( $s ) => 'purchased' === ( $s->status ?? '' ) ) );
	$active    = array_values( array_filter( $shipments, fn( $s ) => 'voided' !== ( $s->status ?? '' ) ) );
	$shipment  = $purchased[0] ?? $active[0] ?? $shipments[0] ?? null;
	$status    = 'voided' === ( $shipment->status ?? '' ) ? 'voided' : ( $fulfillment->shipment_status ?? 'unshipped' );
	$tracked   = 'purchased' === ( $shipment->status ?? '' ) && ! empty( $shipment->tracking_number );
	$trackings = $tracked
		? [ (object) [ 'number' => $shipment->tracking_number, 'url' => $shipment->tracking_url ?? '' ] ]
		: (array) ( $fulfillment->trackings->data ?? [] );
	[ $label, $type ] = $labels[ $status ] ?? [ $status, 'default' ];
	?>
	<div class="sc-customer-card sc-customer-card--rows sc-customer-fulfillment">
		<div class="sc-customer-fulfillment__header">
			<?php echo Markup::badge( $label, $type ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<bdi>#<?php echo esc_html( $fulfillment->number ?? '' ); ?></bdi>
		</div>
		<?php if ( $trackings ) : ?>
			<div class="sc-customer-fulfillment__trackings">
				<?php echo $icon( 'truck' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<div>
					<div class="sc-customer-fulfillment__trackings-title">
						<?php
						echo esc_html(
							$tracked && ! empty( $shipment->carrier )
								/* translators: %s: shipping carrier */
								? sprintf( __( 'Tracking number via %s', 'surecart' ), $shipment->carrier )
								: _n( 'Tracking number', 'Tracking numbers', count( $trackings ), 'surecart' )
						);
						?>
					</div>
					<?php foreach ( $trackings as $tracking ) : ?>
						<?php if ( ! empty( $tracking->url ) ) : ?>
							<a href="<?php echo esc_url( $tracking->url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $tracking->number ?? '' ); ?></a>
						<?php else : ?>
							<span><?php echo esc_html( $tracking->number ?? '' ); ?></span>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>
		<?php foreach ( (array) ( $fulfillment->fulfillment_items->data ?? [] ) as $fulfillment_item ) : ?>
			<?php $product = $fulfillment_item->line_item->price->product ?? null; ?>
			<div class="sc-customer-fulfillment__item">
				<span><?php echo esc_html( $product->name ?? '' ); ?></span>
				<?php /* translators: %d: quantity */ ?>
				<span><?php echo esc_html( sprintf( __( 'Qty: %d', 'surecart' ), (int) ( $fulfillment_item->quantity ?? 0 ) ) ); ?></span>
			</div>
		<?php endforeach; ?>
	</div>
<?php endforeach; ?>
