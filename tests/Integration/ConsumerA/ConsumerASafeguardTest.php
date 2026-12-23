<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\ConsumerA;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Tests\Integration\Support\CreatesUsersTrait;
use Tiparna\Framework\Tests\Integration\Support\InstallsConsumersTrait;

#[CoversNothing]
final class ConsumerASafeguardTest extends TestCase {
	use CreatesUsersTrait;
	use InstallsConsumersTrait;

	public static function relaxations(): array {
		return array(
			'none'         => array( array(), 'do_not_allow' ),
			'null'         => array( array( 'relaxation' => null ), 'do_not_allow' ),
			'zero'         => array( array( 'relaxation' => 0 ), 'do_not_allow' ),
			'empty-string' => array( array( 'relaxation' => '' ), 'do_not_allow' ),
			'false'        => array( array( 'relaxation' => false ), 'manage_woocommerce' ),
		);
	}

	#[DataProvider( 'relaxations' )]
	public function test_only_an_explicit_false_relaxes_the_safeguard_and_only_after_the_plugin_booted( array $spec, string $cap ): void {
		$plugin  = $this->install_consumer( 'consumer-a', 'acme-consumer-a' );
		$request = $this->consumer_request( 'GET', 'index.php', $this->create_user( 'acme_ca_admin', 'administrator' ), array( 'activate' => $plugin ) + $spec );

		self::assertSame( 'succeeded', $request['records']['consumer_a']['status'] );
		self::assertSame( array( 'do_not_allow' ), $request['records']['export_caps_before_boot'] );
		self::assertSame( array( $cap ), $request['records']['export_caps'] );
	}

	public function test_a_relaxation_scoped_to_an_operation_that_throws_is_removed_and_the_safeguard_restricts_again(): void {
		$plugin  = $this->install_consumer( 'consumer-a', 'acme-consumer-a' );
		$request = $this->consumer_request(
			'GET',
			'index.php',
			$this->create_user( 'acme_ca_admin', 'administrator' ),
			array(
				'activate'      => $plugin,
				'export_throws' => true,
			)
		);

		self::assertSame( 'The order query failed.', $request['records']['export_error'] );
		self::assertSame( array( 'do_not_allow' ), $request['records']['export_caps_after_throw'] );
	}
}
