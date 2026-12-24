<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\WooCommerce\Logging;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel as PsrLogLevel;
use Tiparna\Framework\Core\PluginIdentity;
use Tiparna\Framework\Tests\Support\CapturesErrorLogTrait;
use Tiparna\Framework\WooCommerce\Logging\WooCommerceLogger;

#[CoversClass( WooCommerceLogger::class )]
#[Group( 'without-woocommerce' )]
final class WooCommerceLoggerWithoutWooCommerceTest extends TestCase {
	use CapturesErrorLogTrait;

	#[\Override]
	protected function setUp(): void {
		$this->redirect_error_log();
	}

	public function test_without_woocommerce_every_record_that_passes_the_threshold_reaches_the_error_log(): void {
		self::assertFalse( \function_exists( 'wc_get_logger' ) );
		$logger = new WooCommerceLogger( new PluginIdentity( __FILE__, 'acme', 'acme' ), PsrLogLevel::WARNING );

		$logger->notice( 'Cache is warm.' );
		$logger->warning( 'Cache {name} is cold.', array( 'name' => 'acme' ) );

		$log = $this->read_error_log();
		self::assertStringContainsString( '[acme.warning] Cache acme is cold.', $log );
		self::assertStringNotContainsString( 'Cache is warm.', $log );
	}
}
