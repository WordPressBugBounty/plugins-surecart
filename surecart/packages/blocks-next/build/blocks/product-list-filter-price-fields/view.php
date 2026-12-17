<div <?php echo get_block_wrapper_attributes( [ 'class' => 'sc-price-filter__fields' ] ); ?>>
	<?php foreach ( $fields as $bound => $field ) : ?>
		<?php // Implicit labels: the sidebar prints its content twice, so ids would collide. ?>
		<label class="sc-price-filter__field">
			<span class="sc-price-filter__field-label"><?php echo esc_html( $field['label'] ); ?><span class="sc-screen-reader-text"> <?php echo esc_html( $currency_hint ); ?></span></span>
			<span class="sc-input-group">
				<span class="sc-input-group-text" aria-hidden="true"><?php echo esc_html( $symbol ); ?></span>
				<input
					class="sc-form-control"
					type="number"
					inputmode="decimal"
					min="0"
					step="<?php echo esc_attr( $step ); ?>"
					name="<?php echo esc_attr( $price_keys[ $bound ] ); ?>"
					value="<?php echo esc_attr( $prices->inputValue( $price_args[ $bound ] ) ); ?>"
					placeholder="<?php echo esc_attr( $field['placeholder'] ); ?>"
					data-sc-price-field="<?php echo esc_attr( $bound ); ?>"
					data-wp-on--input="surecart/price-range::actions.type"
				/>
			</span>
		</label>
	<?php endforeach; ?>
</div>
