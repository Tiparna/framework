<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\ConsumerA;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Tests\Integration\Support\CreatesUsersTrait;
use Tiparna\Framework\Tests\Integration\Support\InstallsConsumersTrait;

#[CoversNothing]
final class ConsumerADeactivationTest extends TestCase {
	use CreatesUsersTrait;
	use InstallsConsumersTrait;

	protected const string HOOK = 'acme_consumer_a/migration/run';

	#[After]
	protected function unschedule_hook(): void {
		wp_unschedule_hook( self::HOOK );
		as_unschedule_all_actions( self::HOOK );
	}

	public function test_deactivation_unschedules_the_plugins_jobs_on_both_schedulers(): void {
		$plugin = $this->install_consumer( 'consumer-a', 'acme-consumer-a' );
		$this->store_active_plugins( array( 'woocommerce/woocommerce.php', $plugin ) );
		wp_schedule_single_event( \time() + HOUR_IN_SECONDS, self::HOOK );
		as_schedule_single_action( \time() + HOUR_IN_SECONDS, self::HOOK, array(), 'acme_ca' );

		$this->consumer_request( 'GET', 'plugins.php?action=deactivate&plugin=' . \rawurlencode( $plugin ), $this->create_user( 'acme_ca_admin', 'administrator' ), array( 'nonce' => "deactivate-plugin_$plugin" ) );

		self::assertSame( array( 'woocommerce/woocommerce.php' ), get_option( 'active_plugins' ) );
		self::assertFalse( wp_next_scheduled( self::HOOK ) );
		self::assertFalse( as_has_scheduled_action( self::HOOK ) );
	}
}
