<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Unit\Core\Infrastructure\Logging;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Core\Infrastructure\Logging\ErrorLogLogger;
use Tiparna\Framework\Core\PluginIdentity;
use Tiparna\Framework\Tests\Support\CapturesErrorLogTrait;

#[CoversClass( ErrorLogLogger::class )]
final class ErrorLogLoggerTest extends TestCase {
	use CapturesErrorLogTrait;

	public function test_without_wp_debug_a_record_below_warning_is_dropped(): void {
		self::assertFalse( \defined( 'WP_DEBUG' ) );
		$this->redirect_error_log();
		new ErrorLogLogger( new PluginIdentity( __FILE__, 'acme', 'acme' ) )->info( 'Cache is cold.' );
		$log = $this->read_error_log();

		self::assertSame( '', $log );
	}
}
