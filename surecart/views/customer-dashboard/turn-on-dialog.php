<?php
/**
 * Confirmation for turning the block dashboard on for every customer, from the classic page or a preview.
 *
 * @var string $turn_on_url Nonce-protected link that turns it on.
 * @var string $preview_url Preview link when the admin hasn't previewed yet, else ''.
 */

$preview_url = $preview_url ?? '';
$icon        = static fn( $name, $class ) => wp_kses(
	\SureCart::svg()->get(
		$name,
		[
			'class'       => $class,
			'aria-hidden' => 'true',
		]
	),
	sc_allowed_svg_html()
);
$points      = [
	[ 'check', __( 'Edit every screen with blocks in the Site Editor.', 'surecart' ) ],
	[ 'check', __( 'Switch back anytime in SureCart settings.', 'surecart' ) ],
	[ 'info', __( 'Blocks you added to the classic dashboard page won’t show while it’s on.', 'surecart' ) ],
];
?>
<dialog id="sc-dashboard-turn-on" class="sc-dashboard-turn-on" aria-labelledby="sc-dashboard-turn-on-title" aria-describedby="sc-dashboard-turn-on-text">
	<div class="sc-dashboard-turn-on__body">
		<button type="button" class="sc-dashboard-turn-on__close" data-close>
			<?php echo $icon( 'x', '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span class="screen-reader-text"><?php esc_html_e( 'Close', 'surecart' ); ?></span>
		</button>
		<div class="sc-dashboard-turn-on__header">
			<span class="sc-dashboard-turn-on__badge"><?php echo $icon( 'layout', '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<h2 id="sc-dashboard-turn-on-title"><?php esc_html_e( 'Turn on the new dashboard?', 'surecart' ); ?></h2>
		</div>
		<p id="sc-dashboard-turn-on-text">
			<?php
			echo esc_html(
				$preview_url
					? __( 'Every customer gets the new dashboard right away. We recommend previewing it first; only you see the preview.', 'surecart' )
					: __( 'Every customer gets the dashboard you are previewing right away.', 'surecart' )
			);
			?>
		</p>
		<ul class="sc-dashboard-turn-on__points">
			<?php foreach ( $points as [ $name, $text ] ) : ?>
				<li class="sc-dashboard-turn-on__point--<?php echo esc_attr( $name ); ?>"><?php echo $icon( $name, '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html( $text ); ?></span></li>
			<?php endforeach; ?>
		</ul>
	</div>
	<div class="sc-dashboard-turn-on__actions">
		<?php if ( $preview_url ) : ?>
			<a class="sc-button sc-button--standard sc-button--default sc-button--medium sc-button--has-label sc-button-reset sc-dashboard-turn-on__cancel" href="<?php echo esc_url( $preview_url ); ?>" autofocus><span class="sc-button__label"><?php esc_html_e( 'Preview First', 'surecart' ); ?></span></a>
		<?php else : ?>
			<button type="button" class="sc-button sc-button--standard sc-button--default sc-button--medium sc-button--has-label sc-button-reset sc-dashboard-turn-on__cancel" data-close autofocus><span class="sc-button__label"><?php esc_html_e( 'Keep Previewing', 'surecart' ); ?></span></button>
		<?php endif; ?>
		<a class="sc-button sc-button--standard sc-button--primary sc-button--medium sc-button--has-label sc-button-reset sc-dashboard-turn-on__confirm" href="<?php echo esc_url( $turn_on_url ); ?>"><span class="sc-spinner" aria-hidden="true"></span><span class="sc-button__label"><?php esc_html_e( 'Turn On for Customers', 'surecart' ); ?></span></a>
	</div>
</dialog>
<style>
	/* Admin UI on a theme's page: scoping to the ID keeps theme styles out. */
	#sc-dashboard-turn-on {
		--sc-turn-on-accent: var(--sc-color-primary-500, #2271b1);
		box-sizing: border-box;
		width: min(480px, calc(100vw - 32px));
		padding: 0;
		border: 0;
		border-radius: 14px;
		overflow: hidden;
		background: #fff;
		color: #1e1e1e;
		box-shadow: 0 24px 60px rgba(15, 23, 42, 0.28);
		font: 14px/1.55 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
	}
	#sc-dashboard-turn-on::backdrop {
		background: rgba(15, 23, 42, 0.5);
	}
	#sc-dashboard-turn-on svg {
		flex-shrink: 0;
		width: 18px;
		height: 18px;
	}
	#sc-dashboard-turn-on .sc-dashboard-turn-on__body {
		position: relative;
		padding: 24px 28px;
	}
	#sc-dashboard-turn-on .sc-dashboard-turn-on__close {
		position: absolute;
		inset-block-start: 14px;
		inset-inline-end: 14px;
		display: inline-flex;
		padding: 6px;
		border: 0;
		border-radius: 6px;
		background: transparent;
		color: #757575;
		box-shadow: none;
		cursor: pointer;
	}
	#sc-dashboard-turn-on .sc-dashboard-turn-on__close:hover {
		background: #f0f0f1;
		color: #1e1e1e;
	}
	#sc-dashboard-turn-on .sc-dashboard-turn-on__header {
		display: flex;
		align-items: center;
		gap: 12px;
		margin-block-end: 12px;
		padding-inline-end: 28px;
	}
	#sc-dashboard-turn-on .sc-dashboard-turn-on__badge {
		display: inline-flex;
		flex-shrink: 0;
		padding: 9px;
		border-radius: 10px;
		background: color-mix(in srgb, var(--sc-turn-on-accent) 12%, #fff);
		color: var(--sc-turn-on-accent);
	}
	#sc-dashboard-turn-on .sc-dashboard-turn-on__badge svg {
		width: 20px;
		height: 20px;
	}
	#sc-dashboard-turn-on h2 {
		margin: 0;
		color: inherit;
		font-family: inherit;
		font-size: 19px;
		font-weight: 600;
		line-height: 1.3;
		letter-spacing: normal;
		text-transform: none;
	}
	#sc-dashboard-turn-on p {
		margin: 0 0 18px;
		color: #50575e;
	}
	#sc-dashboard-turn-on .sc-dashboard-turn-on__points {
		display: grid;
		gap: 10px;
		margin: 0;
		padding: 0;
		list-style: none;
	}
	#sc-dashboard-turn-on .sc-dashboard-turn-on__points li {
		display: flex;
		gap: 10px;
		margin: 0;
		color: #1e1e1e;
	}
	#sc-dashboard-turn-on .sc-dashboard-turn-on__points svg {
		margin-block-start: 2px;
		color: #00a32a;
	}
	#sc-dashboard-turn-on .sc-dashboard-turn-on__point--info svg {
		color: #996800;
	}
	#sc-dashboard-turn-on .sc-dashboard-turn-on__actions {
		display: flex;
		flex-wrap: wrap;
		justify-content: flex-end;
		gap: 8px;
		padding: 16px 28px;
		border-block-start: 1px solid #e2e4e7;
		background: #f8f9fa;
	}
	#sc-dashboard-turn-on a.sc-button {
		text-decoration: none;
	}
	/* Themes restyle <button>; keep the default button outlined like the link version. */
	#sc-dashboard-turn-on .sc-button--default {
		border: 1px solid #c3c4c7;
		background: #fff;
		color: #1e1e1e;
	}
	/* The classic page lacks the dashboard CSS that positions button spinners. */
	#sc-dashboard-turn-on .sc-button > .sc-spinner {
		display: none;
		position: absolute;
		inset: 0;
		margin: auto;
		border-color: currentColor;
		border-top-color: transparent;
	}
	#sc-dashboard-turn-on .sc-button--busy > .sc-spinner {
		display: block;
	}
	#sc-dashboard-turn-on [aria-disabled='true']:not(.sc-button--busy) {
		opacity: 0.6;
		cursor: not-allowed;
	}
