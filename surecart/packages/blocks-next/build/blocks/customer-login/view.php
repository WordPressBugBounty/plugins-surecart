<?php
$sc_icon    = static fn( $name ) => wp_kses( \SureCart::svg()->get( $name, [ 'aria-hidden' => 'true' ] ), sc_allowed_svg_html() );
$submitting = wp_interactivity_data_wp_context( [ 'submitting' => false ] );
$button     = 'sc-button sc-button--standard sc-button--primary sc-button--large sc-button--has-label sc-button-reset';
?>
<div
	<?php echo get_block_wrapper_attributes( [ 'class' => 'sc-customer-login' ] ); ?>
	data-wp-interactive='{ "namespace": "surecart/customer-account" }'
	<?php echo wp_kses_data( wp_interactivity_data_wp_context( $context ) ); ?>
	data-wp-watch="callbacks.focusStep"
>
	<p class="sc-alert sc-alert__alert--danger" role="alert" data-wp-text="context.error" data-wp-bind--hidden="!context.error" hidden></p>

	<form <?php echo wp_kses_data( $submitting ); ?> class="sc-customer-login__step" data-wp-bind--hidden="!state.isEmailStep" data-wp-on--submit="actions.checkEmail">
		<h2 class="sc-customer-form__title sc-customer-login__title"><?php echo wp_kses_post( $title ); ?></h2>
		<div class="sc-form-group">
			<label class="sc-form-label sc-customer-login__label" for="<?php echo esc_attr( $email_id ); ?>"><?php esc_html_e( 'Username or Email Address', 'surecart' ); ?></label>
			<input id="<?php echo esc_attr( $email_id ); ?>" class="sc-form-control" type="text" name="email" autocomplete="username" required data-wp-bind--value="context.email" data-wp-on--input="actions.setField" />
		</div>
		<button type="submit" class="<?php echo esc_attr( $button ); ?> sc-button--has-suffix" data-wp-bind--aria-disabled="context.busy" data-wp-class--sc-button--busy="context.submitting">
			<span class="sc-spinner" aria-hidden="true"></span>
			<span class="sc-button__label"><?php esc_html_e( 'Next', 'surecart' ); ?></span>
			<span class="sc-button__suffix"><?php echo $sc_icon( is_rtl() ? 'arrow-left' : 'arrow-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		</button>
	</form>

	<div class="sc-customer-login__step" data-wp-bind--hidden="!state.isPasswordStep" hidden>
		<h2 class="sc-customer-form__title sc-customer-login__title"><?php esc_html_e( 'Welcome', 'surecart' ); ?></h2>
		<button type="button" class="sc-customer-login__email" data-wp-on--click="actions.back">
			<?php echo $sc_icon( 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span data-wp-text="context.email"></span>
			<span class="sc-screen-reader-text"><?php esc_html_e( 'Change email', 'surecart' ); ?></span>
			<?php echo $sc_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</button>

		<form <?php echo wp_kses_data( $submitting ); ?> data-wp-on--submit="actions.sendCode">
			<button type="submit" class="<?php echo esc_attr( $button ); ?> sc-button--has-prefix" data-wp-bind--aria-disabled="context.busy" data-wp-class--sc-button--busy="context.submitting">
			<span class="sc-spinner" aria-hidden="true"></span>
				<span class="sc-button__prefix"><?php echo $sc_icon( 'mail' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="sc-button__label"><?php esc_html_e( 'Send a login code', 'surecart' ); ?></span>
			</button>
		</form>

		<p class="sc-customer-login__divider"><span><?php esc_html_e( 'or', 'surecart' ); ?></span></p>

		<form <?php echo wp_kses_data( $submitting ); ?> class="sc-customer-login__step" data-wp-on--submit="actions.login">
			<div class="sc-form-group">
				<label class="sc-form-label sc-customer-login__label" for="<?php echo esc_attr( $password_id ); ?>"><?php esc_html_e( 'Enter your password', 'surecart' ); ?></label>
				<input id="<?php echo esc_attr( $password_id ); ?>" class="sc-form-control" type="password" name="password" autocomplete="current-password" required data-wp-on--input="actions.setField" />
			</div>
			<button type="submit" class="<?php echo esc_attr( str_replace( 'sc-button--standard', 'sc-button--outline', $button ) ); ?> sc-button--has-prefix" data-wp-bind--aria-disabled="context.busy" data-wp-class--sc-button--busy="context.submitting">
			<span class="sc-spinner" aria-hidden="true"></span>
				<span class="sc-button__prefix"><?php echo $sc_icon( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="sc-button__label"><?php esc_html_e( 'Login', 'surecart' ); ?></span>
			</button>
		</form>
	</div>

	<form <?php echo wp_kses_data( $submitting ); ?> class="sc-customer-login__step" data-wp-bind--hidden="!state.isCodeStep" data-wp-on--submit="actions.verifyCode" hidden>
		<h2 class="sc-customer-form__title sc-customer-login__title"><?php esc_html_e( 'Check your email for a confirmation code', 'surecart' ); ?></h2>
		<div class="sc-form-group">
			<label class="sc-form-label sc-customer-login__label" for="<?php echo esc_attr( $code_id ); ?>"><?php esc_html_e( 'Confirmation code', 'surecart' ); ?></label>
			<input id="<?php echo esc_attr( $code_id ); ?>" class="sc-form-control" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" required data-wp-on--input="actions.setField" />
		</div>
		<button type="submit" class="<?php echo esc_attr( $button ); ?> sc-button--has-prefix" data-wp-bind--aria-disabled="context.busy" data-wp-class--sc-button--busy="context.submitting">
			<span class="sc-spinner" aria-hidden="true"></span>
			<span class="sc-button__prefix"><?php echo $sc_icon( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<span class="sc-button__label"><?php esc_html_e( 'Login with Code', 'surecart' ); ?></span>
		</button>
	</form>
</div>
