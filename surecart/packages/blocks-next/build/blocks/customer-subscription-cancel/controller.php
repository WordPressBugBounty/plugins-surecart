<?php
use SureCart\Models\CancellationReason;
use SureCart\Models\SubscriptionProtocol;

$resource     = \SureCart::customerDashboard()->resources()->get( 'subscription' );
$subscription = $resource ? $resource->record() : null;

// Not on a plan's cancel screen.
if ( null === $subscription ) {
	return '';
}

$error = is_wp_error( $subscription ) ? $subscription->get_error_message() : '';

if ( ! $error && ! $resource->canCancel( $subscription ) ) {
	$error = __( 'This plan cannot be canceled.', 'surecart' );
}

$back_url = $error ? '' : $resource->url( $subscription );

if ( $error ) {
	return 'file:./view.php';
}

$protocol = SubscriptionProtocol::with( [ 'preservation_coupon' ] )->find();
$protocol = is_wp_error( $protocol ) ? null : $protocol;
$preserve = ! empty( $protocol->preservation_enabled );
$locales  = (object) ( $protocol->preservation_locales ?? [] );

// The store's {{ amount }} placeholder is the retention coupon's discount.
$coupon_amount = (string) ( $protocol->preservation_coupon->human_discount ?? '' );
$with_amount   = fn( $text ) => '' === $coupon_amount ? (string) $text : preg_replace( '/{{\s*amount\s*}}/', $coupon_amount, (string) $text );

$reasons = [];
if ( $preserve ) {
	$fetched = CancellationReason::get();
	$reasons = is_wp_error( $fetched ) ? [] : array_values( array_filter( (array) $fetched, fn( $reason ) => empty( $reason->archived ) ) );
	usort( $reasons, fn( $a, $b ) => (int) ( $a->position ?? 0 ) <=> (int) ( $b->position ?? 0 ) );
}

// A plan that already has a discount is warned it forfeits it instead of being offered one.
$has_discount = ! empty( $subscription->discount->id );
$offer        = $has_discount
	? [
		/* translators: {{ amount }} is replaced with the discount, e.g. "20%". Keep it as is. */
		'title'       => $with_amount( __( 'Your {{ amount }} discount is still active.', 'surecart' ) ),
		/* translators: {{ amount }} is replaced with the discount, e.g. "20%". Keep it as is. */
		'description' => $with_amount( __( 'You have a {{ amount }} discount active. Cancelling now will forfeit this discount forever. Are you sure you wish to cancel?', 'surecart' ) ),
		'button'      => __( 'Keep My Discount', 'surecart' ),
		'cancel_link' => __( 'Cancel Anyway', 'surecart' ),
	]
	: [
		'title'       => $with_amount( $locales->preserve_title ?? '' ),
		'description' => $with_amount( $locales->preserve_description ?? '' ),
		'button'      => (string) ( $locales->preserve_button ?? '' ),
		'cancel_link' => (string) ( $locales->cancel_link ?? '' ),
	];

// Same names as the classic dashboard's JS (`wp.hooks`) filters, but PHP filters: classic snippets must be ported.
$heading      = apply_filters( 'surecart_dashboard_subscription_cancel_popup_heading', ! empty( $attributes['title'] ) ? $attributes['title'] : __( 'Cancel your plan', 'surecart' ), $subscription );
$cancel_label = apply_filters( 'surecart_dashboard_subscription_cancel_popup_cancel_button_text', __( 'Cancel Plan', 'surecart' ), $subscription );
$keep_label   = apply_filters( 'surecart_dashboard_subscription_cancel_popup_keep_button_text', __( 'Keep My Plan', 'surecart' ), $subscription );
$message      = 'pending' === ( $protocol->cancel_behavior ?? '' )
	/* translators: %s: current period end date */
	? sprintf( __( 'Your plan will be canceled, but is still available until the end of your billing period on %s. If you change your mind, you can renew your subscription.', 'surecart' ), '<strong>' . esc_html( $subscription->current_period_end_at_date ) . '</strong>' )
	: esc_html__( 'Your plan will be canceled immediately and cannot be modified later.', 'surecart' );
$message      = apply_filters( 'surecart_dashboard_subscription_cancel_popup_content', $message, $subscription );

$context = [
	// Without reasons the survey can't be submitted, so go straight to the cancel step.
	'step'     => $preserve && $reasons ? 'survey' : 'cancel',
	'reasons'  => array_column(
		array_map(
			fn( $reason ) => [
				'id'      => $reason->id,
				'comment' => ! empty( $reason->comment_enabled ),
				'prompt'  => ! empty( $reason->comment_prompt ) ? $reason->comment_prompt : __( 'Additional Comments', 'surecart' ),
				'coupon'  => ! empty( $reason->coupon_enabled ) && ( $has_discount || '' !== $offer['button'] ),
			],
			$reasons
		),
		null,
		'id'
	),
	'reasonId' => '',
	'busy'     => false,
	'error'    => '',
];

$subscription_key = \SureCart::customerDashboard()->subscriptionKey(
	'surecart/customer-dashboard-subscription',
	[
		'subscriptionId' => $subscription->id,
		'backUrl'        => $back_url,
		'preserve'       => $preserve,
	]
);

$step_is = fn( $step ) => fn() => ( wp_interactivity_get_context()['step'] ?? '' ) === $step;

wp_interactivity_state(
	'surecart/customer-dashboard-subscription',
	[
		'genericError'    => __( 'Something went wrong. Please try again.', 'surecart' ),
		'isSurvey'        => $step_is( 'survey' ),
		'isDiscount'      => $step_is( 'discount' ),
		'isCancel'        => $step_is( 'cancel' ),
		'commentRequired' => false,
		'commentPrompt'   => __( 'Additional Comments', 'surecart' ),
		'defaultPrompt'   => __( 'Additional Comments', 'surecart' ),
	]
);

return 'file:./view.php';
