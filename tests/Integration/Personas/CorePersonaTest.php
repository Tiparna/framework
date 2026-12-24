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

	protected array $roles;

	#[\Override]
	protected function setUp(): void {
		$this->roles = get_option( wp_roles()->role_key );
	}

	#[\Override]
	protected function tearDown(): void {
		update_option( wp_roles()->role_key, $this->roles );
	}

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
		self::assertTrue( get_option( wp_roles()->role_key )['editor']['capabilities']['acme_pc_view_greeting'] ?? null );
	}

	public function test_the_batched_step_moves_each_user_s_greeting_once_the_update_runs(): void {
		$admin = $this->create_user( 'acme_pc_admin', 'administrator' );
		$user  = $this->create_user( 'acme_pc_editor', 'editor' );
		update_user_meta( $admin, 'acme_greeting', 'Ahoy \\\\ matey' );
		update_user_meta( $user, 'acme_greeting', 'Old' );
		update_user_meta( $user, 'acme_pc_greeting', 'New' );

		$plugin = $this->install_consumer( 'personas/core', 'acme-persona-core' );
		grant_super_admin( $admin ); // Only a super admin can activate plugins, and so run the update, on a network.
		try {
			$this->consumer_request(
				'GET',
				'admin-post.php?action=acme_persona_core/migration/run_now',
				$admin,
				array(
					'activate' => $plugin,
					'nonce'    => 'acme_persona_core/migration/run_now',
				)
			);
		} finally {
			revoke_super_admin( $admin );
		}
		wp_cache_flush();

		self::assertSame( '2', get_option( 'acme_pc_revision' ) );
		self::assertSame( array( 'Ahoy \\ matey', 'New' ), array( get_user_meta( $admin, 'acme_pc_greeting', true ), get_user_meta( $user, 'acme_pc_greeting', true ) ) );
		self::assertSame( array( '', '' ), array( get_user_meta( $admin, 'acme_greeting', true ), get_user_meta( $user, 'acme_greeting', true ) ) );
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
