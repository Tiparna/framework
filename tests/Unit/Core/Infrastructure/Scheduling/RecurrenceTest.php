<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Unit\Core\Infrastructure\Scheduling;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Core\Infrastructure\Scheduling\Recurrence;
use Tiparna\Framework\Core\Shared\Exception\InvalidArgumentException;

#[CoversClass( Recurrence::class )]
final class RecurrenceTest extends TestCase {
	public function test_from_interval_keeps_an_interval_of_a_minute_or_more(): void {
		self::assertSame( 60, Recurrence::from_interval( 60 )->interval );
	}

	public function test_from_interval_rejects_an_interval_under_a_minute(): void {
		$this->expectException( InvalidArgumentException::class );

		Recurrence::from_interval( 59 );
	}
}
