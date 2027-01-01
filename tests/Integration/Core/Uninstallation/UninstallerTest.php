<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\Core\Uninstallation;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Core\AdminNotice\Notice;
use Tiparna\Framework\Core\AdminNotice\NoticeScope;
use Tiparna\Framework\Core\AdminNotice\NoticeStore;
use Tiparna\Framework\Core\Shared\Exception\RuntimeException;
use Tiparna\Framework\Core\Uninstallation\Uninstaller;
use Tiparna\Framework\Tests\Integration\Support\CreatesUsersTrait;
use Tiparna\Framework\Tests\Integration\Support\InterceptsQueriesTrait;
use Tiparna\Framework\Tests\Integration\Support\IsolatesHooksTrait;
use Tiparna\Framework\Tests\Support\CapturesErrorLogTrait;

#[CoversClass( Uninstaller::class )]
final class UninstallerTest extends TestCase {
	use CapturesErrorLogTrait;
	use CreatesUsersTrait;
	use InterceptsQueriesTrait;
	use IsolatesHooksTrait;
	use UninstallFixturesTrait;

	public static function retaining_consents(): array {
		return array(
			'no-consent-argument'      => array( static fn ( string $prefix ): array => array() ),
			'option-missing'           => array( static fn ( string $prefix ): array => array( 'consent' => array( 'option' => "{$prefix}_remove_data" ) ) ),
			'option-no'                => array( self::stored_consent( 'no' ) ),
			'option-one'               => array( self::stored_consent( '1' ) ),
			'option-uppercase-yes'     => array( self::stored_consent( 'YES' ) ),
			'option-true'              => array( self::stored_consent( true ) ),
			'option-array-holding-yes' => array( self::stored_consent( array( 'remove_data' => 'yes' ) ) ),
			'constant-yes-string'      => array( self::defined_consent( 'yes' ) ),
			'constant-undefined'       => array( static fn ( string $prefix ): array => array( 'consent' => array( 'constant' => \strtoupper( "{$prefix}_undefined" ) ) ) ),
		);
	}

	public static function consents(): array {
		return array(
			'option-yes'              => array( self::stored_consent( 'yes' ) ),
			'constant-true'           => array( self::defined_consent( true ) ),
			'constant-over-stored-no' => array(
				static function ( string $prefix ): array {
					update_option( "{$prefix}_remove_data", 'no' );
					return array(
						'consent' => array(
							'option'   => "{$prefix}_remove_data",
							'constant' => self::defined_consent( true )( $prefix )['consent']['constant'],
						),
					);
				},
			),
		);
	}

	public static function retaining_and_consenting(): array {
		return array(
			'retaining'  => array( false ),
			'consenting' => array( true ),
		);
	}

	public static function failing_statements(): array {
		return array(
			'an-option-delete'                     => array( static fn ( \wpdb $wpdb, string $prefix ): string => "DELETE FROM `$wpdb->options` WHERE `option_name` = '{$prefix}_settings'", '_settings', static fn ( self $test ): bool => $test->option_exists( "{$test->prefix}_settings" ) ),
			'a-prefix-read'                        => array( static fn ( \wpdb $wpdb, string $prefix ): string => 'SELECT DISTINCT CAST( `option_name`', '_cache_', static fn ( self $test ): bool => $test->option_exists( "{$test->prefix}_cache_a" ) ),
			'a-post-type-read'                     => array( static fn ( \wpdb $wpdb, string $prefix ): string => "AS value FROM `$wpdb->posts`", '_type', static fn ( self $test ): bool => array() !== $test->get_posts_of_type( "{$test->prefix}_type" ) ),
			'a-meta-delete'                        => array( static fn ( \wpdb $wpdb, string $prefix ): string => "DELETE FROM `$wpdb->postmeta` WHERE meta_key = '{$prefix}_flag'", '_flag', static fn ( self $test ): bool => $test->meta_exists( 'post', "{$test->prefix}_flag" ) ),
			'a-network-option'                     => array( static fn ( \wpdb $wpdb, string $prefix ): string => "DELETE FROM `$wpdb->options` WHERE `option_name` = '{$prefix}_network_settings'", '_network_settings', static fn ( self $test ): bool => $test->network_option_exists( "{$test->prefix}_network_settings" ) ),
			'a-role-write'                         => array( static fn ( \wpdb $wpdb, string $prefix ): string => "WHERE `option_name` = '{$wpdb->get_blog_prefix()}user_roles'", ' of role administrator', static fn ( self $test ): bool => $test->role_has( 'administrator', "manage_$test->prefix" ) ),
			'an-option-delete-with-prefix-consent' => array( static fn ( \wpdb $wpdb, string $prefix ): string => "DELETE FROM `$wpdb->options` WHERE `option_name` = '{$prefix}_settings'", '_settings', static fn ( self $test ): bool => $test->option_exists( "{$test->prefix}_settings" ), '_cache_remove_data' ),
		);
	}

