<?php declare( strict_types=1 );

namespace DeepWebSolutions\Framework\Tests\Integration\Core\Migration;

use DeepWebSolutions\Framework\Core\Migration\MigrationNotice;
use DeepWebSolutions\Framework\Core\Migration\MigrationRunner;
use DeepWebSolutions\Framework\Core\Scheduling\Scheduler;
use DeepWebSolutions\Framework\Tests\Integration\Support\CreatesUsersTrait;
use DeepWebSolutions\Framework\Tests\Integration\Support\IsolatesHooksTrait;
use DeepWebSolutions\Framework\Tests\Integration\Support\RecordingLogger;
use DeepWebSolutions\Framework\Tests\Integration\Support\RendersAdminScreensTrait;
use DeepWebSolutions\Framework\Tests\Integration\Support\ReportsActionSchedulerVersionsTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass( MigrationNotice::class )]
final class MigrationNoticeTest extends TestCase {
	use CreatesUsersTrait;
	use IsolatesHooksTrait;
	use MigrationFixturesTrait;
	use RendersAdminScreensTrait;
	use ReportsActionSchedulerVersionsTrait;

	protected const string ERROR_NOTICE = 'Acme Boot could not update its data, so features that need the update stay off. Error: ';

	protected const string PROGRESS_NOTICE = 'Acme Boot is updating its data in the background.';

	protected string $memory_limit;

	// The runner pauses near memory_limit, so batch counts must not depend on what the test process already holds.
	#[\Override]
	protected function setUp(): void {
		$this->memory_limit = (string) \ini_get( 'memory_limit' );
		\ini_set( 'memory_limit', '-1' );
	}

	#[\Override]
	protected function tearDown(): void {
		\ini_set( 'memory_limit', $this->memory_limit );
		wp_unschedule_hook( "$this->hook_root/migration/run" );
		unset( $_REQUEST['_wpnonce'], $_SERVER['HTTP_REFERER'] );
	}

	public function test_a_failure_shows_its_error_instead_of_the_progress_notice_and_only_to_plugin_activators(): void {
		$batches = new RecordedBatches(
			3,
			static function (): void {
				throw new \RuntimeException( 'The <batch> failed.' );
			}
		);
		$runner  = $this->make_runner( array( $batches ) );
		$runner->register_hooks();
		do_action( "$this->hook_root/migration/run" );

		$notices = $this->render_all_admin_notices( $this->make_user( 'acme-migrations-admin', 'administrator' ) );
		self::assertStringContainsString( self::ERROR_NOTICE . 'The &lt;batch&gt; failed.', $notices );
		self::assertStringNotContainsString( self::PROGRESS_NOTICE, $notices );

		self::assertStringNotContainsString( self::ERROR_NOTICE, $this->render_all_admin_notices( $this->make_user( 'acme-migrations-editor', 'editor' ) ) );
	}

	public function test_a_pending_batched_step_shows_plugin_activators_a_run_now_link(): void {
		$this->make_runner( array( static function (): void {}, new RecordedBatches( 3 ) ) )->register_hooks();
		update_option( $this->option, 1 );

		$notices = $this->render_all_admin_notices( $this->make_user( 'acme-migrations-admin', 'administrator' ) );
		self::assertStringContainsString( self::PROGRESS_NOTICE, $notices );
		self::assertSame( 1, \preg_match( '/<a href="([^"]+)">Run the update now<\/a>/', $notices, $link ) );
		\parse_str( (string) wp_parse_url( \html_entity_decode( $link[1] ), \PHP_URL_QUERY ), $query );
		self::assertSame( "$this->hook_root/migration/run_now", $query['action'] );
		self::assertSame( 1, wp_verify_nonce( $query['_wpnonce'], "$this->hook_root/migration/run_now" ) );

		self::assertStringNotContainsString( self::PROGRESS_NOTICE, $this->render_all_admin_notices( $this->make_user( 'acme-migrations-editor', 'editor' ) ) );
	}

	public function test_a_failed_batch_shows_its_error_with_a_run_now_link_that_completes_the_repaired_step(): void {
		$broken  = true;
		$batches = new RecordedBatches(
			2,
			static function () use ( &$broken ): void {
				if ( $broken ) {
					throw new \RuntimeException( 'The batch failed.' );
				}
			}
		);
		$this->make_runner( array( $batches ) )->register_hooks();
		do_action( "$this->hook_root/migration/run" );
		$this->age_lock();
		$broken = false;

		$notices = $this->render_all_admin_notices( $this->make_user( 'acme-migrations-admin', 'administrator' ) );
		self::assertStringContainsString( self::ERROR_NOTICE . 'The batch failed.', $notices );
		self::assertStringNotContainsString( self::PROGRESS_NOTICE, $notices );
		self::assertSame( 1, \preg_match( '/<a href="([^"]+)">Run the update now<\/a>/', $notices, $link ) );
		\parse_str( (string) wp_parse_url( \html_entity_decode( $link[1] ), \PHP_URL_QUERY ), $query );
		$_REQUEST['_wpnonce'] = $query['_wpnonce'];

		$this->post_run_now();

		self::assertSame( 2, $batches->processed );
		self::assertSame( 1, MigrationRunner::get_revision( $this->option ) );
		self::assertFalse( get_option( "{$this->option}_error" ) );
	}

