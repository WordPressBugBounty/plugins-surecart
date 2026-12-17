<?php
/**
 * New password and its confirmation, validated by the browser before the form submits.
 */

$password_id = wp_unique_id( 'sc-customer-password-' );
$confirm_id  = wp_unique_id( 'sc-customer-password-confirm-' );
?>
<div class="sc-form-group">
	<label class="sc-form-label" for="<?php echo esc_attr( $password_id ); ?>"><?php esc_html_e( 'New Password', 'surecart' ); ?></label>
	<input
		id="<?php echo esc_attr( $password_id ); ?>"
		class="sc-form-control"
		type="password"
		name="password"
		autocomplete="new-password"
		required
		pattern="(?=.*?[#?!@$%^&amp;*\-]).{6,}"
		title="<?php esc_attr_e( 'Use at least 6 characters, including a special character (#?!@$%^&*-).', 'surecart' ); ?>"
		data-wp-on--input="actions.updateField"
		data-wp-on--change="surecart/customer-account::actions.matchPassword"
	/>
</div>
<div class="sc-form-group">
	<label class="sc-form-label" for="<?php echo esc_attr( $confirm_id ); ?>"><?php esc_html_e( 'Confirm Password', 'surecart' ); ?></label>
	<input
		id="<?php echo esc_attr( $confirm_id ); ?>"
		class="sc-form-control"
		type="password"
		autocomplete="new-password"
		required
		data-sc-password-confirm="<?php esc_attr_e( 'Passwords do not match.', 'surecart' ); ?>"
		data-wp-on--input="surecart/customer-account::actions.matchPassword"
	/>
</div>