	#[DataProvider( 'retaining_consents' )]
	public function test_a_run_without_consent_keeps_the_footprint_and_the_object_cache_and_runs_no_cleanup( \Closure $consent ): void {
		$this->seed_footprint();
		wp_cache_set( 'entry', 'x', "{$this->prefix}_region" );
		$args           = $consent( $this->prefix ) + $this->recording_cleanup();
		$consent_stored = $this->option_exists( "{$this->prefix}_remove_data" );

		Uninstaller::run( $this->uninstalled_plugin(), $this->footprint(), $args );

		$this->assert_footprint_kept();
		self::assertSame( 'x', wp_cache_get( 'entry', "{$this->prefix}_region" ) );
		self::assertSame( array(), $this->calls );
		self::assertSame( $consent_stored, $this->option_exists( "{$this->prefix}_remove_data" ) );
	}

	#[DataProvider( 'consents' )]
	public function test_a_consenting_run_without_a_current_user_deletes_exactly_the_footprint_and_empties_the_object_cache( \Closure $consent ): void {
		wp_set_current_user( 0 ); // WP-CLI uninstalls a plugin with no current user.
		$this->seed_footprint();
		wp_cache_set( 'entry', 'x', "{$this->prefix}_region" );

		Uninstaller::run( $this->uninstalled_plugin(), $this->footprint(), $consent( $this->prefix ) );

		$this->assert_footprint_deleted();
		$this->assert_foreign_rows_kept();
		self::assertFalse( wp_cache_get( 'entry', "{$this->prefix}_region" ) );
		self::assertFalse( $this->option_exists( "{$this->prefix}_remove_data" ) );
	}

	public function test_a_meta_key_on_more_rows_than_one_statement_deletes_goes_in_batches_and_in_full(): void {
		global $wpdb;
		$row = array(
			'post_id'  => $this->create_post( 'post', 'publish' ),
			'meta_key' => "{$this->prefix}_flag",
		);
		$this->insert_rows( $wpdb->postmeta, $row, 10001 );
		$this->record_queries( "DELETE FROM `$wpdb->postmeta` WHERE meta_key = '{$this->prefix}_flag'" );

		Uninstaller::run( $this->uninstalled_plugin(), array( 'meta' => array( 'post' => array( "{$this->prefix}_flag" ) ) ), self::stored_consent( 'yes' )( $this->prefix ) );

		self::assertFalse( $this->meta_exists( 'post', "{$this->prefix}_flag" ) );
		self::assertCount( 2, $this->queries );
	}

