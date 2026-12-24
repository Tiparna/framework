<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\Core\Infrastructure\Logging;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\InvalidArgumentException as PsrInvalidArgumentException;
use Tiparna\Framework\Core\Infrastructure\Logging\ErrorLogLogger;
use Tiparna\Framework\Core\PluginIdentity;
use Tiparna\Framework\Tests\Integration\Support\IsolatesHooksTrait;
use Tiparna\Framework\Tests\Integration\Support\ProvidesLogMessagesTrait;
use Tiparna\Framework\Tests\Support\CapturesErrorLogTrait;

#[CoversClass( ErrorLogLogger::class )]
final class ErrorLogLoggerTest extends TestCase {
	use CapturesErrorLogTrait;
	use IsolatesHooksTrait;
	use ProvidesLogMessagesTrait;

	#[\Override]
	protected function setUp(): void {
		$this->redirect_error_log();
	}

	#[DataProvider( 'levels' )]
	public function test_every_level_reaches_the_error_log_under_wp_debug( string $level ): void {
		self::assertTrue( WP_DEBUG );

		new ErrorLogLogger( new PluginIdentity( __FILE__, 'acme', 'acme' ) )->log( $level, 'Cache {name} is cold.', array( 'name' => 'acme' ) );

		self::assertStringContainsString( "[acme.$level] Cache acme is cold.", $this->read_error_log() );
	}

	#[DataProvider( 'thresholds' )]
	public function test_a_threshold_replaces_the_wp_debug_default( string $threshold, array $logged ): void {
		$logger = new ErrorLogLogger( new PluginIdentity( __FILE__, 'acme', 'acme' ), $threshold );

		foreach ( \array_keys( self::levels() ) as $level ) {
			$logger->log( $level, 'Cache is cold.' );
		}

		\preg_match_all( '/\[acme\.(\w+)\] Cache is cold\./', $this->read_error_log(), $matches );
		self::assertSame( $logged, $matches[1] );
	}

	public function test_a_threshold_psr_3_does_not_define_is_rejected(): void {
		$this->expectException( PsrInvalidArgumentException::class );
		$this->expectExceptionMessage( "Log level 'verbose' is not a PSR-3 level." );

		new ErrorLogLogger( new PluginIdentity( __FILE__, 'acme', 'acme' ), 'verbose' );
	}

	#[DataProvider( 'levels' )]
	public function test_every_record_fires_query_monitors_action_for_its_level( string $level ): void {
		$received = array();
		add_action(
			"qm/$level",
			static function ( mixed ...$args ) use ( &$received ): void {
				$received[] = $args;
			},
			10,
			2
		);

		new ErrorLogLogger( new PluginIdentity( __FILE__, 'acme', 'acme' ) )->log( $level, 'Cache {name} is cold.', array( 'name' => 'acme' ) );

		self::assertSame( array( array( 'Cache {name} is cold.', array( 'name' => 'acme' ) ) ), $received );
	}

	public function test_a_query_monitor_action_that_throws_is_logged_after_the_record(): void {
		add_action( 'qm/warning', static fn () => throw new \UnexpectedValueException( 'The panel is broken.' ) );

		new ErrorLogLogger( new PluginIdentity( __FILE__, 'acme', 'acme' ) )->warning( 'Cache is cold.' );

		$log = $this->read_error_log();
		self::assertStringContainsString( '[acme.warning] Cache is cold.', $log );
		self::assertStringContainsString( '[acme.warning] The logger failed: UnexpectedValueException: The panel is broken. in ' . __FILE__, $log );
	}

	#[DataProvider( 'log_messages' )]
	public function test_a_record_interpolates_only_printable_context_values( string $message, array $context, string $expected ): void {
		new ErrorLogLogger( new PluginIdentity( __FILE__, 'acme', 'acme' ) )->error( $message, $context );

		self::assertStringContainsString( "[acme.error] $expected" . \PHP_EOL, $this->read_error_log() );
	}

	public function test_a_record_casts_only_the_context_values_its_message_uses(): void {
		$unused = new class() implements \Stringable {
			public int $casts = 0;

			#[\Override]
			public function __toString(): string {
				++$this->casts;
				return 'unused';
			}
		};

		new ErrorLogLogger( new PluginIdentity( __FILE__, 'acme', 'acme' ) )->error(
			'Hello {name}.',
			array(
				'name'   => 'world',
				'unused' => $unused,
			)
		);

		self::assertStringContainsString( '[acme.error] Hello world.', $this->read_error_log() );
		self::assertSame( 0, $unused->casts );
	}

	public function test_an_exception_in_the_context_is_logged_with_its_class_location_and_trace(): void {
		$exception = new \RuntimeException( 'Cache is cold.' );

		new ErrorLogLogger( new PluginIdentity( __FILE__, 'acme', 'acme' ) )->error(
			'Warm-up failed: {message}',
			array(
				'message'   => $exception->getMessage(),
				'exception' => $exception,
			)
		);

		$log = $this->read_error_log();
		self::assertStringContainsString( '[acme.error] Warm-up failed: Cache is cold.', $log );
		self::assertStringContainsString( 'RuntimeException: Cache is cold. in ' . __FILE__ . ':' . $exception->getLine(), $log );
		self::assertStringContainsString( 'Stack trace:', $log );
	}

	public function test_a_previous_exception_is_logged_with_the_exception(): void {
		$exception = new \RuntimeException( 'Warm-up failed.', 0, new \LogicException( 'Cache is cold.' ) );

		new ErrorLogLogger( new PluginIdentity( __FILE__, 'acme', 'acme' ) )->error( 'Warm-up failed.', array( 'exception' => $exception ) );

		self::assertStringContainsString( 'LogicException: Cache is cold. in ' . __FILE__, $this->read_error_log() );
	}

	public function test_an_exception_context_value_that_is_not_a_throwable_is_ignored(): void {
		new ErrorLogLogger( new PluginIdentity( __FILE__, 'acme', 'acme' ) )->error( 'Warm-up failed.', array( 'exception' => 'Cache is cold.' ) );

		self::assertStringNotContainsString( 'Cache is cold.', $this->read_error_log() );
	}

	public function test_a_level_psr_3_does_not_define_is_rejected(): void {
		$this->expectException( PsrInvalidArgumentException::class );
		$this->expectExceptionMessage( "Log level 'verbose' is not a PSR-3 level." );

		new ErrorLogLogger( new PluginIdentity( __FILE__, 'acme', 'acme' ) )->log( 'verbose', 'Cache is cold.' );
	}
}
