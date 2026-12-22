<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\Core;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger as PsrNullLogger;
use Tiparna\Framework\Core\PluginBoot;
use Tiparna\Framework\Tests\Integration\Support\IsolatesStorageTrait;

// WordPress caches the environment type while it loads, so these tests run apart, in a PHPUnit run started in a local environment.
#[CoversClass( PluginBoot::class )]
#[Group( 'local-environment' )]
final class PluginBootInLocalEnvironmentTest extends TestCase {
	use IsolatesStorageTrait;

	protected array $fired = array();

	protected array $failures = array();

	#[\Override]
	protected function setUp(): void {
		add_action(
			"$this->hook_root/boot/succeeded",
			function (): void {
				$this->fired[] = 'succeeded';
			},
			10,
			0
		);
		add_action(
			"$this->hook_root/boot/failed",
			function ( \Throwable $failure ): void {
				$this->fired[]    = 'failed';
				$this->failures[] = $failure;
			}
		);
	}

	public function test_a_failing_composition_is_rethrown_after_the_failure_action(): void {
		self::assertSame( 'local', wp_get_environment_type() );
		$failure = new \RuntimeException( 'composition failed' );
		$boot    = new PluginBoot( $this->identity, new PsrNullLogger() );

		$caught = null;
		try {
			$boot->run( static fn (): bool => throw $failure );
		} catch ( \RuntimeException $exception ) {
			$caught = $exception;
		}

		self::assertSame( $failure, $caught, 'The failure was not rethrown.' );
		self::assertSame( 'failed', $boot->status );
		self::assertSame( array( 'failed' ), $this->fired );
		self::assertSame( array( $failure ), $this->failures );
	}
}
