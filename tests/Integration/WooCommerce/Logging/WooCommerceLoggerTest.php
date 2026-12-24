<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\WooCommerce\Logging;

use Automattic\WooCommerce\Internal\Admin\Logging\LogHandlerFileV2;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\InvalidArgumentException as PsrInvalidArgumentException;
use Psr\Log\LogLevel as PsrLogLevel;
use Tiparna\Framework\Core\PluginIdentity;
use Tiparna\Framework\Tests\Integration\Support\IsolatesHooksTrait;
use Tiparna\Framework\Tests\Integration\Support\ProvidesLogMessagesTrait;
use Tiparna\Framework\Tests\Support\CapturesErrorLogTrait;
use Tiparna\Framework\WooCommerce\Logging\WooCommerceLogger;

#[CoversClass( WooCommerceLogger::class )]
final class WooCommerceLoggerTest extends TestCase {
	use CapturesErrorLogTrait;
	use IsolatesHooksTrait;
	use ProvidesLogMessagesTrait;

	protected \WC_Log_Handler_Interface $handler;

	#[\Override]
	protected function setUp(): void {
		$this->redirect_error_log();
		$this->handler = new class() implements \WC_Log_Handler_Interface {
			public array $records = array();

			#[\Override]
			public function handle( $timestamp, $level, $message, $context ) {
				$this->records[] = array( $level, $message, $context );
				return true;
			}
		};
		add_filter( 'woocommerce_register_log_handlers', fn (): array => array( $this->handler ) );
	}

	#[\Override]
	protected function tearDown(): void {
		delete_option( 'woocommerce_logs_logging_enabled' );
		delete_option( 'woocommerce_logs_level_threshold' );
	}

	public static function dropping_settings(): array {
		return array(
			'logging-off'       => array( 'woocommerce_logs_logging_enabled', 'no' ),
			'threshold-above'   => array( 'woocommerce_logs_level_threshold', PsrLogLevel::CRITICAL ),
			'threshold-at-it'   => array( 'woocommerce_logs_level_threshold', PsrLogLevel::ERROR, false ),
			'threshold-in-caps' => array( 'woocommerce_logs_level_threshold', 'CRITICAL' ),
			'logging-on-by-yes' => array( 'woocommerce_logs_logging_enabled', 'yes', false ),
		);
	}

	#[DataProvider( 'levels' )]
	public function test_every_level_reaches_woocommerces_log_under_wp_debug( string $level ): void {
		self::assertTrue( WP_DEBUG );

		$this->logger()->log( $level, 'Cache {name} is cold.', array( 'name' => 'acme' ) );

		self::assertSame( array( array( $level, 'Cache acme is cold.' ) ), $this->messages() );
	}

	#[DataProvider( 'thresholds' )]
	public function test_a_threshold_replaces_the_wp_debug_default( string $threshold, array $logged ): void {
		$logger = $this->logger( $threshold );

		foreach ( \array_keys( self::levels() ) as $level ) {
			$logger->log( $level, 'Cache is cold.' );
		}

		self::assertSame( $logged, \array_column( $this->messages(), 0 ) );
	}

	public function test_a_threshold_psr_3_does_not_define_is_rejected(): void {
		$this->expectException( PsrInvalidArgumentException::class );
		$this->expectExceptionMessage( "Log level 'verbose' is not a PSR-3 level." );

		new WooCommerceLogger( new PluginIdentity( __FILE__, 'acme', 'acme' ), 'verbose' );
	}

	public function test_a_level_psr_3_does_not_define_is_rejected(): void {
		$this->expectException( PsrInvalidArgumentException::class );
		$this->expectExceptionMessage( "Log level 'verbose' is not a PSR-3 level." );

		$this->logger()->log( 'verbose', 'Cache is cold.' );
	}

	public function test_every_record_carries_the_plugins_slug_as_its_source_even_when_the_context_names_its_own(): void {
		$this->logger( null, 'tiparna-x' )->error( 'Cache is cold.', array( 'source' => 'other' ) );

		self::assertSame( 'tiparna-x', $this->handler->records[0][2]['source'] );
	}

	#[DataProvider( 'log_messages' )]
	public function test_a_record_interpolates_only_printable_context_values( string $message, array $context, string $expected ): void {
		$this->logger()->error( $message, $context );

		self::assertSame( array( array( PsrLogLevel::ERROR, $expected ) ), $this->messages() );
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

		$this->logger()->error(
			'Hello {name}.',
			array(
				'name'   => 'world',
				'unused' => $unused,
			)
		);

		self::assertSame( array( array( PsrLogLevel::ERROR, 'Hello world.' ) ), $this->messages() );
		self::assertSame( 0, $unused->casts );
	}

