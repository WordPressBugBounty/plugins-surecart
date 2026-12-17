<?php

namespace SureCart\CustomerDashboard\Resources;

use SureCart\CustomerDashboard\Markup;
use SureCart\Models\Price;
use SureCart\Models\Subscription;
use SureCart\Support\Currency;

/**
 * The customer's plans.
 */
class SubscriptionResource extends AbstractResource {
	/**
	 * Model class.
	 *
	 * @var string
	 */
	protected $model = Subscription::class;

	/**
	 * Capability noun.
	 *
	 * @var string
	 */
	protected $capability = 'subscription';

	/**
	 * Classic list query filter.
	 *
	 * @var string
	 */
	protected $query_filter = 'surecart/dashboard/subscription_list/query';

	/**
	 * List columns.
	 *
	 * @var string[]
	 */
	protected $columns = [ 'product', 'price', 'status', 'next_payment' ];

	/**
	 * Stacked row layout.
	 *
	 * @var array
	 */
	protected $stacked = [
		'title'   => 'product',
		'details' => [ 'status', 'next_payment' ],
	];

	/**
	 * Empty list icon.
	 *
	 * @var string
	 */
	protected $icon = 'repeat';

	/**
	 * Header links.
	 *
	 * @var array
	 */
	protected $header_actions = [ 'change_payment_method' => 'credit-card' ];

	/**
	 * List expands.
	 *
	 * @var string[]
	 */
	protected $list_with = [ 'price', 'price.product', 'current_period', 'period.checkout', 'purchase', 'purchase.license', 'license.activations', 'discount', 'discount.coupon' ];