</style>
<script>
	( function () {
		var dialog = document.getElementById( 'sc-dashboard-turn-on' );
		if ( ! dialog || ! dialog.showModal ) {
			return;
		}
		var busy = function () {
			return !! dialog.querySelector( '.sc-button--busy' );
		};
		document.addEventListener( 'click', function ( event ) {
			if ( event.target.closest( '#wp-admin-bar-surecart-dashboard-turn-on a' ) ) {
				event.preventDefault();
				dialog.showModal();
			}
		} );
		// The link is navigating away; ignore more clicks until it does.
		dialog.querySelector( '.sc-dashboard-turn-on__confirm' ).addEventListener( 'click', function ( event ) {
			if ( busy() ) {
				event.preventDefault();
				return;
			}
			this.classList.add( 'sc-button--busy' );
			this.setAttribute( 'aria-disabled', 'true' );
			dialog.querySelector( '.sc-dashboard-turn-on__cancel' ).setAttribute( 'aria-disabled', 'true' );
		} );
		dialog.querySelector( '.sc-dashboard-turn-on__cancel' ).addEventListener( 'click', function ( event ) {
			if ( busy() ) {
				event.preventDefault();
			}
		} );
		dialog.addEventListener( 'cancel', function ( event ) {
			if ( busy() ) {
				event.preventDefault();
			}
		} );
		// Close buttons, and a click on the backdrop, which lands on the dialog itself.
		dialog.addEventListener( 'click', function ( event ) {
			if ( ! busy() && ( event.target === dialog || event.target.closest( '[data-close]' ) ) ) {
				dialog.close();
			}
		} );
	}() );
</script>
