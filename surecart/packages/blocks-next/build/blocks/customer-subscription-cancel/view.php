<?php if ( $error ) : ?>
	<div <?php echo get_block_wrapper_attributes( [ 'class' => 'sc-alert sc-alert__alert--danger' ] ); ?> role="alert"><?php echo esc_html( $error ); ?></div>
	<?php
	return;
endif;
?>
<div
	<?php echo get_block_wrapper_attributes( [ 'class' => 'sc-customer-cancel' ] ); ?>
	data-wp-interactive='{ "namespace": "surecart/customer-dashboard-subscription" }'
	<?php echo wp_kses_data( wp_interactivity_data_wp_context( $context ) ); ?>
	data-sc:fields="<?php echo esc_attr( $subscription_key ); ?>"
>
	<div class="sc-alert sc-alert__alert--danger" role="alert" data-wp-bind--hidden="!context.error" data-wp-text="context.error" hidden></div>

	<?php if ( $preserve ) : ?>
		<form class="sc-customer-cancel__step sc-customer-form" data-wp-bind--hidden="!state.isSurvey" data-wp-on--submit="actions.submitReason">
			<?php if ( ! empty( $locales->reasons_title ) ) : ?>
				<h2 class="sc-customer-cancel__title"><?php echo esc_html( $locales->reasons_title ); ?></h2>
			<?php endif; ?>
			<?php if ( ! empty( $locales->reasons_description ) ) : ?>
				<p class="sc-customer-cancel__description"><?php echo esc_html( $locales->reasons_description ); ?></p>
			<?php endif; ?>

			<fieldset class="sc-customer-cancel__reasons">
				<legend class="sc-screen-reader-text"><?php esc_html_e( 'Choose a reason', 'surecart' ); ?></legend>
				<?php foreach ( $reasons as $reason ) : ?>
					<label class="sc-form-check sc-customer-cancel__reason">
						<input class="sc-check-input" type="radio" name="reason" value="<?php echo esc_attr( $reason->id ); ?>" data-wp-on--change="actions.selectReason" required />
						<span><?php echo esc_html( $reason->label ?? '' ); ?></span>
					</label>
				<?php endforeach; ?>
			</fieldset>

			<div class="sc-form-group" data-wp-bind--hidden="!state.commentRequired" hidden>
				<label class="sc-form-label" for="sc-cancel-comment" data-wp-text="state.commentPrompt"><?php esc_html_e( 'Additional Comments', 'surecart' ); ?></label>
				<textarea id="sc-cancel-comment" name="comment" class="sc-form-control" rows="3" data-wp-bind--required="state.commentRequired"></textarea>
			</div>

			<div class="wp-block-buttons sc-customer-cancel__buttons">
				<button type="submit" class="sc-button sc-button--standard sc-button--primary sc-button--medium sc-button--has-label sc-button-reset"><span class="sc-button__label"><?php esc_html_e( 'Continue', 'surecart' ); ?></span></button>
				<?php if ( ! empty( $locales->skip_link ) ) : ?>
					<button type="button" class="sc-button sc-button--outline sc-button--primary sc-button--medium sc-button--has-label sc-button-reset" data-wp-on--click="actions.abandon" data-sc:key="<?php echo esc_attr( $subscription_key ); ?>" data-wp-bind--aria-disabled="context.busy"><span class="sc-button__label"><?php echo esc_html( $locales->skip_link ); ?></span></button>
				<?php endif; ?>
			</div>
		</form>

		<div class="sc-customer-cancel__step" data-wp-bind--hidden="!state.isDiscount" hidden>
			<h2 class="sc-customer-cancel__title" tabindex="-1"><?php echo esc_html( $offer['title'] ); ?></h2>
			<p class="sc-customer-cancel__description"><?php echo esc_html( $offer['description'] ); ?></p>
			<div class="wp-block-buttons sc-customer-cancel__buttons">
				<button type="button" class="sc-button sc-button--standard sc-button--primary sc-button--medium sc-button--has-label sc-button-reset" data-wp-on--click="actions.preserve" data-sc:key="<?php echo esc_attr( $subscription_key ); ?>" data-wp-bind--aria-disabled="context.busy"><span class="sc-button__label"><?php echo esc_html( $offer['button'] ); ?></span></button>
				<button type="button" class="sc-button sc-button--outline sc-button--primary sc-button--medium sc-button--has-label sc-button-reset" data-wp-on--click="actions.showCancel" data-wp-bind--aria-disabled="context.busy"><span class="sc-button__label"><?php echo esc_html( $offer['cancel_link'] ); ?></span></button>
			</div>
		</div>
	<?php endif; ?>

	<div class="sc-customer-cancel__step" data-wp-bind--hidden="!state.isCancel"<?php echo $preserve ? ' hidden' : ''; ?>>
		<h2 class="sc-customer-cancel__title" tabindex="-1"><?php echo wp_kses( $heading, [ 'strong' => [], 'em' => [] ] ); ?></h2>
		<p class="sc-customer-cancel__description"><?php echo wp_kses_post( $message ); ?></p>
		<div class="wp-block-buttons sc-customer-cancel__buttons">
			<button type="button" class="sc-button sc-button--standard sc-button--primary sc-button--medium sc-button--has-label sc-button-reset" data-wp-on--click="actions.cancel" data-sc:key="<?php echo esc_attr( $subscription_key ); ?>" data-wp-bind--aria-disabled="context.busy"><span class="sc-button__label"><?php echo esc_html( $cancel_label ); ?></span></button>
			<button type="button" class="sc-button sc-button--outline sc-button--primary sc-button--medium sc-button--has-label sc-button-reset" data-wp-on--click="actions.abandon" data-sc:key="<?php echo esc_attr( $subscription_key ); ?>" data-wp-bind--aria-disabled="context.busy"><span class="sc-button__label"><?php echo esc_html( $keep_label ); ?></span></button>
		</div>
	</div>
</div>
