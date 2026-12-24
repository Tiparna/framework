<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\Settings;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Core\Shared\Exception\InvalidArgumentException;
use Tiparna\Framework\Settings\Forms;
use Tiparna\Framework\Tests\Integration\Support\ProvidesHelperIdsTrait;

#[CoversClass( Forms::class )]
final class FormsCheckHelperIdTest extends TestCase {
	use ProvidesHelperIdsTrait;

	#[DataProvider( 'invalid_helper_ids' )]
	public function test_an_invalid_id_is_rejected_by_name( string $id ): void {
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( "Helper id '$id' is not a lowercase letter, after an optional underscore, followed by lowercase letters, digits, underscores and hyphens." );

		Forms::check_helper_id( $id );
	}

	#[DataProvider( 'v1_helper_ids' )]
	public function test_every_v1_key_is_a_valid_id( string $id ): void {
		$this->expectNotToPerformAssertions();

		Forms::check_helper_id( $id );
	}
}
