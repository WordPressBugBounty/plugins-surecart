<section
	<?php echo get_block_wrapper_attributes( [ 'class' => 'sc-customer-plan-switch' ] ); ?>
	data-wp-interactive='{ "namespace": "surecart/customer-dashboard" }'
>
	<header class="sc-customer-list__header">
		<h2 class="sc-customer-list__title"><?php echo wp_kses_post( $title ); ?></h2>
		<?php if ( ! empty( $filters ) ) : ?>
			<nav class="sc-customer-plan-switch__filters" aria-label="<?php esc_attr_e( 'Billing interval', 'surecart' ); ?>">
				<?php foreach ( $filters as $key ) : ?>
					<a
						href="<?php echo esc_url( $dashboard->routeUrl( [ 'sc-interval' => $key ] ) ); ?>"
						class="sc-customer-plan-switch__filter<?php echo $key === $filter ? ' is-active' : ''; ?>"
						<?php echo $key === $filter ? 'aria-current="true"' : ''; ?>
						data-wp-on--click="actions.navigate"
					><?php echo esc_html( $filter_labels[ $key ] ); ?></a>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>
	</header>

	<?php if ( ! empty( $notice ) ) : ?>
		<div class="sc-alert sc-alert__alert--info" role="status"><?php echo esc_html( $notice ); ?></div>
	<?php else : ?>
		<form class="sc-customer-form" method="get" action="<?php echo esc_url( $form_action ); ?>">
			<?php foreach ( $form_fields as $name => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" />
			<?php endforeach; ?>

			<div class="sc-choices" role="radiogroup" aria-label="<?php echo esc_attr( wp_strip_all_tags( $title ) ); ?>">
				<?php foreach ( $visible as $price ) : ?>
					<label class="sc-choice sc-customer-plan-switch__choice">
						<span class="sc-choice__content">
							<span class="sc-form-check">
								<input class="sc-check-input is-<?php echo esc_attr( $choice_kind( $price ) ); ?>" type="radio" name="price_id" value="<?php echo esc_attr( $price->id ); ?>" <?php checked( $price->id, $current_price_id ); ?> required />
							</span>
							<span class="sc-customer-plan-switch__text">
								<strong><?php echo esc_html( trim( ( $names[ $price->id ] ?? '' ) . ( ! empty( $price->name ) ? ' — ' . $price->name : '' ) ) ); ?></strong>
								<span class="sc-customer-plan-switch__description"><?php echo esc_html( $describe( $price ) ); ?></span>
							</span>
							<?php if ( $price->id === $current_price_id ) : ?>
								<span class="sc-tag sc-tag--warning"><?php esc_html_e( 'Current Plan', 'surecart' ); ?></span>
							<?php endif; ?>
						</span>
					</label>
				<?php endforeach; ?>
			</div>

			<button type="submit" class="sc-button sc-button--standard sc-button--primary sc-button--medium sc-button--has-label sc-button-reset"><span class="sc-button__label">
				<?php if ( '' !== $button_text ) : ?>
					<?php echo wp_kses( $button_text, [ 'strong' => [], 'em' => [] ] ); ?>
				<?php else : ?>
					<?php foreach ( $button_labels as $kind => $label ) : ?>
						<span class="sc-customer-plan-switch__label is-<?php echo esc_attr( $kind ); ?>"><?php echo esc_html( $label ); ?></span>
					<?php endforeach; ?>
				<?php endif; ?>
			</span></button>
		</form>
	<?php endif; ?>
</section>
