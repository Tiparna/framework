<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\Core\Infrastructure\Logging;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\InvalidArgumentException as PsrInvalidArgumentException;
use Psr\Log\LogLevel as PsrLogLevel;
use Tiparna\Framework\Core\Infrastructure\Logging\GuardedLogger;
use Tiparna\Framework\Core\PluginIdentity;
use Tiparna\Framework\Tests\Integration\Support\RecordingLogger;
use Tiparna\Framework\Tests\Integration\Support\ThrowingLogger;
use Tiparna\Framework\Tests\Support\CapturesErrorLogTrait;

#[CoversClass( GuardedLogger::class )]
final class GuardedLoggerTest extends TestCase {
	use CapturesErrorLogTrait;

	#[\Override]
	protected function setUp(): void {
		$this->redirect_error_log();
	}

	public function test_a_record_passes_to_the_wrapped_logger_unchanged_and_skips_the_error_log(): void {
		$inner = new RecordingLogger();

		new GuardedLogger( new PluginIdentity( __FILE__, 'acme', 'acme' ), $inner )->log( PsrLogLevel::INFO, 'Cache {name} is cold.', array( 'name' => 'acme' ) );

		self::assertSame( array( array( PsrLogLevel::INFO, 'Cache {name} is cold.', array( 'name' => 'acme' ) ) ), $inner->records );
		self::assertSame( '', $this->read_error_log() );
	}

	public function test_a_record_whose_logger_throws_reaches_the_error_log_raw_with_its_context_as_json_and_the_logging_failure(): void {
		$exception   = new \RuntimeException( 'Cache is cold.' );
		$failure     = new \UnexpectedValueException( 'The log is not writable.' );
		$unencodable = new class() implements \JsonSerializable {
			#[\Override]
			public function jsonSerialize(): mixed {
				throw new \LogicException( 'Not encodable.' );
			}
		};

		new GuardedLogger( new PluginIdentity( __FILE__, 'acme', 'acme' ), new ThrowingLogger( $failure ) )->error(
			'Warm-up of {name} failed.',
			array(
				'name'      => 'acme',
				'gateway'   => $unencodable,
				'exception' => $exception,
			)
		);

		$log = $this->read_error_log();
		self::assertStringContainsString( '[acme.error] Warm-up of {name} failed. {"name":"acme","gateway":"JsonSerializable@anonymous"}' . "\n" . 'RuntimeException: Cache is cold. in ' . __FILE__ . ':' . $exception->getLine(), $log );
		self::assertStringContainsString( 'The logger failed: UnexpectedValueException: The log is not writable. in ' . __FILE__ . ':' . $failure->getLine(), $log );
	}

	public function test_a_level_psr_3_does_not_define_throws_before_the_wrapped_logger_is_called(): void {
		$inner = new RecordingLogger();

		try {
			new GuardedLogger( new PluginIdentity( __FILE__, 'acme', 'acme' ), $inner )->log( 'verbose', 'Cache is cold.' );
			self::fail( 'The level was accepted.' );
		} catch ( PsrInvalidArgumentException $exception ) {
			self::assertSame( "Log level 'verbose' is not a PSR-3 level.", $exception->getMessage() );
		}

		self::assertSame( array(), $inner->records );
		self::assertSame( '', $this->read_error_log() );
	}
}
