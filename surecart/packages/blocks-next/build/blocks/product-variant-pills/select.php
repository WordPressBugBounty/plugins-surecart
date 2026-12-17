<?php
// Unique per select on the page (e.g. the same picker in the column and the sticky bar).
$select_id = 'sc-select-option-' . sanitize_title( $option->name ) . '-' . \SureCart::block()->instance( 'sc-select-option-' . sanitize_title( $option->name ) );

// Enqueue the select styles.
wp_enqueue_style( 'surecart-select' );
?>

<label class="<?php echo esc_attr( $label_class ); ?>" for="<?php echo esc_attr( $select_id ); ?>">
	<?php echo wp_kses_post( $pill_group_label ?? $option->name ); ?>
</label>

<div class="sc-select-option__wrapper">
	<select class="sc-form-select" data-wp-on--change="callbacks.setOption" id="<?php echo esc_attr( $select_id ); ?>">
		<?php foreach ( $option->values as $key => $value ) : ?>
		<option
			value="<?php echo esc_attr( $value ); ?>"
			data-wp-bind--selected="state.isOptionSelected"
			<?php
			echo wp_kses_data(
				wp_interactivity_data_wp_context(
					array(
						'option_value'      => $value,
						'option_name'       => $option->name,
						'option_name_slug'  => sanitize_title( $option->name ),
						'option_value_slug' => sanitize_title( $value ),
					)
				)
			);
			?>
			>
				<?php echo esc_html( $value ); ?>
		</option>
	<?php endforeach; ?>
	</select>
</div>