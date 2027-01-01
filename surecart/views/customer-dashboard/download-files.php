<?php
/**
 * A purchase's files, each with a button that fetches a short-lived signed link and follows it.
 *
 * @var array  $downloads   Download models.
 * @var string $customer_id The purchase's customer id.
 */

$downloads = (array) ( $downloads ?? [] );
if ( empty( $downloads ) || empty( $customer_id ) ) {
	return;
}
?>
<ul class="sc-customer-files" role="list">
	<?php foreach ( $downloads as $download ) : ?>
		<?php
		$media = $download->media ?? null;
		if ( empty( $media->id ) ) {
			continue;
		}
		$version     = $media->release_json->version ?? '';
		$request_key = \SureCart::customerDashboard()->requestKey(
			[
				'path'              => add_query_arg( 'expose_for', 60, 'surecart/v1/customers/' . rawurlencode( $customer_id ) . '/expose/' . rawurlencode( $media->id ) ),
				'method'            => 'GET',
				'followResponseUrl' => true,
			]
		);
		?>
		<li
			class="sc-customer-files__file"
			<?php
			echo wp_kses_data(
				wp_interactivity_data_wp_context(
					[
						'busy'  => false,
						'error' => '',
					]
				)
			);
			?>
		>
			<span class="sc-customer-files__name" title="<?php echo esc_attr( $media->filename ?? ( $download->name ?? '' ) ); ?>"><?php echo esc_html( $media->filename ?? ( $download->name ?? '' ) ); ?></span>
			<?php if ( ! empty( $media->byte_size ) ) : ?>
				<span class="sc-customer-files__size"><?php echo esc_html( \SureCart\CustomerDashboard\Markup::bytes( (int) $media->byte_size ) ); ?></span>
			<?php endif; ?>
			<?php if ( $version ) : ?>
				<span class="sc-tag sc-tag--primary sc-tag--small sc-customer-files__version"><?php echo esc_html( 'v' . $version ); ?></span>
			<?php endif; ?>
			<button
				type="button"
				class="sc-button sc-button--standard sc-button--default sc-button--small sc-button--has-label sc-button-reset sc-customer-files__download"
				data-wp-on--click="actions.request"
				data-sc:key="<?php echo esc_attr( $request_key ); ?>"
				data-wp-bind--aria-disabled="context.busy"
				data-wp-class--sc-button--busy="context.busy"
			><span class="sc-spinner" aria-hidden="true"></span><span class="sc-button__label"><?php esc_html_e( 'Download', 'surecart' ); ?><span class="sc-screen-reader-text"> <?php echo esc_html( $media->filename ?? ( $download->name ?? '' ) ); ?></span></span></button>
			<span class="sc-customer-action__error" role="alert" data-wp-text="context.error" data-wp-bind--hidden="!context.error" hidden></span>
		</li>
	<?php endforeach; ?>
</ul>
