<?php

namespace SureCart\WordPress\Users;

/**
 * Proves that a request comes from the browser that created the checkout.
 *
 * Confirm is open to anyone holding the checkout ID and creates the customer's
 * WordPress user, so only the buyer's browser may be signed in to it, or set its password.
 * The cookie is signed, not stored, and survives off-site payment returns because
 * it is SameSite=Lax.
 */
class CheckoutBuyerCookie {
	/**
	 * How long the browser may still create its account: a cart session plus an off-site
	 * payment, matching the checkout password's transient. Finalize renews it.
	 *
	 * @var int
	 */
	const TTL = DAY_IN_SECONDS;

	/**
	 * Cookie name prefix; the checkout ID follows it so parallel checkouts don't clash.
	 *
	 * Keep it stable: it is also part of the signed message, so changing it voids every cookie already issued.
	 *
	 * @var string
	 */
	const PREFIX = 'sc_checkout_buyer_';

	/**
	 * Transient prefix marking a checkout whose proofs are void.
	 *
	 * @var string
	 */
	const VOID_PREFIX = 'sc_checkout_buyer_void_';

	/**
	 * Give the current browser the proof for this checkout.
	 *
	 * @param string $checkout_id Checkout ID.
	 *
	 * @return void
	 */
	public function issue( $checkout_id ): void {
		if ( ! $this->isValidId( $checkout_id ) ) {
			return;
		}

		$expires = time() + self::TTL;
		$this->send( $this->name( $checkout_id ), $this->value( $checkout_id, $expires ), $expires );
	}

	/**
	 * Does the current request carry an unexpired proof for this checkout?
	 *
	 * @param string $checkout_id Checkout ID.
	 *
	 * @return bool
	 */
	public function isPresent( $checkout_id ): bool {
		if ( ! $this->isValidId( $checkout_id ) ) {
			return false;
		}

		$cookie = $_COOKIE[ $this->name( $checkout_id ) ] ?? ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared with hash_equals only.
		if ( ! is_string( $cookie ) || false === strpos( $cookie, '.' ) ) {
			return false;
		}

		list( $expires ) = explode( '.', $cookie, 2 );
		if ( ! ctype_digit( $expires ) || (int) $expires < time() ) {
			return false;
		}

		if ( get_transient( self::VOID_PREFIX . $checkout_id ) ) {
			return false;
		}

		return hash_equals( $this->value( $checkout_id, (int) $expires ), $cookie );
	}

	/**
	 * Stop honoring any proof for this checkout.
	 *
	 * The cookie only proves who created the checkout. When another browser pays for it,
	 * the creator must not get the payer's account or choose its password.
	 *
	 * @param string $checkout_id Checkout ID.
	 *
	 * @return void
	 */
	public function void( $checkout_id ): void {
		if ( ! $this->isValidId( $checkout_id ) ) {
			return;
		}

		set_transient( self::VOID_PREFIX . $checkout_id, 1, self::TTL );
	}

	/**
	 * Remove the proof once it has been used.
	 *
	 * @param string $checkout_id Checkout ID.
	 *
	 * @return void
	 */
	public function clear( $checkout_id ): void {
		if ( ! $this->isValidId( $checkout_id ) ) {
			return;
		}

		$this->send( $this->name( $checkout_id ), '', time() - YEAR_IN_SECONDS );
		unset( $_COOKIE[ $this->name( $checkout_id ) ] );
	}

	/**
	 * The signed cookie value: its expiry, then an HMAC binding it to the checkout.
	 *
	 * @param string $checkout_id Checkout ID.
	 * @param int    $expires     Unix time the proof expires.
	 *
	 * @return string
	 */
	public function value( $checkout_id, $expires ): string {
		return $expires . '.' . hash_hmac( 'sha256', self::PREFIX . $checkout_id . '|' . $expires, wp_salt( 'auth' ) );
	}

	/**
	 * Cookie name for a checkout.
	 *
	 * @param string $checkout_id Checkout ID.
	 *
	 * @return string
	 */
	public function name( $checkout_id ): string {
		return self::PREFIX . $checkout_id;
	}

	/**
	 * Only IDs that are safe in a cookie name and in a platform path (no `..`, `?` or `#`).
	 *
	 * @param mixed $checkout_id Checkout ID.
	 *
	 * @return bool
	 */
	public function isValidId( $checkout_id ): bool {
		return is_string( $checkout_id ) && 1 === preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $checkout_id );
	}

	/**
	 * Send the cookie, and mirror it into $_COOKIE for the rest of this request.
	 *
	 * @param string $name    Cookie name.
	 * @param string $value   Cookie value.
	 * @param int    $expires Unix expiry.
	 *
	 * @return void
	 */
	protected function send( $name, $value, $expires ): void {
		if ( ! headers_sent() ) {
			setcookie(
				$name,
				$value,
				array(
					'expires'  => $expires,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => (string) COOKIE_DOMAIN,
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}

		// REST responses send headers after the callback, so a skipped setcookie() only happens under test output.
		$_COOKIE[ $name ] = $value;
	}
}
