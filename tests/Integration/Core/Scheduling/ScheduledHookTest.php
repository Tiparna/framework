<?php declare( strict_types=1 );

namespace DeepWebSolutions\Framework\Tests\Integration\Core\Scheduling;

use DeepWebSolutions\Framework\Core\Scheduling\ScheduledHook;
use DeepWebSolutions\Framework\Shared\Exception\InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass( ScheduledHook::class )]
final class ScheduledHookTest extends TestCase {
	public static function valid_identities(): array {
		return array(
			'no-arguments'       => array( 'acme_sweep', array() ),
			'191-byte-hook'      => array( \str_repeat( 'a', 191 ), array() ),
			'every-scalar-kind'  => array( 'acme_sweep', array( 1, 'one', true, null ) ),
			'invalid-utf-8'      => array( 'acme_sweep', array( "a\xB1b" ) ),
			'8000-bytes-of-json' => array( 'acme_sweep', array( \str_repeat( 'a', 7996 ) ) ),
		);
	}

	#[DataProvider( 'valid_identities' )]
	public function test_a_valid_identity_keeps_its_hook_and_arguments( string $hook, array $args ): void {
		$scheduled_hook = new ScheduledHook( $hook, $args );

		self::assertSame( $hook, $scheduled_hook->hook );
		self::assertSame( $args, $scheduled_hook->args );
	}

	public static function invalid_identities(): array {
		return array(
			'empty-hook'          => array( '', array(), "is not 1 to 191 bytes without whitespace, other than '0'." ),
			'zero-hook'           => array( '0', array(), "is not 1 to 191 bytes without whitespace, other than '0'." ),
			'192-byte-hook'       => array( \str_repeat( 'a', 192 ), array(), "is not 1 to 191 bytes without whitespace, other than '0'." ),
			'hook-with-a-space'   => array( 'acme sweep', array(), "is not 1 to 191 bytes without whitespace, other than '0'." ),
			'hook-with-a-newline' => array( "acme_sweep\n", array(), "is not 1 to 191 bytes without whitespace, other than '0'." ),
			'non-list'            => array( 'acme_sweep', array( 'order' => 1 ), 'are not a list of integers, strings, booleans and nulls.' ),
			'nested-array'        => array( 'acme_sweep', array( array( 1 ) ), 'are not a list of integers, strings, booleans and nulls.' ),
			'object'              => array( 'acme_sweep', array( new \stdClass() ), 'are not a list of integers, strings, booleans and nulls.' ),
			'float'               => array( 'acme_sweep', array( 1.5 ), 'are not a list of integers, strings, booleans and nulls.' ),
		);
	}

	#[DataProvider( 'invalid_identities' )]
	public function test_an_invalid_identity_is_rejected( string $hook, array $args, string $message ): void {
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( $message );

		new ScheduledHook( $hook, $args );
	}

	public function test_arguments_of_the_wrong_type_are_reported_before_an_invalid_hook(): void {
		$this->expectExceptionMessage( 'are not a list of integers, strings, booleans and nulls' );

		new ScheduledHook( '', array( 1.5 ) );
	}

	public function test_arguments_over_8000_bytes_of_json_are_rejected(): void {
		$this->expectException( InvalidArgumentException::class );

		new ScheduledHook( 'acme_sweep', array( \str_repeat( 'a', 7997 ) ) );
	}
}
