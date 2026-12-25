<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\Core\Migration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger as PsrNullLogger;
use Tiparna\Framework\Core\Infrastructure\Scheduling\Scheduler;
use Tiparna\Framework\Core\Migration\MigrationRunner;

// WordPress caches the environment type while it loads, so these tests run apart, in a PHPUnit run started in a local environment.
#[CoversClass( MigrationRunner::class )]
#[Group( 'local-environment' )]
final class MigrationRunnerInLocalEnvironmentTest extends TestCase {
	use MigrationFixturesTrait;

	public function test_a_failing_step_releases_the_lock_and_is_rethrown_so_the_fixed_step_runs_next(): void {
		self::assertSame( 'local', wp_get_environment_type() );
		$failure = new \RuntimeException( 'Step failed locally.' );
		$fixed   = false;
		$steps   = array(
			static function () use ( $failure, &$fixed ): void {
				if ( ! $fixed ) {
					throw $failure;
				}
			},
		);

		$caught = null;
		try {
			$this->make_runner( $steps )->run();
		} catch ( \RuntimeException $exception ) {
			$caught = $exception;
		}

		self::assertSame( $failure, $caught, 'The failure was not rethrown.' );
		self::assertNull( $this->get_lock() );
		self::assertIsArray( get_option( "{$this->option}_error" ) );

		$fixed = true;
		$this->make_runner( $steps )->run();

		self::assertSame( 1, MigrationRunner::get_revision( $this->option ) );
		self::assertFalse( get_option( "{$this->option}_error" ) );
	}

	public function test_a_failure_after_its_lock_was_taken_over_leaves_the_new_lock(): void {
		$steps = array(
			function (): void {
				$hold = array(
					'owner' => 'acme-other',
					'time'  => \time(),
					'ttl'   => 600,
				);
				update_option( "{$this->option}_lock", $hold, false ); // Stands in for another run taking the lock over.
				throw new \RuntimeException( 'Failed after a takeover.' );
			},
		);

		$caught = null;
		try {
			$this->make_runner( $steps )->run();
		} catch ( \RuntimeException $exception ) {
			$caught = $exception;
		}

		self::assertNotNull( $caught );
		self::assertSame( 'acme-other', $this->get_lock()['owner'] ?? null );
	}

	protected function make_runner( array $steps ): MigrationRunner {
		return new MigrationRunner( $this->identity, $steps, new PsrNullLogger(), new Scheduler( $this->identity, new PsrNullLogger() ) );
	}
}
