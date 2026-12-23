<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\Settings;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Settings\Forms;

#[CoversClass( Forms::class )]
final class FormsIsCheckedTest extends TestCase {
	public static function values(): array {
		return array(
			'yes'          => array( 'yes', true ),
			'one'          => array( '1', true ),
			'true'         => array( true, true ),
			'no'           => array( 'no', false ),
			'empty'        => array( '', false ),
			'false'        => array( false, false ),
			'null'         => array( null, false ),
			'other-string' => array( 'maybe', false ),
			'array'        => array( array( 'yes' ), false ),
		);
	}

	#[DataProvider( 'values' )]
	public function test_a_checkbox_is_checked_for_yes_one_and_true_alone( mixed $value, bool $checked ): void {
		self::assertSame( $checked, Forms::is_checked( $value ) );
	}
}
