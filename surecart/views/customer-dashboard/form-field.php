<?php
/**
 * A labelled input of a dashboard form. The form sends what its named controls hold.
 *
 * @var string $name         Field name; dots nest, e.g. `billing_address.city`.
 * @var string $label        Label.
 * @var string $value        Current value.
 * @var string $type         Input type.
 * @var bool   $required     Whether required.
 * @var string $autocomplete Autocomplete token.
 * @var array  $options      value => label; renders a select instead of an input.
 */

$type         = $type ?? 'text';
$value        = (string) ( $value ?? '' );
$autocomplete = $autocomplete ?? '';
$options      = $options ?? null;
$required     = ! empty( $required );
$id           = wp_unique_id( 'sc-customer-field-' );

// A saved value missing from the list would otherwise be replaced by the first option on save.
if ( is_array( $options ) && ! isset( $options[ $value ] ) ) {
	$options[ $value ] = $value;
}
?>
<div class="sc-form-group">
	<label class="sc-form-label<?php echo $required ? ' sc-customer-form__required' : ''; ?>" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
	<?php if ( is_array( $options ) ) : ?>
		<select
			id="<?php echo esc_attr( $id ); ?>"
			class="sc-form-select"
			name="<?php echo esc_attr( $name ); ?>"
			<?php echo $autocomplete ? 'autocomplete="' . esc_attr( $autocomplete ) . '"' : ''; ?>
			<?php echo $required ? 'required' : ''; ?>
		>
			<?php foreach ( $options as $option_value => $option_label ) : ?>
				<option value="<?php echo esc_attr( $option_value ); ?>" <?php selected( (string) $option_value, $value ); ?>><?php echo esc_html( $option_label ); ?></option>
			<?php endforeach; ?>
		</select>
	<?php else : ?>
		<input
			id="<?php echo esc_attr( $id ); ?>"
			class="sc-form-control"
			type="<?php echo esc_attr( $type ); ?>"
			name="<?php echo esc_attr( $name ); ?>"
			value="<?php echo esc_attr( $value ); ?>"
			<?php echo $autocomplete ? 'autocomplete="' . esc_attr( $autocomplete ) . '"' : ''; ?>
			<?php echo $required ? 'required' : ''; ?>
		/>
	<?php endif; ?>
</div>
