<?php
/**
 * TOTP Manager Test
 *
 * @package stutzmedien/2fa
 */

namespace Andromeda\TwoFactorAuth\Tests\Unit;

use Andromeda\TwoFactorAuth\TotpManager;
use PHPUnit\Framework\TestCase;
use OTPHP\TOTP;
use Psr\Clock\ClockInterface;

class TotpManagerTest extends TestCase {

	private const PERIOD_START = 1_800_000_000;

	private $totp_manager;

	protected function setUp(): void {
		parent::setUp();
		$this->totp_manager = $this->manager_at( self::PERIOD_START + 15 );
	}

	private function manager_at( int $timestamp ): TotpManager {
		$clock = $this->createStub( ClockInterface::class );
		$clock->method( 'now' )->willReturn( new \DateTimeImmutable( '@' . $timestamp ) );

		return new TotpManager( $clock );
	}

	public function test_generate_totp_returns_totp_instance() {
		$totp = $this->totp_manager->generate_totp();
		
		$this->assertInstanceOf( TOTP::class, $totp );
		$this->assertNotEmpty( $totp->getSecret() );
	}

	public function test_create_from_secret() {
		$secret = 'JBSWY3DPEHPK3PXP';
		$totp   = $this->totp_manager->create_from_secret( $secret );
		
		$this->assertInstanceOf( TOTP::class, $totp );
		$this->assertEquals( $secret, $totp->getSecret() );
	}

	public function test_get_provisioning_uri() {
		$secret = 'JBSWY3DPEHPK3PXP';
		$email  = 'test@example.com';
		$issuer = 'Test Site';

		$uri = $this->totp_manager->get_provisioning_uri( $secret, $email, $issuer );

		$this->assertStringContainsString( 'otpauth://totp/', $uri );
		$this->assertStringContainsString( urlencode( $email ), $uri );
		$this->assertStringContainsString( $secret, $uri );
	}

	public function test_verify_code_with_valid_code() {
		$secret = 'JBSWY3DPEHPK3PXP';
		$totp   = $this->totp_manager->create_from_secret( $secret );
		$code   = $totp->now();

		$result = $this->totp_manager->verify_code( $secret, $code );

		$this->assertTrue( $result );
	}

	public function test_verify_code_with_invalid_code() {
		$secret = 'JBSWY3DPEHPK3PXP';
		$code   = '000000';

		$result = $this->totp_manager->verify_code( $secret, $code );

		$this->assertFalse( $result );
	}

	public function test_verify_code_with_empty_secret() {
		$result = $this->totp_manager->verify_code( '', '123456' );

		$this->assertFalse( $result );
	}

	public function test_verify_code_with_empty_code() {
		$secret = 'JBSWY3DPEHPK3PXP';
		$result = $this->totp_manager->verify_code( $secret, '' );

		$this->assertFalse( $result );
	}

	public function test_get_current_code() {
		$secret = 'JBSWY3DPEHPK3PXP';
		$code   = $this->totp_manager->get_current_code( $secret );

		$this->assertMatchesRegularExpression( '/^\d{6}$/', $code );
	}

	/**
	 * @dataProvider verification_times
	 */
	public function test_default_verification_window( $displayed, $received, $expected ) {
		$secret = 'JBSWY3DPEHPK3PXP';
		$server = $this->manager_at( self::PERIOD_START + $received );
		$code   = $server->create_from_secret( $secret )->at( self::PERIOD_START + $displayed );

		$this->assertSame( $expected, $server->verify_code( $secret, $code ) );
	}

	public static function verification_times(): array {
		// Seconds relative to the start of a 30-second period.
		return array(
			'typed across rollover'       => array( 28, 31, true ),
			'device five seconds ahead'   => array( 32, 27, true ),
			'previous period'             => array( -15, 15, true ),
			'current period'              => array( 15, 15, true ),
			'next period'                 => array( 45, 15, true ),
			'last second two periods ago' => array( -31, 15, false ),
			'first second two ahead'      => array( 60, 15, false ),
		);
	}

	public function test_zero_window_only_accepts_current_period() {
		$secret = 'JBSWY3DPEHPK3PXP';
		$totp   = $this->totp_manager->create_from_secret( $secret );

		$this->assertTrue( $this->totp_manager->verify_code( $secret, $totp->now(), 0 ) );
		$this->assertFalse( $this->totp_manager->verify_code( $secret, $totp->at( self::PERIOD_START - 1 ), 0 ) );
		$this->assertFalse( $this->totp_manager->verify_code( $secret, $totp->at( self::PERIOD_START + 30 ), 0 ) );
	}

	public function test_window_is_capped_at_one_adjacent_period() {
		$secret = 'JBSWY3DPEHPK3PXP';
		$totp   = $this->totp_manager->create_from_secret( $secret );

		$this->assertTrue( $this->totp_manager->verify_code( $secret, $totp->at( self::PERIOD_START - 1 ), 2 ) );
		$this->assertFalse( $this->totp_manager->verify_code( $secret, $totp->at( self::PERIOD_START - 31 ), 2 ) );
		$this->assertFalse( $this->totp_manager->verify_code( $secret, $totp->at( self::PERIOD_START + 60 ), 2 ) );
	}
}
