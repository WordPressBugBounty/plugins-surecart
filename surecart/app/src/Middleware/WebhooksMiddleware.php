<?php

namespace SureCart\Middleware;

use Closure;
use SureCart\Models\RegisteredWebhook;
use SureCartCore\Requests\RequestInterface;

/**
 * Middleware for handling model archiving.
 */
class WebhooksMiddleware {
	/**
	 * Holds the current request.
	 *
	 * @var  RequestInterface
	 */
	protected $request;

	/**
	 * How far, in seconds, the signed timestamp may differ from the server time.
	 *
	 * Lambda dispatch signs at queue time and can deliver up to 6h later; the extra 5 min covers the delivery
	 * and clock drift. Replays inside the window are still blocked by the stored webhook id dedup (kept 30 days).
	 *
	 * @var int
	 */
	const TIMESTAMP_TOLERANCE = 6 * HOUR_IN_SECONDS + 5 * MINUTE_IN_SECONDS;

	/**
	 * Handle the middleware.
	 *
	 * @param RequestInterface $request Request.
	 * @param Closure          $next Next.
	 * @return function
	 */
	public function handle( RequestInterface $request, Closure $next ) {
		$this->request = $request;

		if ( ! $this->verifySignature( $request ) ) {
			return \SureCart::json( [ 'error' => 'Invalid signature' ] )->withStatus( 403 );
		}

		// A captured request stays validly signed forever, so a stale timestamp means a replay.
		if ( ! $this->isTimestampFresh() ) {
			$this->logStaleTimestamp();
			return \SureCart::json( [ 'error' => 'Timestamp outside tolerance' ] )->withStatus( 403 );
		}

		return $next( $request );
	}

	/**
	 * Verify the signature.
	 *
	 * Fails closed when no signing secret is registered — see CVE-2026-7655.
	 * Uses hash_equals() for a timing-safe comparison.
	 *
	 * @return bool
	 */
	public function verifySignature() {
		$secret = $this->getSigningSecret();
		if ( ! is_string( $secret ) || '' === $secret ) {
			return false;
		}
		return hash_equals( (string) $this->computeHash( $secret ), (string) $this->getSignature() );
	}

	/**
	 * Is the signed timestamp within the tolerance of the current time?
	 *
	 * @return bool
	 */
	public function isTimestampFresh(): bool {
		$timestamp = (string) $this->getTimestamp();

		// Digits only, so a missing or malformed value is rejected instead of being cast to 0.
		if ( 1 !== preg_match( '/^[0-9]{1,12}\z/', $timestamp ) ) {
			return false;
		}

		return abs( time() - (int) $timestamp ) <= self::TIMESTAMP_TOLERANCE;
	}

	/**
	 * Log a validly signed request rejected for its timestamp.
	 *
	 * @return void
	 */
	protected function logStaleTimestamp(): void {
		// A captured request can be replayed at will, so log at most once an hour.
		if ( get_transient( 'surecart_webhook_stale_timestamp_logged' ) ) {
			return;
		}
		set_transient( 'surecart_webhook_stale_timestamp_logged', 1, HOUR_IN_SECONDS );

		error_log(
			sprintf(
				'SureCart: webhook rejected, signed timestamp is off from the server time by %ds (tolerance: %ds). Replayed request, delayed delivery, or the server clock is off.',
				abs( time() - (int) $this->getTimestamp() ),
				self::TIMESTAMP_TOLERANCE
			)
		);
	}

	/**
	 * Compute an HMAC with the SHA256 hash function.
	 * Use the endpoint’s signing secret as the key, and use the signed_payload string as the message.
	 *
	 * @param string|null $secret Optional signing secret. Falls back to getSigningSecret() when null.
	 * @return string
	 */
	public function computeHash( $secret = null ) {
		if ( null === $secret ) {
			$secret = $this->getSigningSecret();
		}
		return hash_hmac( 'sha256', $this->getSignedPayload(), (string) $secret );
	}

	/**
	 * Get the signing secret.
	 *
	 * @return string
	 */
	public function getSigningSecret() {
		return RegisteredWebhook::getSigningSecret();
	}

	/**
	 * Get expected json request body.
	 *
	 * @return string
	 */
	public function getBody() {
		return file_get_contents( 'php://input' );
	}

	/**
	 * Get the webhook signature.
	 *
	 * @return string
	 */
	public function getSignature() {
		return $this->request->headers( 'X-Webhook-Signature' )[0] ?? $this->request->headers( 'x-webhook-signature' )[0] ?? '';
	}

	/**
	 * Get the webhook timestamp.
	 *
	 * @return string
	 */
	public function getTimestamp() {
		return $this->request->headers( 'X-Webhook-Timestamp' )[0] ?? $this->request->headers( 'x-webhook-timestamp' )[0] ?? '';
	}

	/**
	 * Get the signed payload.
	 *
	 * @return string
	 */
	public function getSignedPayload() {
		return $this->getTimestamp() . '.' . $this->getBody();
	}
}
