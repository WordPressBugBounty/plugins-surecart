<?php
/**
 * Error and submit button of a dashboard form bound to the shared request context.
 *
 * @var string $label Submit button label.
 */
?>
<p class="sc-alert sc-alert__alert--danger" role="alert" data-wp-text="context.error" data-wp-bind--hidden="!context.error" hidden></p>
<button type="submit" class="sc-button sc-button--standard sc-button--primary sc-button--medium sc-button--has-label sc-button-reset" data-wp-bind--aria-disabled="context.busy" data-wp-class--sc-button--busy="context.busy"><span class="sc-spinner" aria-hidden="true"></span><span class="sc-button__label"><?php echo esc_html( $label ); ?></span></button>
