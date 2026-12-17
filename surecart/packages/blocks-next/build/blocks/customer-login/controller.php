<?php
if ( ! \SureCart::customerDashboard()->templates()->showsSignIn() ) {
	return '';
}

$title   = ! empty( $attributes['title'] ) ? $attributes['title'] : __( 'Sign in to your account', 'surecart' );
$context = [
	'step'         => 'email',
	'email'        => '',
	'password'     => '',
	'code'         => '',
	'busy'         => false,
	'error'        => '',
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- validated by the login endpoint.
	'redirectTo'   => isset( $_GET['redirect_to'] ) ? esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ) : '',
	'genericError' => __( 'Something went wrong. Please try again.', 'surecart' ),
	'invalidCode'  => __( 'Verification code is not valid. Please try again.', 'surecart' ),
];

wp_interactivity_state(
	'surecart/customer-account',
	[
		'isEmailStep'    => true,
		'isPasswordStep' => false,
		'isCodeStep'     => false,
	]
);

$email_id    = wp_unique_id( 'sc-customer-login-email-' );
$password_id = wp_unique_id( 'sc-customer-login-password-' );
$code_id     = wp_unique_id( 'sc-customer-login-code-' );

return 'file:./view.php';
