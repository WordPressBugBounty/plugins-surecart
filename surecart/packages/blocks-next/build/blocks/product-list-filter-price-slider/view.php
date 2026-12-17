<div
	<?php echo get_block_wrapper_attributes( [ 'class' => 'sc-price-filter__range' ] ); ?>
	data-wp-interactive='{ "namespace": "surecart/price-range" }'
	data-wp-bind--hidden="!state.ready"
	data-wp-init="callbacks.init"
	hidden
>
	<div
		class="sc-price-filter__slider"
		style="<?php echo esc_attr( $slider_style ); ?>"
		data-currency="<?php echo esc_attr( $currency_code ); ?>"
		data-locale="<?php echo esc_attr( $locale ); ?>"
	>
		<?php foreach ( $thumbs as $bound => $thumb ) : ?>
			<input
				type="range"
				class="sc-price-filter__thumb"
				min="0"
				max="<?php echo esc_attr( $prices->inputValue( $scale['max'] ) ); ?>"
				step="<?php echo esc_attr( $prices->inputValue( $scale['step'] ) ); ?>"
				value="<?php echo esc_attr( $prices->inputValue( $thumb['value'] ) ); ?>"
				aria-label="<?php echo esc_attr( $thumb['label'] ); ?>"
				aria-valuetext="<?php echo esc_attr( $prices->format( $thumb['value'] ) ); ?>"
				data-sc-price-thumb="<?php echo esc_attr( $bound ); ?>"
				data-wp-on--input="actions.slide"
				data-wp-on--change="actions.release"
			/>
		<?php endforeach; ?>
	</div>

	<?php // Shown only without the From and To block; the thumbs already announce their amounts. ?>
	<div class="sc-price-filter__readout" aria-hidden="true">
		<?php foreach ( $thumbs as $bound => $thumb ) : ?>
			<span data-sc-price-readout="<?php echo esc_attr( $bound ); ?>"><?php echo esc_html( $prices->format( $thumb['value'] ) ); ?></span>
		<?php endforeach; ?>
	</div>
</div>
