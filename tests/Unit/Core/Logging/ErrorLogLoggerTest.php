<?php declare( strict_types=1 );

namespace DeepWebSolutions\Framework\Tests\Unit\Core\Logging;

use DeepWebSolutions\Framework\Core\Logging\ErrorLogLogger;
use DeepWebSolutions\Framework\Core\PluginIdentity;
use DeepWebSolutions\Framework\Tests\Support\CapturesErrorLogTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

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
