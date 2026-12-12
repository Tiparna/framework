<?php declare( strict_types=1 );

namespace DeepWebSolutions\Framework\Tests\Integration\ConsumerA;

use DeepWebSolutions\Framework\Tests\Integration\Support\CreatesUsersTrait;
use DeepWebSolutions\Framework\Tests\Integration\Support\InstallsConsumersTrait;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class ConsumerABuildTest extends TestCase {
	use CreatesUsersTrait;
	use InstallsConsumersTrait;

	protected const string BUILD_NOTICE = 'Acme Consumer A is missing some of its files, so its features are off. Reinstall the plugin to restore them.';

	public function test_a_missing_bootstrap_package_shows_the_build_notice_to_plugin_managers_and_the_safeguard_holds(): void {
		$file   = 'vendor-prefixed/ahegyes/wp-framework-bootstrap/load.php';
		$plugin = $this->install_consumer( 'consumer-a', 'acme-consumer-a', array( $file ) );
		$spec   = array(
			'activate'   => $plugin,
			'missing'    => array( $file ),
			'relaxation' => false,
		);

		$admin  = $this->consumer_request( 'GET', 'index.php', $this->make_user( 'acme_ca_admin', 'administrator' ), $spec );
		$editor = $this->consumer_request( 'GET', 'index.php', $this->make_user( 'acme_ca_editor', 'editor' ), $spec );

		foreach ( array( $admin, $editor ) as $request ) {
			self::assertNull( $request['died'] );
			self::assertStringContainsString( 'id="wpfooter"', $request['body'] );
			self::assertTrue( $request['records']['safeguards_loaded'] );
			self::assertFalse( $request['records']['can_export'] );
		}
		self::assertStringContainsString( self::BUILD_NOTICE, $admin['body'] );
		self::assertStringNotContainsString( self::BUILD_NOTICE, $editor['body'] );
	}

	public function test_a_site_below_the_php_floor_keeps_the_safeguard_and_gets_core_s_message_and_the_updater_while_nothing_else_loads(): void {
		$plugin  = $this->install_consumer( 'consumer-a', 'acme-consumer-a', array(), array( 'Requires PHP' => '99' ) );
		$request = $this->consumer_request(
			'GET',
			'index.php',
			$this->make_user( 'acme_ca_admin', 'administrator' ),
			array(
				'activate'   => $plugin,
				'relaxation' => false,
			)
		);

		self::assertNull( $request['died'] );
		self::assertStringContainsString( 'id="wpfooter"', $request['body'] );
		self::assertStringContainsString( 'does not meet minimum requirements for Acme Consumer A. The plugin requires PHP 99.', $request['body'] );
		self::assertTrue( $request['records']['updater_hooked'] );
		self::assertSame( 10, $request['records']['safeguard_attached'] );
		self::assertFalse( $request['records']['can_export'] );
		self::assertFalse( $request['records']['consumer_a']['functions_loaded'] );
	}
}
