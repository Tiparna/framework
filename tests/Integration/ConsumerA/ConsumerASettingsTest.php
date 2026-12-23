<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\ConsumerA;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Tests\Integration\Support\CreatesUsersTrait;
use Tiparna\Framework\Tests\Integration\Support\InstallsConsumersTrait;

#[CoversNothing]
final class ConsumerASettingsTest extends TestCase {
	use CreatesUsersTrait;
	use InstallsConsumersTrait;

	// The settings each seeding step adds, in the order Migrations::get_steps() lists the steps, to which a release that adds settings appends its own list.
	protected const array SEEDED_SETTINGS = array(
		array( 'acme_ca_delete_data', 'acme_ca_reports' ),
	);

	public static function stored_reports_settings(): array {
		return array(
			'switched-on' => array( 'yes', true ),
			'never-saved' => array( null, false ),
		);
	}

	public function test_the_first_request_stores_each_default_in_an_autoloaded_row_of_its_own(): void {
		global $wpdb;

		$plugin = $this->install_consumer( 'consumer-a', 'acme-consumer-a' );
		$this->consumer_request( 'GET', 'index.php', $this->create_user( 'acme_ca_admin', 'administrator' ), array( 'activate' => $plugin ) );
		wp_cache_flush_runtime();

		$autoload = $wpdb->get_results( $wpdb->prepare( 'SELECT option_name, autoload FROM %i WHERE option_name IN ( %s, %s ) ORDER BY option_name', $wpdb->options, 'acme_ca_delete_data', 'acme_ca_reports' ), \ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reads the rows' autoload flags.
		self::assertSame( 'no', get_option( 'acme_ca_delete_data' ) );
		self::assertSame( 'no', get_option( 'acme_ca_reports' ) );
		self::assertSame( array( 'acme_ca_delete_data', 'acme_ca_reports' ), \array_column( $autoload, 'option_name' ) );
		self::assertSame( array(), \array_diff( \array_column( $autoload, 'autoload' ), wp_autoload_values_to_autoload() ) );
		self::assertFalse( get_option( 'acme_ca_settings' ) );
	}

	public function test_seeding_leaves_a_stored_setting_as_it_is(): void {
		update_option( 'acme_ca_delete_data', 'yes' );
		$plugin = $this->install_consumer( 'consumer-a', 'acme-consumer-a' );
		$this->consumer_request( 'GET', 'index.php', $this->create_user( 'acme_ca_admin', 'administrator' ), array( 'activate' => $plugin ) );
		wp_cache_flush_runtime();

		self::assertSame( 'yes', get_option( 'acme_ca_delete_data' ) );
		self::assertSame( 'no', get_option( 'acme_ca_reports' ) );
	}

	#[DataProvider( 'stored_reports_settings' )]
	public function test_the_reports_decision_answers_as_the_reports_gate_does( ?string $stored, bool $available ): void {
		if ( ! \is_null( $stored ) ) {
			update_option( 'acme_ca_reports', $stored );
		}

		$plugin  = $this->install_consumer( 'consumer-a', 'acme-consumer-a' );
		$request = $this->consumer_request( 'GET', 'index.php', $this->create_user( 'acme_ca_admin', 'administrator' ), array( 'activate' => $plugin ) );

		self::assertSame( $available, $request['records']['reports_available'] );
		self::assertSame( $available, $request['records']['reports_page_class'] );
	}

	public function test_the_reports_decision_answers_no_while_the_plugin_has_not_booted(): void {
		update_option( 'acme_ca_reports', 'yes' );
		$plugin  = $this->install_consumer( 'consumer-a', 'acme-consumer-a' );
		$request = $this->consumer_request(
			'GET',
			'index.php',
			$this->create_user( 'acme_ca_admin', 'administrator' ),
			array(
				'activate'  => $plugin,
				'constants' => array( 'ACME_CA_FAULT' => 'register' ),
			)
		);

		self::assertSame( 'failed', $request['records']['consumer_a']['status'] );
		self::assertFalse( $request['records']['reports_available'] );
	}

	#[RunInSeparateProcess]
	public function test_every_setting_belongs_to_a_seeding_step(): void {
		require_once self::FIXTURES . '/consumer-a/vendor/autoload.php';

		$seeding = \array_filter( \call_user_func( array( 'Acme\\ConsumerA\\Migrations', 'get_steps' ) ), static fn ( mixed $step ): bool => $step instanceof \Closure && 'add_settings' === new \ReflectionFunction( $step )->getName() );

		self::assertCount( \count( self::SEEDED_SETTINGS ), $seeding, 'Each seeding step needs its list in SEEDED_SETTINGS.' );
		self::assertEqualsCanonicalizing( \array_keys( \constant( 'Acme\\ConsumerA\\Options::DEFAULTS' ) ), \array_merge( ...self::SEEDED_SETTINGS ), "Options::DEFAULTS' keys changed: append self::add_settings( ... ) to Migrations::get_steps() and the new names to SEEDED_SETTINGS." );
	}
}