	public function test_an_exception_in_the_context_reaches_woocommerce_as_a_string_with_its_class_location_and_trace(): void {
		$exception = new \RuntimeException( 'Cache is cold.' );

		$this->logger()->error(
			'Warm-up failed.',
			array(
				'exception' => $exception,
				'amount'    => \NAN,
			)
		);

		$logged = $this->handler->records[0][2]['exception'];
		self::assertIsString( $logged );
		self::assertStringContainsString( 'RuntimeException: Cache is cold. in ' . __FILE__ . ':' . $exception->getLine(), $logged );
		self::assertStringContainsString( 'Stack trace:', $logged );
		self::assertSame( 'float', $this->handler->records[0][2]['amount'] );
	}

	public function test_an_exception_context_value_that_is_not_a_throwable_reaches_woocommerce_unchanged_and_the_error_log_without_a_trace(): void {
		$this->logger()->error( 'Warm-up failed.', array( 'exception' => null ) );
		update_option( 'woocommerce_logs_logging_enabled', 'no' );
		$this->logger()->error( 'Warm-up failed again.', array( 'exception' => 'Cache is cold.' ) );

		self::assertSame( array( 'exception' => null ), \array_intersect_key( $this->handler->records[0][2], array( 'exception' => true ) ) );
		self::assertStringEndsWith( '[acme.error] Warm-up failed again.' . \PHP_EOL, $this->read_error_log() );
	}

	public function test_a_context_value_that_cannot_be_encoded_reaches_woocommerces_file_format_as_its_type(): void {
		$this->handler = new class() extends LogHandlerFileV2 {
			public array $entries = array();

			#[\Override]
			public function handle( $timestamp, $level, $message, $context ) {
				$this->entries[] = self::format_entry( $timestamp, $level, $message, $context );
				return true;
			}
		};
		$unencodable   = new class() implements \JsonSerializable {
			#[\Override]
			public function jsonSerialize(): mixed {
				throw new \LogicException( 'Not encodable.' );
			}
		};

		$this->logger()->error(
			'Payment failed.',
			array(
				'order'   => 42,
				'gateway' => $unencodable,
				'amount'  => \NAN,
			)
		);

		self::assertCount( 1, $this->handler->entries );
		self::assertStringEndsWith( 'ERROR Payment failed. CONTEXT: {"order":42,"gateway":"JsonSerializable@anonymous","amount":"float"}', $this->handler->entries[0] );
	}

	#[DataProvider( 'dropping_settings' )]
	public function test_an_error_reaches_the_error_log_exactly_when_woocommerce_drops_it( string $option, string $value, bool $dropped = true ): void {
		update_option( $option, $value );
		$exception = new \RuntimeException( 'Gateway timed out.' );

		$this->logger()->error(
			'Payment {id} failed.',
			array(
				'id'        => 7,
				'exception' => $exception,
			)
		);

		$log = $this->read_error_log();
		if ( $dropped ) {
			self::assertStringContainsString( '[acme.error] Payment 7 failed.' . \PHP_EOL . 'RuntimeException: Gateway timed out. in ' . __FILE__, $log );
		} else {
			self::assertStringNotContainsString( 'Payment 7 failed.', $log );
		}
	}

	public function test_a_record_whose_log_handler_throws_reaches_the_error_log_with_the_failure(): void {
		$this->handler = new class() implements \WC_Log_Handler_Interface {
			#[\Override]
			public function handle( $timestamp, $level, $message, $context ) {
				throw new \UnexpectedValueException( 'The log is not writable.' );
			}
		};

		$this->logger()->warning( 'Cache {name} is cold.', array( 'name' => 'acme' ) );

		self::assertStringContainsString( '[acme.warning] Cache acme is cold.' . "\n" . 'The logger failed: UnexpectedValueException: The log is not writable. in ' . __FILE__, $this->read_error_log() );
	}

	public function test_a_record_below_error_never_reaches_the_error_log(): void {
		update_option( 'woocommerce_logs_logging_enabled', 'no' );

		$this->logger()->warning( 'Cache is cold.' );

		self::assertStringNotContainsString( 'Cache is cold.', $this->read_error_log() );
	}

	protected function logger( ?string $threshold = null, string $source = 'acme' ): WooCommerceLogger {
		return new WooCommerceLogger( new PluginIdentity( __FILE__, $source, 'acme' ), $threshold );
	}

	protected function messages(): array {
		return \array_map( static fn ( array $record ): array => array( $record[0], $record[1] ), $this->handler->records );
	}
}