	public function test_a_comment_type_on_more_rows_than_one_read_takes_is_read_in_pages_and_deleted_in_full(): void {
		global $wpdb;
		$row = array(
			'comment_author'  => 'Acme',
			'comment_content' => 'Acme',
			'comment_type'    => "{$this->prefix}_note",
		);
		$this->insert_rows( $wpdb->comments, $row, 1001 );
		$this->record_queries( " AS value FROM `$wpdb->comments`" );

		Uninstaller::run( $this->uninstalled_plugin(), array( 'comment_types' => array( "{$this->prefix}_note" ) ), self::stored_consent( 'yes' )( $this->prefix ) );

		self::assertSame( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE comment_type = %s', $wpdb->comments, "{$this->prefix}_note" ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reads past the comment cache.
		self::assertCount( 2, $this->queries );
	}

	public function test_a_post_of_an_unregistered_type_is_deleted_with_its_term_relationships(): void {
		global $wpdb;

		$term = wp_insert_term( "$this->prefix-tagged", 'category' );
		self::assertIsArray( $term );
		$this->ids['term'] = (int) $term['term_id'];
		$post_id           = $this->create_post( "{$this->prefix}_type", 'publish' );
		wp_set_object_terms( $post_id, array( $this->ids['term'] ), 'category' );

		Uninstaller::run( $this->uninstalled_plugin(), array( 'post_types' => array( "{$this->prefix}_type" ) ), self::stored_consent( 'yes' )( $this->prefix ) );

		self::assertFalse( $this->post_exists( $post_id ) );
		self::assertSame( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE object_id = %d', $wpdb->term_relationships, $post_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reads past the term cache.
	}

	public function test_a_deleted_posts_id_keeps_its_relationships_in_a_taxonomy_of_another_object_type(): void {
		global $wpdb;

		$taxonomy = "{$this->prefix}_team";
		register_taxonomy( $taxonomy, 'user' );
		$term = wp_insert_term( "$this->prefix-team", $taxonomy );
		try {
			self::assertIsArray( $term );
			$post_id = $this->create_post( "{$this->prefix}_type", 'publish' );
			wp_set_object_terms( $post_id, array( (int) $term['term_id'] ), $taxonomy ); // Stands for the user that shares the post's id.

			Uninstaller::run( $this->uninstalled_plugin(), array( 'post_types' => array( "{$this->prefix}_type" ) ), self::stored_consent( 'yes' )( $this->prefix ) );

			self::assertFalse( $this->post_exists( $post_id ) );
			self::assertSame( '1', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE object_id = %d', $wpdb->term_relationships, $post_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reads past the term cache.
		} finally {
			if ( \is_array( $term ) ) {
				wp_delete_term( (int) $term['term_id'], $taxonomy );
			}

			unregister_taxonomy( $taxonomy );
		}
	}

	public function test_a_post_whose_delete_wordpress_refuses_keeps_its_term_relationships(): void {
		global $wpdb;

		$term = wp_insert_term( "$this->prefix-tagged", 'category' );
		self::assertIsArray( $term );
		$this->ids['term'] = (int) $term['term_id'];
		$post_id           = $this->create_post( "{$this->prefix}_type", 'publish' );
		wp_set_object_terms( $post_id, array( $this->ids['term'] ), 'category' );
		add_filter( 'pre_delete_post', '__return_false' );

		try {
			Uninstaller::run( $this->uninstalled_plugin(), array( 'post_types' => array( "{$this->prefix}_type" ) ), self::stored_consent( 'yes' )( $this->prefix ) );
			self::fail( 'The refused delete was not reported.' );
		} catch ( RuntimeException ) {
			self::assertTrue( $this->post_exists( $post_id ) );
		} finally {
			remove_filter( 'pre_delete_post', '__return_false' ); // The fixtures' own deletes must not be refused.
		}

		self::assertSame( '1', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE object_id = %d', $wpdb->term_relationships, $post_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reads past the term cache.
	}

	public function test_the_cleanup_runs_first_while_the_footprint_and_the_consent_row_are_stored(): void {
		$consent_option = "{$this->prefix}_cache_remove_data";
		update_option( $consent_option, 'yes' );
		update_option( "{$this->prefix}_cache_a", 'a' );
		$seen = array();

		Uninstaller::run(
			$this->uninstalled_plugin(),
			array(
				'options'         => array( $consent_option ),
				'option_prefixes' => array( "{$this->prefix}_cache_" ),
			),
			array(
				'consent' => array( 'option' => $consent_option ),
				'cleanup' => function () use ( $consent_option, &$seen ): void {
					$seen = array( $this->option_exists( "{$this->prefix}_cache_a" ), $this->option_exists( $consent_option ) );
				},
			)
		);

		self::assertSame( array( true, true ), $seen );
		self::assertFalse( $this->option_exists( "{$this->prefix}_cache_a" ) );
		self::assertFalse( $this->option_exists( $consent_option ) );
	}

	public function test_the_cleanup_runs_once_with_the_site_context(): void {
		update_option( "{$this->prefix}_remove_data", 'yes' );
		update_option( "{$this->prefix}_settings", 'x' );

		$this->redirect_error_log();
		Uninstaller::run(
			$this->uninstalled_plugin(),
			array( 'options' => array( "{$this->prefix}_settings" ) ),
			array( 'consent' => array( 'option' => "{$this->prefix}_remove_data" ) ) + $this->recording_cleanup()
		);

		self::assertSame( '', $this->read_error_log() );
		$context = array(
			'scope'       => 'site',
			'site_id'     => get_current_blog_id(),
			'plugin_file' => self::PLUGIN_FILE,
		);
		self::assertSame( array( array( 'cleanup', $context ) ), $this->calls );
	}

	public function test_a_kind_keeps_its_non_empty_strings_and_skips_every_other_entry(): void {
		$this->seed_footprint();
		update_option( "{$this->prefix}_remove_data", 'yes' );

		Uninstaller::run(
			$this->uninstalled_plugin(),
			array(
				'options'         => array( '', '0', 7, null, array( "{$this->prefix}_cache_a" ), "{$this->prefix}_settings" ),
				'option_prefixes' => array( '', '0' ),
				'meta'            => array( 'post' => array( '', 7, "{$this->prefix}_flag" ) ),
				'meta_prefixes'   => array( 'post' => array( '', '0' ) ),
				'tables'          => "{$this->prefix}_log",
			),
			array( 'consent' => array( 'option' => "{$this->prefix}_remove_data" ) )
		);

		self::assertFalse( $this->option_exists( "{$this->prefix}_settings" ) );
		self::assertTrue( $this->option_exists( "{$this->prefix}_cache_a" ) );
		self::assertFalse( $this->meta_exists( 'post', "{$this->prefix}_flag" ) );
		self::assertTrue( $this->table_exists( "{$this->prefix}_log" ) );
		$this->assert_foreign_rows_kept();
	}

	public function test_a_meta_kind_skips_the_names_of_unknown_meta_types_and_cleans_the_rest(): void {
		$this->seed_footprint();
		update_option( "{$this->prefix}_remove_data", 'yes' );

		Uninstaller::run(
			$this->uninstalled_plugin(),
			array(
				'meta'          => array(
					'user' => array( "{$this->prefix}_global_state" ),
					'acme' => array( "{$this->prefix}_global_state" ),
					'post' => array( "{$this->prefix}_flag" ),
				),
				'meta_prefixes' => array(
					'user' => array( "{$this->prefix}_global_" ),
					'post' => array( "{$this->prefix}_post_" ),
				),
			),
			array(
				'consent'    => array( 'option' => "{$this->prefix}_remove_data" ),
				'meta_types' => array( 'acme' => array( 'meta_type' => 'user' ) ),
			)
		);

		self::assertFalse( $this->meta_exists( 'post', "{$this->prefix}_flag" ) );
		self::assertFalse( $this->meta_exists( 'post', "{$this->prefix}_post_a" ) );
		self::assertTrue( $this->user_meta_exists( "{$this->prefix}_global_state" ) );
		self::assertTrue( $this->user_meta_exists( "{$this->prefix}_global_a" ) );
	}

	public function test_a_meta_type_whose_own_table_is_missing_is_cleaned_without_a_failure(): void {
		$this->seed_footprint();
		update_option( "{$this->prefix}_remove_data", 'yes' );

		Uninstaller::run(
			$this->uninstalled_plugin(),
			array( 'meta' => array( 'acme' => array( "{$this->prefix}_flag" ) ) ),
			array(
				'consent'    => array( 'option' => "{$this->prefix}_remove_data" ),
				'meta_types' => array(
					'acme' => array(
						'meta_type'   => 'post',
						'meta_tables' => array( "{$this->prefix}_missing" ),
					),
				),
			)
		);

		self::assertFalse( $this->meta_exists( 'post', "{$this->prefix}_flag" ) );
		self::assertFalse( $this->option_exists( "{$this->prefix}_remove_data" ) );
	}

	public function test_a_meta_table_the_server_lists_in_lower_case_is_cleaned_under_a_prefix_with_capitals(): void {
		global $wpdb;

		$this->seed_footprint();
		update_option( "{$this->prefix}_remove_data", 'yes' );

		// A server that stores table names in lower case finds a table under any letter case and lists it as stored.
		add_filter( 'query', static fn ( string $query ): string => \str_starts_with( $query, 'SHOW TABLES' ) ? \strtolower( $query ) : $query );
		$table_prefix = $wpdb->prefix;
		$wpdb->prefix = \strtoupper( $table_prefix );
		try {
			Uninstaller::run(
				$this->uninstalled_plugin(),
				array( 'meta' => array( 'acme' => array( "{$this->prefix}_flag" ) ) ),
				array(
					'consent'    => array( 'option' => "{$this->prefix}_remove_data" ),
					'meta_types' => array( 'acme' => array( 'meta_tables' => array( 'termmeta' ) ) ),
				)
			);
		} finally {
			$wpdb->prefix = $table_prefix;
		}

		self::assertFalse( $this->meta_exists( 'term', "{$this->prefix}_flag" ) );
		self::assertTrue( $this->meta_exists( 'term', "{$this->prefix}_kept" ) );
		self::assertFalse( $this->option_exists( "{$this->prefix}_remove_data" ) );
	}

	public function test_a_job_wordpress_refuses_to_unschedule_is_logged_without_holding_the_uninstall_back(): void {
		$this->seed_footprint();
		update_option( "{$this->prefix}_remove_data", 'yes' );
		wp_schedule_single_event( \time() + 3600, "{$this->prefix}_cron" );
		add_filter( 'pre_unschedule_hook', '__return_false' );
		$this->redirect_error_log();
		try {
			Uninstaller::run(
				$this->uninstalled_plugin(),
				array( 'scheduled_hooks' => array( "{$this->prefix}_cron" ) ) + $this->footprint(),
				array( 'consent' => array( 'option' => "{$this->prefix}_remove_data" ) )
			);
		} finally {
			remove_filter( 'pre_unschedule_hook', '__return_false' ); // The fixtures' own unscheduling must not be refused.
		}

		$log = $this->read_error_log();
		self::assertSame( 1, \substr_count( $log, "\n" ) );
		self::assertStringContainsString( "[{$this->slug}.error] Uninstall could not unschedule: cron hook $this->hook_root/migration/run: A plugin prevented the hook from being cleared.; cron hook {$this->prefix}_cron: A plugin prevented the hook from being cleared.", $log );
		$this->assert_footprint_deleted();
		self::assertFalse( $this->option_exists( "{$this->prefix}_remove_data" ) );
	}

	#[DataProvider( 'retaining_and_consenting' )]
	public function test_cron_events_are_unscheduled_with_every_argument_variant_whatever_the_consent( bool $consenting ): void {
		update_option( "{$this->prefix}_remove_data", $consenting ? 'yes' : 'no' );
		wp_schedule_single_event( \time() + 3600, "{$this->prefix}_cron", array( 1 ) );
		wp_schedule_single_event( \time() + 3600, "{$this->prefix}_cron", array( 2 ) );
		wp_schedule_single_event( \time() + 3600, "{$this->prefix}_foreign_cron" );

		Uninstaller::run( $this->uninstalled_plugin(), array( 'scheduled_hooks' => array( "{$this->prefix}_cron" ) ), array( 'consent' => array( 'option' => "{$this->prefix}_remove_data" ) ) );

		self::assertFalse( wp_next_scheduled( "{$this->prefix}_cron", array( 1 ) ) );
		self::assertFalse( wp_next_scheduled( "{$this->prefix}_cron", array( 2 ) ) );
		self::assertIsInt( wp_next_scheduled( "{$this->prefix}_foreign_cron" ) );
	}

	#[DataProvider( 'retaining_and_consenting' )]
	public function test_action_scheduler_actions_are_unscheduled_by_hook_and_by_group_whatever_the_consent( bool $consenting ): void {
		update_option( "{$this->prefix}_remove_data", $consenting ? 'yes' : 'no' );
		as_schedule_single_action( \time() + 3600, "{$this->prefix}_as", array( 1 ) );
		as_schedule_single_action( \time() + 3600, "{$this->prefix}_as", array( 2 ) );
		as_schedule_single_action( \time() + 3600, "{$this->prefix}_grouped", array(), "$this->prefix-group" );
		as_schedule_single_action( \time() + 3600, "{$this->prefix}_foreign_as" );

		Uninstaller::run(
			$this->uninstalled_plugin(),
			array(
				'scheduled_hooks' => array( "{$this->prefix}_as" ),
				'as_groups'       => array( "$this->prefix-group" ),
			),
			array( 'consent' => array( 'option' => "{$this->prefix}_remove_data" ) )
		);

		self::assertFalse( as_has_scheduled_action( "{$this->prefix}_as" ) );
		self::assertFalse( as_has_scheduled_action( "{$this->prefix}_grouped" ) );
		self::assertTrue( as_has_scheduled_action( "{$this->prefix}_foreign_as" ) );
	}

	public function test_a_run_removes_the_framework_s_own_notices_and_jobs_which_the_footprint_does_not_name(): void {
		global $wpdb;

		update_option( "{$this->prefix}_remove_data", 'yes' );
		$user_id = $this->create_user( 'acme_uninstall_user', 'subscriber' );
		$store   = new NoticeStore( $this->identity );
		foreach ( array( array( NoticeScope::User, $user_id ), array( NoticeScope::Network, get_current_network_id() ) ) as list( $scope, $owner ) ) {
			$store->write( $scope, $owner, array( 'one' => new Notice( 'one', 'Acme.', scope: $scope, capability: 'read' ) ) );
			$store->hide( $scope, 'one', $user_id, 'dismissed' );
		}

		wp_schedule_single_event( \time() + 3600, "$this->hook_root/migration/run" );
		as_schedule_single_action( \time() + 3600, "{$this->prefix}_grouped", array(), $this->prefix );
		$user_meta = $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d AND meta_key LIKE %s', $wpdb->usermeta, $user_id, '%' . $wpdb->esc_like( $this->prefix ) . '%' );
		self::assertSame( '3', $wpdb->get_var( $user_meta ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Reads past the meta cache.

		Uninstaller::run( $this->uninstalled_plugin(), array(), array( 'consent' => array( 'option' => "{$this->prefix}_remove_data" ) ) );

		self::assertSame( '0', $wpdb->get_var( $user_meta ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Reads past the meta cache.
		self::assertFalse( $this->network_option_exists( "{$this->prefix}_network_notices" ) );
		self::assertFalse( wp_next_scheduled( "$this->hook_root/migration/run" ) );
		self::assertFalse( as_has_scheduled_action( "{$this->prefix}_grouped" ) );
	}

	public function test_an_action_scheduler_hook_or_group_named_0_cancels_no_other_action(): void {
		update_option( "{$this->prefix}_remove_data", 'yes' );
		as_schedule_single_action( \time() + 3600, "{$this->prefix}_foreign_as" );
		as_schedule_single_action( \time() + 3600, "{$this->prefix}_grouped", array(), "$this->prefix-group" );

		Uninstaller::run(
			$this->uninstalled_plugin(),
			array(
				'scheduled_hooks' => array( '0' ),
				'as_groups'       => array( '0' ),
			),
			array( 'consent' => array( 'option' => "{$this->prefix}_remove_data" ) )
		);

		self::assertTrue( as_has_scheduled_action( "{$this->prefix}_foreign_as" ) );
		self::assertTrue( as_has_scheduled_action( "{$this->prefix}_grouped" ) );
	}

	#[DataProvider( 'failing_statements' )]
	public function test_a_failed_statement_keeps_the_consent_row_and_throws_after_the_rest_so_a_retry_completes( \Closure $needle, string $subject, \Closure $kept, string $consent = '_remove_data' ): void {
		global $wpdb;

		$this->seed_footprint();
		update_option( $this->prefix . $consent, 'yes' );
		$args = array( 'consent' => array( 'option' => $this->prefix . $consent ) ) + $this->recording_cleanup();
		$this->fail_queries( $needle( $wpdb, $this->prefix ) );

		$failure = null;
		try {
			Uninstaller::run( $this->uninstalled_plugin(), $this->footprint(), $args );
		} catch ( RuntimeException $exception ) {
			$failure = $exception;
		}

		self::assertInstanceOf( RuntimeException::class, $failure );
		self::assertStringContainsString( $this->prefix . $subject, $failure->getMessage() );
		self::assertTrue( $kept( $this ) );
		self::assertFalse( $this->table_exists( "{$this->prefix}_log" ) );
		self::assertSame( array( 'cleanup' ), \array_column( $this->calls, 0 ) );
		self::assertTrue( $this->option_exists( $this->prefix . $consent ) );

		remove_all_filters( 'query' );
		$this->restore_query_errors();
		Uninstaller::run( $this->uninstalled_plugin(), $this->footprint(), $args );

		self::assertFalse( $kept( $this ) );
		self::assertFalse( $this->option_exists( $this->prefix . $consent ) );
	}

	public function test_a_delete_wordpress_refuses_is_thrown_after_the_rest_and_a_retry_completes(): void {
		$this->seed_footprint();
		update_option( "{$this->prefix}_remove_data", 'yes' );
		wp_schedule_single_event( \time() + 3600, "{$this->prefix}_cron" );
		add_filter( 'pre_delete_post', '__return_false' );

		$failure = null;
		try {
			Uninstaller::run(
				$this->uninstalled_plugin(),
				array( 'scheduled_hooks' => array( "{$this->prefix}_cron" ) ) + $this->footprint(),
				array( 'consent' => array( 'option' => "{$this->prefix}_remove_data" ) )
			);
		} catch ( RuntimeException $exception ) {
			$failure = $exception;
		} finally {
			remove_filter( 'pre_delete_post', '__return_false' ); // The fixtures' own deletes must not be refused.
		}

		self::assertInstanceOf( RuntimeException::class, $failure );
		self::assertStringContainsString( "{$this->prefix}_type", $failure->getMessage() );
		self::assertFalse( $this->option_exists( "{$this->prefix}_settings" ) );
		self::assertTrue( $this->option_exists( "{$this->prefix}_remove_data" ) );

		Uninstaller::run(
			$this->uninstalled_plugin(),
			array( 'scheduled_hooks' => array( "{$this->prefix}_cron" ) ) + $this->footprint(),
			array( 'consent' => array( 'option' => "{$this->prefix}_remove_data" ) )
		);

		$this->assert_footprint_deleted();
		self::assertFalse( wp_next_scheduled( "{$this->prefix}_cron" ) );
	}

	public function test_a_failing_cleanup_keeps_that_sites_footprint_and_consent_row_and_throws_after_the_rest(): void {
		update_option( "{$this->prefix}_remove_data", 'yes' );
		update_option( "{$this->prefix}_settings", 'x' );
		wp_schedule_single_event( \time() + 3600, "{$this->prefix}_cron" );

		$failure = null;
		try {
			Uninstaller::run(
				$this->uninstalled_plugin(),
				array(
					'scheduled_hooks' => array( "{$this->prefix}_cron" ),
					'options'         => array( "{$this->prefix}_settings" ),
				),
				array( 'consent' => array( 'option' => "{$this->prefix}_remove_data" ) ) + $this->recording_cleanup( true )
			);
		} catch ( RuntimeException $exception ) {
			$failure = $exception;
		}

		self::assertInstanceOf( RuntimeException::class, $failure );
		self::assertStringEndsWith( 'cleanup: The cleanup failed.', $failure->getMessage() );
		self::assertFalse( wp_next_scheduled( "{$this->prefix}_cron" ) );
		self::assertTrue( $this->option_exists( "{$this->prefix}_settings" ) );
		self::assertTrue( $this->option_exists( "{$this->prefix}_remove_data" ) );
	}

	public function test_a_throw_from_another_plugins_delete_hook_ends_the_sites_pass_and_a_retry_without_it_completes(): void {
		$this->seed_footprint();
		update_option( "{$this->prefix}_remove_data", 'yes' );
		$settings = "{$this->prefix}_settings";
		$listener = static function ( string $option ) use ( $settings ): void {
			if ( $settings === $option ) {
				throw new \LogicException( 'The listener failed.' );
			}
		};
		add_action( 'delete_option', $listener );

		$failure = null;
		try {
			Uninstaller::run( $this->uninstalled_plugin(), $this->footprint(), array( 'consent' => array( 'option' => "{$this->prefix}_remove_data" ) ) );
		} catch ( RuntimeException $exception ) {
			$failure = $exception;
		} finally {
			remove_action( 'delete_option', $listener );
		}

		self::assertInstanceOf( RuntimeException::class, $failure );
		self::assertStringContainsString( 'The listener failed.', $failure->getMessage() );
		self::assertTrue( $this->option_exists( $settings ) );
		self::assertTrue( $this->table_exists( "{$this->prefix}_log" ) );
		self::assertTrue( $this->option_exists( "{$this->prefix}_remove_data" ) );

		Uninstaller::run( $this->uninstalled_plugin(), $this->footprint(), array( 'consent' => array( 'option' => "{$this->prefix}_remove_data" ) ) );

		$this->assert_footprint_deleted();
		self::assertFalse( $this->option_exists( "{$this->prefix}_remove_data" ) );
	}

	public function test_an_action_scheduler_cancel_that_throws_is_logged_without_holding_the_uninstall_back(): void {
		$this->seed_footprint();
		update_option( "{$this->prefix}_remove_data", 'yes' );
		as_schedule_single_action( \time() + 3600, "{$this->prefix}_as" );
		$listener = static function (): void {
			throw new \LogicException( 'The cancel failed.' );
		};
		add_action( 'action_scheduler_bulk_cancel_actions', $listener );
		$this->redirect_error_log();
		try {
			Uninstaller::run(
				$this->uninstalled_plugin(),
				array( 'scheduled_hooks' => array( "{$this->prefix}_as" ) ) + $this->footprint(),
				array( 'consent' => array( 'option' => "{$this->prefix}_remove_data" ) )
			);
		} finally {
			remove_action( 'action_scheduler_bulk_cancel_actions', $listener );
		}

		$log = $this->read_error_log();
		self::assertSame( 1, \substr_count( $log, "\n" ) );
		self::assertStringContainsString( "[{$this->slug}.error] Uninstall could not unschedule: Action Scheduler hook $this->hook_root/migration/run: The cancel failed.; Action Scheduler hook {$this->prefix}_as: The cancel failed.; Action Scheduler group $this->prefix: The cancel failed.", $log );
		$this->assert_footprint_deleted();
		self::assertFalse( $this->option_exists( "{$this->prefix}_remove_data" ) );
	}

	protected static function stored_consent( mixed $value ): \Closure {
		return static function ( string $prefix ) use ( $value ): array {
			update_option( "{$prefix}_remove_data", $value );
			return array( 'consent' => array( 'option' => "{$prefix}_remove_data" ) );
		};
	}

	protected static function defined_consent( mixed $value ): \Closure {
		return static function ( string $prefix ) use ( $value ): array {
			$constant = \strtoupper( "{$prefix}_remove_all_data" );
			\define( $constant, $value ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.VariableConstantNameFound -- A unique name per test, since a constant cannot be undefined.

			return array( 'consent' => array( 'constant' => $constant ) );
		};
	}
}
