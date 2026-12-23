<?php
/**
 * TOTP Manager class - handles TOTP generation and verification.
 *
 * @package stutzmedien/2fa
 * @since   26.0.0
 * @license GPL-2.0-or-later
 */

namespace Andromeda\TwoFactorAuth;

use OTPHP\TOTP;
use Psr\Clock\ClockInterface;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * TOTP Manager Class
 */
class TotpManager {
	/**
	 * Use the system clock unless a clock is supplied.
	 *
	 * @param ClockInterface|null $clock Optional clock shared by generation and verification.
	 */
	public function __construct( private readonly ?ClockInterface $clock = null ) {}

	/**
	 * Generate a new TOTP instance with a random secret.
	 *
	 * @return TOTP
	 */
	public function generate_totp() {
		return TOTP::generate( $this->clock );
	}

	/**
	 * Create TOTP instance from existing secret.
	 *
	 * @param string $secret The TOTP secret.
	 * @return TOTP
	 */
	public function create_from_secret( $secret ) {
		return TOTP::createFromSecret( $secret, $this->clock );
	}

	/**
	 * Get the provisioning URI for a user.
	 *
	 * @param string $secret The TOTP secret.
	 * @param string $email  User email.
	 * @param string $issuer Site name/issuer.
	 * @return string
	 */
	public function get_provisioning_uri( $secret, $email, $issuer ) {
		$totp = $this->create_from_secret( $secret );
		$totp->setLabel( $email );
		$totp->setIssuer( $issuer );

		return $totp->getProvisioningUri();
	}

	/**
	 * Verify a TOTP code.
	 *
	 * @param string $secret The TOTP secret.
	 * @param string $code   The code to verify.
	 * @param int    $window Adjacent periods to accept on each side, capped at one. Use 0 for the current period only.
	 * @return bool
	 */
	public function verify_code( $secret, $code, $window = 1 ) {
		if ( empty( $secret ) || empty( $code ) ) {
			return false;
		}

		$totp = $this->create_from_secret( $secret );
		$now  = $this->clock?->now()->getTimestamp() ?? time();

		if ( $totp->verify( $code, $now ) ) {
			return true;
		}

		if ( $window <= 0 ) {
			return false;
		}

		// OTPHP's leeway is in seconds and must be shorter than one period.
		$period = $totp->getPeriod();
		return ( $now - $period >= $totp->getEpoch() && $totp->verify( $code, $now - $period ) )
			|| $totp->verify( $code, $now + $period );
	}

	/**
	 * Get the current TOTP code for a secret (for testing purposes).
	 *
	 * @param string $secret The TOTP secret.
	 * @return string
	 */
	public function get_current_code( $secret ) {
		$totp = $this->create_from_secret( $secret );

		return $totp->now();
	}
}
