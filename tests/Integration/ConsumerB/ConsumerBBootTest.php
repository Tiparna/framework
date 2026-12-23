<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\ConsumerB;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Tests\Integration\Support\CreatesUsersTrait;
use Tiparna\Framework\Tests\Integration\Support\InstallsConsumersTrait;

#[CoversNothing]
#[Group( 'without-woocommerce' )]
final class ConsumerBBootTest extends TestCase {
	use CreatesUsersTrait;
	use InstallsConsumersTrait;

	public function test_the_plugin_boots_without_woocommerce_and_its_settings_tab_renders_its_field(): void {
		$plugin  = $this->install_consumer( 'consumer-b', 'acme-consumer-b' );
		$request = $this->consumer_request( 'GET', 'options-general.php?page=acme_cb', $this->create_user( 'acme_cb_admin', 'administrator' ), array( 'activate' => $plugin ) );

		self::assertNull( $request['died'] );
		self::assertFalse( $request['records']['woocommerce_present'] );
		self::assertSame( 'succeeded', $request['records']['consumer_b']['status'] );
		self::assertStringContainsString( 'name="acme_cb_greeting"', $request['body'] );
	}
}
