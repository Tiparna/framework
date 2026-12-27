<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Unit\Core\Shared\Result;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Core\Shared\Error\ErrorInterface;
use Tiparna\Framework\Core\Shared\Result\AbstractResult;
use Tiparna\Framework\Core\Shared\Result\Failure;
use Tiparna\Framework\Core\Shared\Result\Success;

enum Reason implements ErrorInterface {
	case Expired;
}

#[CoversClass( AbstractResult::class )]
#[CoversClass( Failure::class )]
#[CoversClass( Success::class )]
final class ResultTest extends TestCase {
	public static function outcomes(): array {
		return array(
			'success' => array( Success::from( 5 ), 'success', 5 ),
			'failure' => array( Failure::from( Reason::Expired ), 'failure', Reason::Expired ),
		);
	}

	#[DataProvider( 'outcomes' )]
	public function test_match_calls_only_the_callback_of_its_outcome( AbstractResult $result, string $outcome, mixed $payload ): void {
		$calls = array();

		$returned = $result->match(
			static function ( mixed $value ) use ( &$calls ): string {
				$calls[] = array( 'success', $value );
				return 'success';
			},
			static function ( mixed $error ) use ( &$calls ): string {
				$calls[] = array( 'failure', $error );
				return 'failure';
			}
		);

		self::assertSame( $outcome, $returned );
		self::assertSame( array( array( $outcome, $payload ) ), $calls );
	}

	public static function results(): array {
		return \array_map( static fn ( array $outcome ): array => \array_slice( $outcome, 0, 2 ), self::outcomes() );
	}

	#[DataProvider( 'results' )]
	public function test_the_predicates_agree_with_the_outcome( AbstractResult $result, string $outcome ): void {
		self::assertSame( 'success' === $outcome, $result->is_success() );
		self::assertSame( 'failure' === $outcome, $result->is_failure() );
	}
}