	/**
	 * Record expands; the plan change screens read this record too.
	 *
	 * @var string[]
	 */
	protected $with = [
		'price',
		'price.product',
		'product.product_group',
		'product.bundle_items',
		'bundle_item.component_product',
		'current_period',
		'period.checkout',
		'purchase',
		'purchase.license',
		'license.activations',
		'discount',
		'discount.coupon',
		'payment_method',
		'payment_method.card',
		'payment_method.payment_instrument',
		'payment_method.paypal_account',
		'payment_method.bank_account',
	];

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'subscription';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Plans', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function recordTitle(): string {
		return __( 'Current Plan', 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function emptyMessage(): string {
		return __( "You don't have any plans.", 'surecart' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function query(): array {
		return [ 'status' => [ 'active', 'trialing', 'past_due', 'canceled' ] ];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function fieldDefinitions(): array {
		$date = date_i18n( get_option( 'date_format' ) );

		return [
			'product'        => [
				'label'  => __( 'Plan Name', 'surecart' ),
				'sample' => __( 'Pro Plan — Monthly', 'surecart' ),
				'render' => [ $this, 'productName' ],
			],
			'price'          => [
				'label'  => __( 'Price', 'surecart' ),
				'sample' => '$29.00 / ' . __( 'month', 'surecart' ),
				'render' => [ $this, 'price' ],
			],
			'status'         => [
				'label'  => __( 'Plan Status', 'surecart' ),
				'sample' => __( 'Active', 'surecart' ),
				'badge'  => 'success',
				'render' => [ $this, 'status' ],
			],
			'next_payment'   => [
				'label'  => __( 'Renewal', 'surecart' ),
				/* translators: %s: date */
				'sample' => sprintf( __( 'Your plan renews on %s', 'surecart' ), $date ),
				'render' => fn( $subscription ) => esc_html( $this->renewalText( $subscription ) ),
			],
			'period'         => [
				'label'  => __( 'Current Period', 'surecart' ),
				'sample' => $date . ' – ' . $date,
				'render' => fn( $subscription ) => ! empty( $subscription->current_period_end_at ) ? esc_html( $subscription->current_period_start_at_date . ' – ' . $subscription->current_period_end_at_date ) : '',
			],
			'quantity'       => [
				'label'  => __( 'Quantity', 'surecart' ),
				'sample' => '1',
				'render' => fn( $subscription ) => (int) ( $subscription->quantity ?? 1 ) > 1 ? esc_html( (string) (int) $subscription->quantity ) : '',
			],
			'upcoming'       => [
				'label'   => __( 'Next Payment', 'surecart' ),
				/* translators: %s: amount */
				'sample'  => sprintf( __( 'Your next payment is %s', 'surecart' ), '$26.40' ),
				'preview' => fn() => Markup::view(
					'customer-dashboard/next-payment',
					[
						'checkout'       => Markup::sampleCheckout(),
						'remaining'      => '',
						'payment_method' => '**** 4242',
					]
				),
				'render'  => [ $this, 'upcoming' ],
			],
			'remaining'      => [
				'label'  => __( 'Remaining Payments', 'surecart' ),
				/* translators: %d: number of payments */
				'sample' => sprintf( _n( '%d payment remaining', '%d payments remaining', 3, 'surecart' ), 3 ),
				'render' => fn( $subscription ) => esc_html( (string) $subscription->remaining_period_text ),
			],
			'discount'       => [
				'label'  => __( 'Discount', 'surecart' ),
				'sample' => '20%',
				'render' => fn( $subscription ) => Markup::badge( (string) ( $subscription->discount->coupon->human_discount ?? '' ), 'success' ),
			],
			'payment_method' => [
				'label'  => __( 'Payment Method', 'surecart' ),
				'sample' => '**** 4242',
				'render' => [ $this, 'paymentMethod' ],
			],
			'activations'    => [
				'label'  => __( 'Activations', 'surecart' ),
				'sample' => 'example.com',
				'render' => [ $this, 'activations' ],
			],
			'mode'           => [
				'label'  => __( 'Test Mode Badge', 'surecart' ),
				'sample' => __( 'Test Mode', 'surecart' ),
				'badge'  => 'warning',
				'render' => fn( $subscription ) => empty( $subscription->live_mode ) ? Markup::badge( __( 'Test Mode', 'surecart' ), 'warning' ) : '',
			],
			'before_plan'    => [
				'label'  => __( 'Before Plan (Integrations)', 'surecart' ),
				'sample' => '',
				'render' => fn( $subscription ) => $this->action( 'surecart/dashboard/subscription/before_current_plan', $subscription ),
			],
			'after_plan'     => [
				'label'  => __( 'After Plan (Integrations)', 'surecart' ),
				'sample' => '',
				'render' => fn( $subscription ) => $this->action( 'surecart/dashboard/subscription/after_current_plan', $subscription ),
			],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function actionDefinitions(): array {
		$dashboard = \SureCart::customerDashboard();
		$route     = fn( $subscription, $args ) => $dashboard->url( array_merge( [ 'id' => $subscription->id ], $args ) );

		return [
			'view'                  => [
				'label'   => __( 'Manage Plan', 'surecart' ),
				'visible' => fn( $subscription ) => ! empty( $subscription->id ),
				'href'    => [ $this, 'url' ],
			],
			'change_payment_method' => [
				'label'   => __( 'Update Payment Method', 'surecart' ),
				'visible' => fn( $subscription ) => $this->canModify( $subscription ) && $this->hasPaymentMethod( $subscription ),
				'href'    => fn( $subscription ) => $route(
					$subscription,
					[
						'model'  => 'subscription',
						'action' => 'update_payment_method',
						'nonce'  => wp_create_nonce( 'subscription-switch' ),
					]
				),
			],
			'add_payment_method'    => [
				'label'   => __( 'Add Payment Method', 'surecart' ),
				'visible' => fn( $subscription ) => $this->canModify( $subscription ) && ! $this->hasPaymentMethod( $subscription ),
				'href'    => fn( $subscription ) => $route(
					$subscription,
					array_merge(
						[
							'model'  => 'payment_method',
							'action' => 'create',
						],
						empty( $subscription->live_mode ) ? [ 'live_mode' => 'false' ] : []
					)
				),
			],
			'cancel_pending_update' => [
				'label'   => __( 'Cancel Scheduled Update', 'surecart' ),
				'visible' => fn( $subscription ) => $this->canModify( $subscription ) && ! empty( (array) ( $subscription->pending_update ?? [] ) ),
				'confirm' => __( 'Are you sure you want to cancel the pending update to your plan?', 'surecart' ),
				'request' => fn( $subscription ) => [
					'path'   => 'surecart/v1/subscriptions/' . $subscription->id,
					'method' => 'PATCH',
					'data'   => [ 'purge_pending_update' => true ],
				],
			],
			'renew'                 => [
				'label'      => __( 'Restore Plan', 'surecart' ),
				'item_label' => fn( $subscription ) => $this->isPauseScheduled( $subscription ) ? __( "Don't Pause", 'surecart' ) : __( 'Restore Plan', 'surecart' ),
				'visible'    => fn( $subscription ) => $this->canModify( $subscription ) && ! empty( $subscription->cancel_at_period_end ),
				'request'    => fn( $subscription ) => [
					'path'   => 'surecart/v1/subscriptions/' . $subscription->id . '/renew',
					'method' => 'PATCH',
				],
			],
			'cancel'                => [
				'label'   => __( 'Cancel Plan', 'surecart' ),
				'visible' => [ $this, 'canCancel' ],
				'href'    => fn( $subscription ) => $route(
					$subscription,
					[
						'model'  => 'subscription',
						'action' => 'cancel',
					]
				),
			],
			'restore'               => [
				'label'   => __( 'Resubscribe', 'surecart' ),
				'visible' => fn( $subscription ) => $this->canModify( $subscription ) && 'canceled' === ( $subscription->status ?? '' ),
				// No payment method, no restore: send them to add one first, like classic.
				'href'    => fn( $subscription ) => $this->hasPaymentMethod( $subscription ) ? '' : $route(
					$subscription,
					[
						'model'  => 'subscription',
						'action' => 'update_payment_method',
						'nonce'  => wp_create_nonce( 'subscription-switch' ),
					]
				),
				'confirm' => fn( $subscription ) => $this->restoreConfirmation( $subscription ),
				'request' => fn( $subscription ) => [
					'path'   => 'surecart/v1/subscriptions/' . $subscription->id . '/restore',
					'method' => 'PATCH',
				],
			],
		];
	}

	/**
	 * Whether the customer may cancel, matching the classic dashboard: cancellations are on, the plan
	 * has no fixed payment count, it is outside the cancel window and not already ending.
	 *
	 * @param Subscription $subscription Subscription.
	 *
	 * @return bool
	 */
	public function canCancel( $subscription ): bool {
		return $this->canModify( $subscription )
			&& ! empty( \SureCart::account()->customer_portal_protocol->subscription_cancellations_enabled )
			&& empty( $subscription->remaining_period_count )
			&& empty( $subscription->cancel_at_period_end )
			&& 'canceled' !== ( $subscription->status ?? '' )
			&& ! empty( $subscription->current_period_end_at )
			&& ! ( $subscription instanceof Subscription && $subscription->shouldDelayCancellation() );
	}

	/**
	 * Product and price name, e.g. "Pro — Monthly".
	 *
	 * @param Subscription $subscription Subscription.
	 *
	 * @return string
	 */
	public function productName( $subscription ): string {
		$price = $subscription->price ?? null;
		if ( empty( $price->product->name ) ) {
			return esc_html__( 'Subscription', 'surecart' );
		}
		return esc_html( $price->product->name . ( ! empty( $price->name ) ? ' — ' . $price->name : '' ) );
	}

	/**
	 * Amount and billing interval.
	 *
	 * @param Subscription $subscription Subscription.
	 *
	 * @return string
	 */
	public function price( $subscription ): string {
		$price = $subscription->price ?? null;
		if ( ! is_object( $price ) ) {
			return '';
		}

		$amount = ! empty( $price->ad_hoc ) && ! empty( $subscription->ad_hoc_display_amount ) ? $subscription->ad_hoc_display_amount : $price->display_amount;
		return esc_html( trim( $amount . ' ' . Markup::interval( $price ) ) );
	}

	/**
	 * Status badge, with cancelling and pausing shown ahead of the raw status.
	 *
	 * @param Subscription $subscription Subscription.
	 *
	 * @return string
	 */
	public function status( $subscription ): string {
		$status = $subscription->status ?? '';
		$paused = 'canceled' === $status && ! empty( $subscription->restore_at );

		if ( $this->isPauseScheduled( $subscription ) ) {
			return Markup::badge( __( 'Pausing', 'surecart' ), 'info' );
		}
		if ( ! empty( $subscription->cancel_at_period_end ) && ! empty( $subscription->current_period_end_at ) && 'canceled' !== $status ) {
			return Markup::badge( __( 'Cancelling', 'surecart' ), 'info' );
		}
		if ( $paused ) {
			return Markup::badge( __( 'Paused', 'surecart' ), 'info' );
		}

		$statuses = [
			'incomplete' => [ __( 'Incomplete', 'surecart' ), 'warning' ],
			'trialing'   => [ __( 'Trialing', 'surecart' ), 'info' ],
			'active'     => [ __( 'Active', 'surecart' ), 'success' ],
			'past_due'   => [ __( 'Past Due', 'surecart' ), 'warning' ],
			'canceled'   => [ __( 'Canceled', 'surecart' ), 'danger' ],
			'completed'  => [ __( 'Completed', 'surecart' ), 'success' ],
			'unpaid'     => [ __( 'Unpaid', 'surecart' ), 'warning' ],
		];

		[ $label, $type ] = $statuses[ $status ] ?? [ $status, 'default' ];
		return Markup::badge( (string) $label, $type );
	}

	/**
	 * What happens next with the plan: renewal, trial end, pause, cancellation or a scheduled switch.
	 *
	 * @param Subscription $subscription Subscription.
	 *
	 * @return string Plain text.
	 */
	public function renewalText( $subscription ): string {
		$status = $subscription->status ?? '';
		$end    = (string) ( $subscription->current_period_end_at_date ?? '' );

		if ( $this->isPauseScheduled( $subscription ) ) {
			/* translators: 1: pause date, 2: resume date */
			return sprintf( __( 'Your plan will be paused on %1$s and will resume on %2$s', 'surecart' ), $end, $subscription->restore_at_date );
		}
		if ( 'canceled' === $status && ! empty( $subscription->restore_at ) ) {
			/* translators: %s: resume date */
			return sprintf( __( 'Your plan is paused and will resume on %s', 'surecart' ), $subscription->restore_at_date );
		}
		if ( ! empty( $subscription->cancel_at_period_end ) && ! empty( $subscription->current_period_end_at ) ) {
			/* translators: %s: current period end date */
			return sprintf( __( 'Your plan will be canceled on %s', 'surecart' ), $end );
		}

		$pending = $this->pendingChange( $subscription );
		if ( '' !== $pending ) {
			/* translators: 1: new plan name or amount, 2: current period end date */
			return sprintf( __( 'Your plan switches to %1$s on %2$s', 'surecart' ), $pending, $end );
		}

		if ( 'trialing' === $status && ! empty( $subscription->trial_end_at ) ) {
			/* translators: %s: trial end date */
			return sprintf( __( 'Your plan begins on %s', 'surecart' ), $subscription->trial_end_at_date );
		}
		if ( 'active' === $status && ! empty( $subscription->current_period_end_at ) ) {
			return null === ( $subscription->remaining_period_count ?? null )
				/* translators: %s: current period end date */
				? sprintf( __( 'Your plan renews on %s', 'surecart' ), $end )
				/* translators: %s: current period end date */
				: sprintf( __( 'Your next payment is on %s', 'surecart' ), $end );
		}

		return '';
	}

	/**
	 * The plan name or amount a scheduled update switches to, or ''.
	 *
	 * @param Subscription $subscription Subscription.
	 *
	 * @return string
	 */
	protected function pendingChange( $subscription ): string {
		$pending = (object) ( $subscription->pending_update ?? [] );

		if ( empty( (array) $pending ) ) {
			return '';
		}

		// Cached: every list row renders this.
		$price = ! empty( $pending->price ) && is_string( $pending->price ) ? $this->memo( 'price:' . $pending->price, fn() => Price::with( [ 'product' ] )->find( $pending->price ) ) : null;
		$price = $price && ! is_wp_error( $price ) ? $price : ( $subscription->price ?? null );

		if ( ! empty( $pending->ad_hoc_amount ) ) {
			return trim( Currency::format( $pending->ad_hoc_amount, $price->currency ?? 'usd' ) . ' ' . ( $price ? Markup::interval( $price ) : '' ) );
		}

		return (string) ( $price->product->name ?? '' );
	}

	/**
	 * The next payment, expandable to its line items and totals, like the classic plan card.
	 * Previews the upcoming period, so it costs one API request.
	 *
	 * @param Subscription $subscription Subscription.
	 *
	 * @return string
	 */
	public function upcoming( $subscription ): string {
		$ending = ! empty( $subscription->cancel_at_period_end ) && ! empty( $subscription->current_period_end_at );
		if ( empty( $subscription->id ) || $ending || 'canceled' === ( $subscription->status ?? '' ) ) {
			return '';
		}

		$period = $this->upcomingPeriod( $subscription );
		if ( ! $period ) {
			return '';
		}

		return Markup::view(
			'customer-dashboard/next-payment',
			[
				'checkout'       => $period->checkout,
				'remaining'      => (string) ( $subscription->remaining_period_text ?? '' ),
				'payment_method' => $this->paymentMethod( $subscription ),
			]
		);
	}

	/**
	 * The upcoming period preview with its checkout, or null when it can't be previewed.
	 *
	 * @param Subscription $subscription Subscription.
	 *
	 * @return \SureCart\Models\Period|null
	 */
	protected function upcomingPeriod( $subscription ) {
		return $this->memo(
			'upcoming:' . $subscription->id,
			function () use ( $subscription ) {
				$period = Subscription::with(
					[
						'period.checkout',
						'checkout.line_items',
						'checkout.checkout_fees',
						'checkout.shipping_fees',
						'line_item.price',
						'line_item.fees',
						'line_item.component_line_items',
						'price.product',
					]
				)->where( [ 'skip_product_group_validation' => true ] )->upcomingPeriod(
					[
						'id'                   => $subscription->id,
						'purge_pending_update' => false,
					]
				);

				return is_wp_error( $period ) || empty( $period->checkout ) || ! is_object( $period->checkout ) ? null : $period;
			}
		);
	}

	/**
	 * What resubscribing charges and when it renews, like the classic dialog.
	 * Previews the upcoming period, so it costs one API request.
	 *
	 * @param Subscription $subscription Subscription.
	 *
	 * @return string
	 */
	public function restoreConfirmation( $subscription ): string {
		$period = $this->hasPaymentMethod( $subscription ) ? $this->upcomingPeriod( $subscription ) : null;
		$amount = (string) ( $period->checkout->amount_due_display_amount ?? '' );
		$date   = (string) ( $period->end_at_date ?? '' );

		if ( '' === $amount || '' === $date ) {
			return __( 'Your subscription will be reactivated, and you may be charged immediately. Continue?', 'surecart' );
		}

		/* translators: 1: amount, 2: renewal date */
		return sprintf( __( 'You will be charged %1$s immediately. Your subscription will be reactivated and will renew automatically on %2$s.', 'surecart' ), $amount, $date );
	}

	/**
	 * Payment method, or a warning when a paid plan has none.
	 *
	 * @param Subscription $subscription Subscription.
	 *
	 * @return string
	 */
	public function paymentMethod( $subscription ): string {
		if ( is_object( $subscription->payment_method ?? null ) ) {
			return Markup::view( 'customer-dashboard/payment-method', [ 'payment_method' => $subscription->payment_method ] );
		}

		if ( ! empty( $subscription->manual_payment ) ) {
			return esc_html__( 'Manual Payment', 'surecart' );
		}

		$looking_for_payment = in_array( $subscription->status ?? '', [ 'active', 'past_due', 'unpaid', 'incomplete' ], true );
		$is_free             = ! empty( $subscription->price->ad_hoc ) ? 0 === (int) ( $subscription->ad_hoc_amount ?? 0 ) : 0 === (int) ( $subscription->price->amount ?? 0 );

		return $looking_for_payment && ! $is_free && empty( $subscription->payment_method ) ? Markup::badge( __( 'Payment Method Missing', 'surecart' ), 'warning' ) : '';
	}

	/**
	 * Counted license activations: the first site, then how many more.
	 *
	 * @param Subscription $subscription Subscription.
	 *
	 * @return string
	 */
	public function activations( $subscription ): string {
		$activations = array_values( array_filter( (array) ( $subscription->purchase->license->activations->data ?? [] ), fn( $activation ) => ! empty( $activation->counted ) ) );

		if ( ! $activations ) {
			return '';
		}

		$more = count( $activations ) - 1;
		/* translators: %d: number of other activations */
		return Markup::badge( (string) ( $activations[0]->name ?? '' ) ) . ( $more ? ' ' . esc_html( sprintf( __( '+ %d more', 'surecart' ), $more ) ) : '' );
	}

	/**
	 * Whether a pause is scheduled for the end of the period.
	 *
	 * @param Subscription $subscription Subscription.
	 *
	 * @return bool
	 */
	protected function isPauseScheduled( $subscription ): bool {
		return ! empty( $subscription->cancel_at_period_end ) && ! empty( $subscription->current_period_end_at ) && 'canceled' !== ( $subscription->status ?? '' ) && ! empty( $subscription->restore_at );
	}

	/**
	 * Whether the plan has a card, bank account or manual payment to charge.
	 *
	 * @param Subscription $subscription Subscription.
	 *
	 * @return bool
	 */
	protected function hasPaymentMethod( $subscription ): bool {
		return ! empty( $subscription->payment_method ) || ! empty( $subscription->manual_payment );
	}

	/**
	 * The `surecart/subscription/can_modify` gate.
	 *
	 * @param Subscription $subscription Subscription.
	 *
	 * @return bool
	 */
	protected function canModify( $subscription ): bool {
		return ! empty( $subscription->can_modify );
	}

	/**
	 * Output of a classic dashboard action hook.
	 *
	 * @param string       $hook         Hook name.
	 * @param Subscription $subscription Subscription.
	 *
	 * @return string
	 */
	protected function action( string $hook, $subscription ): string {
		ob_start();
		do_action( $hook, $subscription );
		return (string) ob_get_clean();
	}
}