	public static function invalid_error_rows(): array {
		$valid = array(
			'v'        => 1,
			'revision' => 0,
			'message'  => 'Broken.',
			'since'    => 1800000000,
			'at'       => 1800000000,
		);

		return array(
			'later-version'     => array( array( 'v' => 2 ) + $valid ),
			'missing-version'   => array( \array_diff_key( $valid, array( 'v' => true ) ) ),
			'missing-revision'  => array( \array_diff_key( $valid, array( 'revision' => true ) ) ),
			'negative-revision' => array( array( 'revision' => -1 ) + $valid ),
			'string-revision'   => array( array( 'revision' => '0' ) + $valid ),
			'missing-message'   => array( \array_diff_key( $valid, array( 'message' => true ) ) ),
			'numeric-message'   => array( array( 'message' => 5 ) + $valid ),
			'string-since'      => array( array( 'since' => '1800000000' ) + $valid ),
			'missing-at'        => array( \array_diff_key( $valid, array( 'at' => true ) ) ),
			'not-an-array'      => array( 'Broken.' ),
		);
	}

	#[DataProvider( 'invalid_error_rows' )]
	public function test_an_invalid_error_row_shows_no_error_notice( mixed $row ): void {
		$this->make_runner( array( new RecordedBatches( 3 ) ) )->register_hooks();
		update_option( "{$this->option}_error", $row, false );

		$notices = $this->render_all_admin_notices( $this->make_user( 'acme-migrations-admin', 'administrator' ) );

		self::assertStringNotContainsString( self::ERROR_NOTICE, $notices );
		self::assertStringContainsString( self::PROGRESS_NOTICE, $notices );
	}

	public function test_a_pending_plain_step_shows_no_progress_notice(): void {
		$this->make_runner( array( static function (): void {} ) )->register_hooks();

		self::assertStringNotContainsString( self::PROGRESS_NOTICE, $this->render_all_admin_notices( $this->make_user( 'acme-migrations-admin', 'administrator' ) ) );
	}

	public function test_no_notice_shows_once_every_step_has_run(): void {
		$this->make_runner( array( static function (): void {}, new RecordedBatches( 3 ) ) )->register_hooks();
		update_option( $this->option, 2 );
		update_option(
			"{$this->option}_error",
			array(
				'v'        => 1,
				'revision' => 1,
				'message'  => 'A stale failure.',
				'since'    => 1800000000,
				'at'       => 1800000000,
			),
			false
		);

		$notices = $this->render_all_admin_notices( $this->make_user( 'acme-migrations-admin', 'administrator' ) );

		self::assertStringNotContainsString( self::ERROR_NOTICE, $notices );
		self::assertStringNotContainsString( self::PROGRESS_NOTICE, $notices );
	}

	public static function referers(): array {
		return array(
			'admin-page' => array( 'plugins.php', 'plugins.php' ),
			'other-host' => array( 'https://example.org/wp-admin/', '' ),
		);
	}

	#[DataProvider( 'referers' )]
	public function test_run_now_runs_the_runner_hook_and_returns_to_a_local_referring_page( string $referer, string $destination ): void {
		$batches = new RecordedBatches( 3 );
		$this->make_runner( array( $batches ) )->register_hooks();
		wp_set_current_user( $this->make_user( 'acme-migrations-admin', 'administrator' ) );
		$_REQUEST['_wpnonce']    = wp_create_nonce( "$this->hook_root/migration/run_now" );
		$_SERVER['HTTP_REFERER'] = \str_starts_with( $referer, 'https://' ) ? $referer : admin_url( $referer );

		self::assertSame( admin_url( $destination ), $this->post_run_now() );
		self::assertSame( 3, $batches->processed );
		self::assertSame( 1, MigrationRunner::get_revision( $this->option ) );
	}

	public static function refused_run_now_requests(): array {
		return array(
			'invalid-nonce'                    => array( 'administrator', false ),
			'user-who-cannot-activate-plugins' => array( 'editor', true ),
		);
	}

	#[DataProvider( 'refused_run_now_requests' )]
	public function test_run_now_refuses_an_invalid_nonce_and_users_who_cannot_activate_plugins( string $role, bool $valid_nonce ): void {
		$batches = new RecordedBatches( 3 );
		$this->make_runner( array( $batches ) )->register_hooks();
		wp_set_current_user( $this->make_user( "acme-migrations-$role", $role ) );
		$_REQUEST['_wpnonce'] = $valid_nonce ? wp_create_nonce( "$this->hook_root/migration/run_now" ) : 'invalid';

		self::assertSame( 'died', $this->post_run_now() );
		self::assertSame( 0, $batches->processed );
	}

	// Action Scheduler below its floor leaves the runner's continuations to WP-Cron.
	protected function make_runner( array $steps ): MigrationRunner {
		$this->report_action_scheduler_versions( array( '3.9.0' ) );

		return new MigrationRunner( $this->identity, $steps, new RecordingLogger(), new Scheduler( $this->identity ) );
	}

	// The handler exits after redirecting, so the redirect and wp_die() throw to return here first.
	protected function post_run_now(): string {
		add_filter(
			'wp_redirect',
			static function ( string $location ): never {
				throw new \OutOfBoundsException( $location );
			}
		);
		add_filter(
			'wp_die_handler',
			static fn (): \Closure => static function (): never {
				throw new \OverflowException( 'died' );
			}
		);

		try {
			do_action( "admin_post_$this->hook_root/migration/run_now" );
		} catch ( \OutOfBoundsException | \OverflowException $stop ) {
			return $stop->getMessage();
		}

		return 'returned';
	}
}
