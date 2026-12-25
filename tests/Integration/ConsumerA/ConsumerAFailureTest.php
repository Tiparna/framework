<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\ConsumerA;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Tests\Integration\Support\CreatesUsersTrait;
use Tiparna\Framework\Tests\Integration\Support\InstallsConsumersTrait;

#[CoversNothing]
final class ConsumerAFailureTest extends TestCase {
	use CreatesUsersTrait;
	use InstallsConsumersTrait;

	public static function locales(): array {
		return array(
			'english' => array( 'en_US', 'Acme Consumer A could not finish starting, so its features may be unavailable. Error: The fault injector failed its construction. The error has been logged.' ),
			'german'  => array( 'de_DE', 'Acme Consumer A konnte nicht vollständig starten, daher sind seine Funktionen möglicherweise nicht verfügbar. Fehler: The fault injector failed its construction. Der Fehler wurde protokolliert.' ),
		);
	}

	#[DataProvider( 'locales' )]
	public function test_a_component_constructor_that_throws_shows_the_failure_notice_and_registers_no_component_hook( string $locale, string $notice ): void {
		$plugin  = $this->install_consumer( 'consumer-a', 'acme-consumer-a' );
		$request = $this->consumer_request(
			'GET',
			'index.php',
			$this->create_user( 'acme_ca_admin', 'administrator' ),
			array(
				'activate'  => $plugin,
				'constants' => array( 'ACME_CA_FAULT' => 'construct' ),
				'locale'    => $locale,
			)
		);

		self::assertNull( $request['died'] );
		self::assertStringContainsString( 'id="wpfooter"', $request['body'] );
		self::assertStringContainsString( $notice, $request['body'] );
		self::assertSame( 'failed', $request['records']['consumer_a']['status'] );
		self::assertFalse( $request['records']['export_hooked'] );
	}

	public function test_a_register_hooks_throw_after_a_relaxation_keeps_the_safeguard_and_the_request_completes(): void {
		$plugin  = $this->install_consumer( 'consumer-a', 'acme-consumer-a' );
		$request = $this->consumer_request(
			'GET',
			'index.php',
			$this->create_user( 'acme_ca_admin', 'administrator' ),
			array(
				'activate'  => $plugin,
				'constants' => array( 'ACME_CA_FAULT' => 'register' ),
			)
		);

		self::assertNull( $request['died'] );
		self::assertStringContainsString( 'id="wpfooter"', $request['body'] );
		self::assertStringContainsString( 'Acme Consumer A could not finish starting, so its features may be unavailable. Error: The fault injector failed its hook registration. The error has been logged.', $request['body'] );
		self::assertSame( 'failed', $request['records']['consumer_a']['status'] );
		self::assertSame( 0, $request['records']['consumer_a']['boot_succeeded'] );
		self::assertSame( array( 'do_not_allow' ), $request['records']['export_caps'] );
	}

	public function test_a_missing_component_class_file_shows_the_failure_notice(): void {
		$plugin  = $this->install_consumer( 'consumer-a', 'acme-consumer-a', array( 'src/Exports.php' ) );
		$request = $this->consumer_request( 'GET', 'index.php', $this->create_user( 'acme_ca_admin', 'administrator' ), array( 'activate' => $plugin ) );

		self::assertNull( $request['died'] );
		self::assertStringContainsString( 'id="wpfooter"', $request['body'] );
		self::assertStringContainsString( 'Acme Consumer A could not finish starting, so its features may be unavailable. Error: Class &#39;Acme\ConsumerA\Exports&#39; does not implement ComponentInterface. The error has been logged.', $request['body'] );
		self::assertSame( 'failed', $request['records']['consumer_a']['status'] );
	}
}
