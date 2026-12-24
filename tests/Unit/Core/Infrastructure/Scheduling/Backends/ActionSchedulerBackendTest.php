<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Unit\Core\Infrastructure\Scheduling\Backends;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Core\Infrastructure\Scheduling\Backends\ActionSchedulerBackend;
use Tiparna\Framework\Core\Infrastructure\Scheduling\Backends\BackendState;

#[CoversClass( ActionSchedulerBackend::class )]
final class ActionSchedulerBackendTest extends TestCase {
	public function test_action_scheduler_is_absent_when_its_functions_are_not_loaded(): void {
		self::assertSame( BackendState::Absent, new ActionSchedulerBackend( 'acme' )->get_state() );
	}
}
