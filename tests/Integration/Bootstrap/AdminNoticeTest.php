<?php declare( strict_types=1 );

namespace DeepWebSolutions\Framework\Tests\Integration\Bootstrap;

use DeepWebSolutions\Framework\Bootstrap\AdminNotice;
use DeepWebSolutions\Framework\Tests\Integration\Support\CreatesUsersTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass( AdminNotice::class )]
final class AdminNoticeTest extends TestCase {
	use CreatesUsersTrait;

	#[\Override]
	public static function setUpBeforeClass(): void {
		require_once \dirname( __DIR__, 3 ) . '/packages/bootstrap/load.php';
	}

	public function test_an_error_prints_its_message_without_a_paragraph_wrap(): void {
		$message = '<p>Acme Notice needs <strong>PHP 99</strong>.</p>';
		$notice  = wp_get_admin_notice(
			$message,
			array(
				'type'           => 'error',
				'paragraph_wrap' => false,
			)
		);

		self::assertSame( wp_kses_post( $notice ), $this->print_notice_as( 'administrator', new \WP_Error( 'acme', $message ) ) );
	}

	public function test_an_error_keeps_the_arguments_it_is_given(): void {
		$args = array(
			'type'           => 'warning',
			'paragraph_wrap' => true,
		);

		self::assertSame( wp_kses_post( wp_get_admin_notice( 'Acme Notice needs PHP 99.', $args ) ), $this->print_notice_as( 'administrator', new \WP_Error( 'acme', 'Acme Notice needs PHP 99.' ), $args ) );
	}

	public static function unprintable_messages(): array {
		return array(
			'null'    => array( null ),
			'integer' => array( 7 ),
		);
	}

	#[DataProvider( 'unprintable_messages' )]
	public function test_a_message_that_is_neither_a_string_nor_an_error_prints_nothing( mixed $message ): void {
		self::assertSame( '', $this->print_notice_as( 'administrator', $message ) );
	}

	protected function print_notice_as( string $role, mixed ...$arguments ): string {
		wp_set_current_user( $this->make_user( "acme_notice_$role", $role ) );

		\ob_start();
		AdminNotice::print( ...$arguments );

		return (string) \ob_get_clean();
	}
}
