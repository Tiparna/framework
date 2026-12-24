<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\Personas;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Tests\Integration\Support\CreatesUsersTrait;
use Tiparna\Framework\Tests\Integration\Support\InstallsConsumersTrait;

#[CoversNothing]
#[Group( 'without-woocommerce' )]
final class CorePersonaTest extends TestCase {
	use CreatesUsersTrait;
	use InstallsConsumersTrait;

	public function test_the_plugin_boots_its_components_and_runs_its_migration_without_woocommerce(): void {
		$plugin  = $this->install_consumer( 'personas/core', 'acme-persona-core' );
		$request = $this->consumer_request( 'GET', 'index.php', $this->create_user( 'acme_pc_admin', 'administrator' ), array( 'activate' => $plugin ) );

		self::assertNull( $request['died'] );
		self::assertFalse( $request['records']['woocommerce_present'] );
		self::assertSame( 'succeeded', $request['records']['persona_core']['status'] );
		self::assertSame( 1, $request['records']['persona_core']['boot_succeeded'] );
		self::assertSame( 'Acme\\PersonaCore\\Scoped\\Tiparna\\Framework\\Core\\Migration\\MigrationRunner', $request['records']['persona_core']['migrations'] );
		self::assertTrue( $request['records']['greeting_shortcode'] );
		self::assertSame( 'Hello', get_option( 'acme_pc_greeting' ) );
		self::assertSame( 'no', get_option( 'acme_pc_delete_data' ) );
	}

	// A plugin that wordpress.org updates ships without the updater.
	public function test_a_build_without_the_updater_boots(): void {
		$plugin  = $this->install_consumer( 'personas/core', 'acme-persona-core', array( 'vendor-prefixed/tiparna/framework-bootstrap/src/Updater.php' ) );
		$request = $this->consumer_request( 'GET', 'index.php', $this->create_user( 'acme_pc_admin', 'administrator' ), array( 'activate' => $plugin ) );

		self::assertNull( $request['died'] );
		self::assertSame( 'succeeded', $request['records']['persona_core']['status'] );
	}

	public function test_a_consenting_uninstall_removes_the_plugin_s_options(): void {
		update_option( 'acme_pc_greeting', 'Hello' );
		update_option( 'acme_pc_delete_data', 'yes' );
		update_option( 'acme_pc_revision', 1 );
		$plugin  = $this->install_consumer( 'personas/core', 'acme-persona-core' );
		$request = $this->consumer_request( 'GET', 'index.php', $this->create_user( 'acme_pc_admin', 'administrator' ), array( 'uninstall' => $plugin ) );

		self::assertTrue( $request['records']['deleted'] );
		self::assertFalse( get_option( 'acme_pc_greeting' ) );
		self::assertFalse( get_option( 'acme_pc_delete_data' ) );
		self::assertFalse( get_option( 'acme_pc_revision' ) );
	}
}
