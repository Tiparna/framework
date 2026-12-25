<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\Core\AdminNotice;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Tiparna\Framework\Core\AdminNotice\NoticeScope;
use Tiparna\Framework\Core\AdminNotice\NoticeType;
use Tiparna\Framework\Core\Shared\Exception\InvalidArgumentException;
use Tiparna\Framework\Core\Shared\Exception\LogicException;
use Tiparna\Framework\Tests\Integration\Support\CreatesSitesTrait;
use Tiparna\Framework\Tests\Integration\Support\CreatesUsersTrait;
use Tiparna\Framework\Tests\Integration\Support\IsolatesHooksTrait;
use Tiparna\Framework\Tests\Integration\Support\IsolatesStorageTrait;
use Tiparna\Framework\Tests\Integration\Support\RecordingLogger;
use Tiparna\Framework\Tests\Integration\Support\RecordsDoingItWrongTrait;
use Tiparna\Framework\Tests\Integration\Support\RendersAdminScreensTrait;

#[CoversClass( AdminNotices::class )]
final class AdminNoticesTest extends TestCase {
	use AdminNoticeFixturesTrait;
	use CreatesSitesTrait;
	use CreatesUsersTrait;
	use IsolatesHooksTrait;
	use IsolatesStorageTrait;
	use RecordsDoingItWrongTrait;
	use RendersAdminScreensTrait;

	protected int $admin;
	protected int $other_admin;
	protected int $editor;
	protected RecordingLogger $logger;

	#[\Override]
	protected function setUp(): void {
		$this->admin       = $this->create_user( 'acme_notices_admin', 'administrator' );
		$this->other_admin = $this->create_user( 'acme_notices_other_admin', 'administrator' );
		$this->editor      = $this->create_user( 'acme_notices_editor', 'editor' );
		$this->logger      = new RecordingLogger();
	}

	public static function scopes(): array {
		return array(
			'request' => array( NoticeScope::Request ),
			'user'    => array( NoticeScope::User ),
			'site'    => array( NoticeScope::Site ),
			'network' => array( NoticeScope::Network ),
		);
	}

	#[DataProvider( 'scopes' )]
	public function test_added_notices_are_listed_and_removed_in_their_scope( NoticeScope $scope ): void {
		wp_set_current_user( $this->admin );
		$notices = $this->notices();
		$notice  = $this->notice( 'saved', $scope );

		$notices->add( $notice );

		self::assertEquals( array( $notice ), $notices->get_notices( $scope ) );
		$notices->remove( 'saved', $scope );
		self::assertSame( array(), $notices->get_notices( $scope ) );
		self::assertSame( array(), $this->logger->records );
	}

	public function test_a_user_notice_can_be_added_for_another_user(): void {
		wp_set_current_user( $this->admin );
		$notices = $this->notices();

		$notices->add( $this->notice( 'saved' ), $this->editor );

		self::assertSame( array(), $notices->get_notices( NoticeScope::User ) );
		self::assertSame( array( 'saved' ), self::ids( $notices->get_notices( NoticeScope::User, $this->editor ) ) );
		$notices->remove( 'saved', NoticeScope::User, $this->editor );
		self::assertSame( array(), $notices->get_notices( NoticeScope::User, $this->editor ) );
	}

	public function test_a_user_notice_can_be_added_for_the_first_user(): void {
		$notices = $this->notices();

		$notices->add( $this->notice( 'saved' ), 1 );

		self::assertSame( array( 'saved' ), self::ids( $notices->get_notices( NoticeScope::User, 1 ) ) );
	}

	public static function misaddressed_notices(): array {
		return array(
			'a-user-for-a-site-notice' => array( NoticeScope::Site, 5, InvalidArgumentException::class, "but user '5' was given." ),
			'no-user-logged-in'        => array( NoticeScope::User, 0, LogicException::class, "but it has user '0'." ),
			'a-negative-user'          => array( NoticeScope::User, -5, LogicException::class, "but it has user '-5'." ),
		);
	}

	#[DataProvider( 'misaddressed_notices' )]
	public function test_a_notice_addressed_to_no_user_or_to_a_user_outside_the_user_scope_is_rejected( NoticeScope $scope, int $user_id, string $exception, string $ending ): void {
		$this->expectException( $exception );
		$this->expectExceptionMessageMatches( '/' . \preg_quote( $ending, '/' ) . '$/' );

		$this->notices()->add( $this->notice( 'saved', $scope ), $user_id );
	}

	public function test_a_request_notice_added_after_the_notices_showed_is_reported(): void {
		$this->record_doing_it_wrong();
		wp_set_current_user( $this->admin );
		$notices = $this->notices();
		$notices->add( $this->notice( 'before', NoticeScope::Request ) );
		self::assertSame( array(), $this->doing_it_wrong );

		do_action( 'all_admin_notices' );
		$notices->add( $this->notice( 'user' ) );
		$notices->add( $this->notice( 'after', NoticeScope::Request ) );

		self::assertSame( array( AdminNotices::class . '::add' ), $this->doing_it_wrong );
		self::assertSame( array( 'before', 'after' ), self::ids( $notices->get_notices( NoticeScope::Request ) ) );
	}

	public function test_a_store_that_throws_on_add_is_logged_and_the_notice_is_lost(): void {
		add_filter( "pre_update_option_{$this->prefix}_notices", static fn (): never => throw new \RuntimeException( 'The options table is unavailable.' ) );
		$notices = $this->notices();

		$notices->add( $this->notice( 'saved', NoticeScope::Site ) );

		self::assertSame( array(), $notices->get_notices( NoticeScope::Site ) );
		self::assertCount( 1, $this->logger->records );
		self::assertSame( array( 'error', 'Could not add a {scope} notice: {message}', 'site', 'The options table is unavailable.' ), array( $this->logger->records[0][0], $this->logger->records[0][1], $this->logger->records[0][2]['scope'], $this->logger->records[0][2]['message'] ) );
		self::assertInstanceOf( \RuntimeException::class, $this->logger->records[0][2]['exception'] );
	}

	public function test_a_user_one_shot_shows_once_on_its_users_next_screen_and_never_to_another_user(): void {
		$this->notices()->add( $this->notice( 'saved', message: 'Saved.' ), $this->admin );

		self::assertSame( array(), self::notices_in( $this->render( $this->other_admin ) ) );
		$shown = $this->render( $this->admin );
		self::assertSame( array( $this->dom_id( 'user', 'saved' ) ), \array_keys( self::notices_in( $shown ) ) );
		self::assertStringContainsString( '<p>Saved.</p>', $shown );
		self::assertSame( array(), self::notices_in( $this->render( $this->admin ) ) );
		self::assertSame( array(), $this->notices()->get_notices( NoticeScope::User, $this->admin ) );
	}

	public function test_a_shared_site_one_shot_shows_once_to_the_first_capable_user_and_is_consumed(): void {
		$this->notices()->add( $this->notice( 'migrated', NoticeScope::Site ) );

		self::assertSame( array(), self::notices_in( $this->render( $this->editor ) ) );
		self::assertSame( array( $this->dom_id( 'site', 'migrated' ) ), \array_keys( self::notices_in( $this->render( $this->admin ) ) ) );
		self::assertSame( array(), self::notices_in( $this->render( $this->other_admin ) ) );
		self::assertSame( array(), $this->notices()->get_notices( NoticeScope::Site ) );
		self::assertFalse( get_user_option( "{$this->prefix}_hidden_notices", $this->admin ) );
	}

	public function test_a_per_viewer_site_one_shot_shows_once_to_each_capable_user_and_records_each_delivery(): void {
		$this->notices()->add( $this->notice( 'news', NoticeScope::Site, per_viewer: true ) );

		self::assertSame( array(), self::notices_in( $this->render( $this->editor ) ) );
		foreach ( array( $this->admin, $this->other_admin ) as $user_id ) {
			self::assertSame( array( $this->dom_id( 'site', 'news' ) ), \array_keys( self::notices_in( $this->render( $user_id ) ) ) );
			self::assertSame( array(), self::notices_in( $this->render( $user_id ) ) );
			self::assertSame( 'delivered', get_user_option( "{$this->prefix}_hidden_notices", $user_id )['site:news']['state'] ?? null );
		}

		self::assertCount( 1, $this->notices()->get_notices( NoticeScope::Site ) );
	}

	public function test_two_per_viewer_notices_both_stay_hidden_from_a_user_who_saw_them(): void {
		$notices = $this->notices();
		$notices->add( $this->notice( 'news', NoticeScope::Site, per_viewer: true ) );
		$notices->add( $this->notice( 'offer', NoticeScope::Site, per_viewer: true ) );

		self::assertCount( 2, self::notices_in( $this->render( $this->admin ) ) );
		self::assertSame( array(), self::notices_in( $this->render( $this->admin ) ) );
	}

	public function test_a_notice_that_stays_off_a_screen_never_holds_back_the_ones_after_it(): void {
		$notices = $this->notices();
		$notices->add( $this->notice( 'elsewhere', NoticeScope::Site, screens: array( 'plugins' ) ) );
		$notices->add( $this->notice( 'forbidden', NoticeScope::Site, capability: 'do_not_allow' ) );
		$notices->add( $this->notice( 'dismissed', NoticeScope::Site, persistent: true, per_viewer: true ) );
		$notices->add( $this->notice( 'shown', NoticeScope::Site ) );
		$this->hide( $this->admin, 'site:dismissed', 'dismissed' );

		self::assertSame( array( $this->dom_id( 'site', 'shown' ) ), \array_keys( self::notices_in( $this->render( $this->admin ) ) ) );
	}

	public function test_a_delivered_state_hides_only_one_shots(): void {
		$this->notices()->add( $this->notice( 'news', NoticeScope::Site, persistent: true, per_viewer: true ) );
		$this->hide( $this->admin, 'site:news', 'delivered' );

		self::assertSame( array( $this->dom_id( 'site', 'news' ) ), \array_keys( self::notices_in( $this->render( $this->admin ) ) ) );
	}

	public function test_a_viewers_state_never_hides_a_shared_notice(): void {
		$this->notices()->add( $this->notice( 'setup', NoticeScope::Site, persistent: true ) );
		$this->hide( $this->admin, 'site:setup', 'dismissed' );

		self::assertSame( array( $this->dom_id( 'site', 'setup' ) ), \array_keys( self::notices_in( $this->render( $this->admin ) ) ) );
	}

	public function test_a_damaged_hidden_state_hides_nothing(): void {
		$this->notices()->add( $this->notice( 'news', NoticeScope::Site, per_viewer: true ) );
		update_user_option( $this->admin, "{$this->prefix}_hidden_notices", array( 'site:news' => 'dismissed' ) );

		self::assertSame( array( $this->dom_id( 'site', 'news' ) ), \array_keys( self::notices_in( $this->render( $this->admin ) ) ) );
	}

	public static function surfaces(): array {
		return array(
			'site-admin'    => array( 'dashboard', array( 'network', 'site', 'user', 'request' ) ),
			'network-admin' => array( 'dashboard-network', array( 'network', 'user', 'request' ) ),
			'user-admin'    => array( 'dashboard-user', array( 'user', 'request' ) ),
		);
	}

	#[DataProvider( 'surfaces' )]
	public function test_each_surface_shows_its_scopes_in_order_and_consumes_only_what_it_shows( string $screen, array $shown ): void {
		wp_set_current_user( $this->admin );
		$notices = $this->notices();
		foreach ( array( NoticeScope::Request, NoticeScope::User, NoticeScope::Site, NoticeScope::Network ) as $scope ) {
			$notices->add( $this->notice( 'x', $scope ) );
		}

		$html = $this->render( $this->admin, $notices, $screen );

		self::assertSame( \array_map( fn ( string $scope ): string => $this->dom_id( $scope, 'x' ), $shown ), \array_keys( self::notices_in( $html ) ) );
		self::assertSame( array(), $notices->get_notices( NoticeScope::Request ) );
		$next = \array_keys( self::notices_in( $this->render( $this->admin, $notices ) ) );
		self::assertSame( \array_map( fn ( string $scope ): string => $this->dom_id( $scope, 'x' ), \array_values( \array_diff( array( 'network', 'site', 'user', 'request' ), $shown ) ) ), $next );
	}

	public function test_nothing_shows_outside_the_admin_or_to_nobody(): void {
		wp_set_current_user( $this->admin );
		$notices = $this->notices();
		$notices->add( $this->notice( 'x', NoticeScope::Request ) );
		$notices->add( $this->notice( 'x', NoticeScope::Site, capability: 'exist' ) );

		\ob_start();
		$notices->render_notices();
		self::assertSame( '', \ob_get_clean() );
		self::assertSame( '', $this->render( 0, $notices ) );
		self::assertSame( array(), $this->logger->records );
	}

	public function test_a_notice_limited_to_screens_shows_and_is_consumed_only_there(): void {
		$this->notices()->add( $this->notice( 'saved', screens: array( 'plugins' ) ), $this->admin );

		self::assertSame( array(), self::notices_in( $this->render( $this->admin, screen: 'dashboard' ) ) );
		self::assertSame( array( $this->dom_id( 'user', 'saved' ) ), \array_keys( self::notices_in( $this->render( $this->admin, screen: 'plugins' ) ) ) );
	}

	public function test_a_capability_limits_a_user_notice_too(): void {
		$this->notices()->add( $this->notice( 'saved', capability: 'manage_options' ), $this->editor );

		self::assertSame( array(), self::notices_in( $this->render( $this->editor ) ) );
		self::assertCount( 1, $this->notices()->get_notices( NoticeScope::User, $this->editor ) );
	}

	public function test_block_editor_screens_print_and_consume_no_classic_notices(): void {
		$notices = $this->notices();
		$notices->add( $this->notice( 'saved' ), $this->admin );
		$notices->add( $this->notice( 'shared', NoticeScope::Site ) );

		self::assertSame( '', $this->render( $this->admin, $notices, 'post', true ) );
		self::assertSame( array( $this->dom_id( 'site', 'shared' ), $this->dom_id( 'user', 'saved' ) ), \array_keys( self::notices_in( $this->render( $this->admin, $notices, 'post' ) ) ) );
	}

	public function test_an_expired_notice_is_not_listed_and_does_not_show(): void {
		$notices = $this->notices();
		$notices->add( $this->notice( 'old', NoticeScope::Site, persistent: true, expires_at: \time() - 1 ) );
		$notices->add( $this->notice( 'old', NoticeScope::Request, persistent: true, expires_at: \time() ) );

		self::assertSame( array(), self::notices_in( $this->render( $this->admin, $notices ) ) );
		self::assertSame( array(), $notices->get_notices( NoticeScope::Site ) );
		self::assertSame( array(), $notices->get_notices( NoticeScope::Request ) );
	}

	public function test_a_notice_that_has_not_expired_yet_is_listed_and_shows(): void {
		$notices = $this->notices();
		$notices->add( $this->notice( 'new', NoticeScope::Site, persistent: true, expires_at: \time() + HOUR_IN_SECONDS ) );

		self::assertSame( array( 'new' ), self::ids( $notices->get_notices( NoticeScope::Site ) ) );
		self::assertSame( array( $this->dom_id( 'site', 'new' ) ), \array_keys( self::notices_in( $this->render( $this->admin, $notices ) ) ) );
	}

	public function test_the_visibility_filter_hides_a_notice_without_consuming_it_unless_it_returns_true(): void {
		$calls = array();
		add_filter(
			"$this->hook_root/admin_notice/should_show",
			static function ( mixed $visible, string $id, string $scope ) use ( &$calls ): mixed {
				$calls[] = array( $visible, $id, $scope );
				return match ( $id ) {
					'hidden' => false,
					'truthy' => 1,
					default  => $visible,
				};
			},
			10,
			3
		);
		$notices = $this->notices();
		foreach ( array( 'hidden', 'truthy', 'shown' ) as $id ) {
			$notices->add( $this->notice( $id ), $this->admin );
		}

		self::assertSame( array( $this->dom_id( 'user', 'shown' ) ), \array_keys( self::notices_in( $this->render( $this->admin, $notices ) ) ) );
		self::assertSame( array( true, 'hidden', 'user' ), $calls[0] );
		self::assertSame( array( 'hidden', 'truthy' ), self::ids( $notices->get_notices( NoticeScope::User, $this->admin ) ) );
	}

	public function test_the_message_filter_replaces_the_printed_message_unless_it_returns_no_string(): void {
		$calls = array();
		add_filter(
			"$this->hook_root/admin_notice/message",
			static function ( string $message, string $id, string $scope ) use ( &$calls ): ?string {
				$calls[] = array( $message, $id, $scope );
				return 'kept' === $id ? null : 'Translated.';
			},
			10,
			3
		);
		$notices = $this->notices();
		$notices->add( $this->notice( 'changed', NoticeScope::Request, message: 'Original.' ) );
		$notices->add( $this->notice( 'kept', NoticeScope::Request, message: 'Kept.' ) );

		$html = $this->render( $this->admin, $notices );

		self::assertStringContainsString( '<p>Translated.</p>', $html );
		self::assertStringNotContainsString( 'Original.', $html );
		self::assertStringContainsString( '<p>Kept.</p>', $html );
		self::assertSame( array( 'Original.', 'changed', 'request' ), $calls[0] );
	}

	public function test_the_markup_names_each_scopes_notice_apart_and_gives_only_persistent_dismissible_notices_a_nonce(): void {
		wp_set_current_user( $this->admin );
		$notices = $this->notices();
		$notices->add( $this->notice( 'x', NoticeScope::Request, type: NoticeType::Warning, persistent: true ) );
		$notices->add( $this->notice( 'x', NoticeScope::Site, persistent: true, dismissible: false ) );
		$notices->add( $this->notice( 'once' ) );
		$notices->add( $this->notice( 'kept', persistent: true ) );

		$shown = self::notices_in( $this->render( $this->admin, $notices ) );

		self::assertSame( array( $this->dom_id( 'site', 'x' ), $this->dom_id( 'user', 'once' ), $this->dom_id( 'user', 'kept' ), $this->dom_id( 'request', 'x' ) ), \array_keys( $shown ) );
		$request = $shown[ $this->dom_id( 'request', 'x' ) ];
		self::assertSame( 'notice notice-warning is-dismissible', $request['class'] );
		self::assertSame( array( $this->prefix, 'request', 'x' ), array( $request['data-notices'], $request['data-notice-scope'], $request['data-notice-id'] ) );
		self::assertSame( 1, wp_verify_nonce( $request['data-notice-nonce'], "{$this->prefix}_dismiss|" . get_current_blog_id() . ':request:x' ) );
		self::assertSame( 1, wp_verify_nonce( $shown[ $this->dom_id( 'user', 'kept' ) ]['data-notice-nonce'], "{$this->prefix}_dismiss|" . get_current_blog_id() . ':user:kept' ) );
		self::assertSame( 'notice notice-error', $shown[ $this->dom_id( 'site', 'x' ) ]['class'] );
		self::assertArrayNotHasKey( 'data-notice-nonce', $shown[ $this->dom_id( 'site', 'x' ) ] );
		self::assertSame( 'notice notice-error is-dismissible', $shown[ $this->dom_id( 'user', 'once' ) ]['class'] );
		self::assertArrayNotHasKey( 'data-notice-nonce', $shown[ $this->dom_id( 'user', 'once' ) ] );
	}

	public function test_the_dismiss_script_loads_on_wp_api_fetch_only_after_a_persistent_dismissible_notice_with_this_plugins_settings(): void {
		wp_set_current_user( $this->admin );
		$notices = $this->notices();
		$notices->add( $this->notice( 'once', NoticeScope::Request ) );
		$this->render( $this->admin, $notices );
		$notices->enqueue_dismissal_script();
		self::assertFalse( wp_script_is( $this->script_handle(), 'registered' ) );

		$notices->add( $this->notice( 'kept', NoticeScope::Request, persistent: true ) );
		$this->render( $this->admin, $notices );
		$notices->enqueue_dismissal_script();
		$script = \implode( "\n", wp_scripts()->get_data( $this->script_handle(), 'after' ) );

		self::assertTrue( wp_script_is( $this->script_handle() ) );
		self::assertSame( array( 'wp-api-fetch' ), wp_scripts()->registered[ $this->script_handle() ]->deps );
		self::assertSame( 1, \preg_match( '/\}\s*\)\(\s*(\{.*\})\s*\);/s', $script, $matches ) );
		self::assertSame(
			array(
				'prefix' => $this->prefix,
				'path'   => "$this->slug/v1/notices/dismissals",
			),
			\json_decode( $matches[1], true )
		);
		self::assertStringContainsString( '\/', $matches[1] );
	}

	public function test_registered_hooks_print_the_notices_and_load_the_script(): void {
		$notices = $this->notices();
		$notices->register_hooks();
		$notices->add( $this->notice( 'kept', NoticeScope::Site, persistent: true ) );
		$this->view_as( $this->admin );

		\ob_start();
		do_action( 'all_admin_notices' );
		do_action( 'admin_footer' );
		$html = (string) \ob_get_clean();

		self::assertSame( array( $this->dom_id( 'site', 'kept' ) ), \array_keys( self::notices_in( $html ) ) );
		self::assertTrue( wp_script_is( $this->script_handle() ) );
		self::assertSame( 10, has_action( 'rest_api_init', array( $notices, 'register_rest_routes' ) ) );
	}

	public function test_a_store_that_throws_on_read_is_logged_and_the_other_scopes_still_show(): void {
		$notices = $this->notices();
		$notices->add( $this->notice( 'shared', NoticeScope::Site ) );
		$notices->add( $this->notice( 'saved' ), $this->admin );
		add_filter( "pre_option_{$this->prefix}_notices", static fn (): never => throw new \RuntimeException( 'The options table is unavailable.' ) );

		self::assertSame( array( $this->dom_id( 'user', 'saved' ) ), \array_keys( self::notices_in( $this->render( $this->admin, $notices ) ) ) );
		self::assertCount( 1, $this->logger->records );
		self::assertSame( array( 'error', 'Could not select the {scope} notices: {message}', 'site' ), array( $this->logger->records[0][0], $this->logger->records[0][1], $this->logger->records[0][2]['scope'] ) );
		self::assertInstanceOf( \RuntimeException::class, $this->logger->records[0][2]['exception'] );
	}

	public function test_a_shared_notice_shows_without_reading_the_viewers_dismissals(): void {
		$notices = $this->notices();
		$notices->add( $this->notice( 'setup', NoticeScope::Site, persistent: true ) );
		add_filter( "get_user_option_{$this->prefix}_hidden_notices", static fn (): never => throw new \RuntimeException( 'The user meta is unavailable.' ) );

		self::assertSame( array( $this->dom_id( 'site', 'setup' ) ), \array_keys( self::notices_in( $this->render( $this->admin, $notices ) ) ) );
		self::assertSame( array(), $this->logger->records );
	}

	public function test_a_store_that_throws_on_acknowledgement_is_logged_and_the_notice_shows_again(): void {
		$notices = $this->notices();
		$notices->add( $this->notice( 'saved' ), $this->admin );
		add_filter( 'update_user_metadata', static fn (): never => throw new \RuntimeException( 'The user meta is unavailable.' ) );

		self::assertCount( 1, self::notices_in( $this->render( $this->admin, $notices ) ) );
		self::assertSame( array( 'error', 'Could not acknowledge a {scope} notice: {message}', 'user' ), array( $this->logger->records[0][0], $this->logger->records[0][1], $this->logger->records[0][2]['scope'] ) );
		self::assertCount( 1, $notices->get_notices( NoticeScope::User, $this->admin ) );
	}

	#[Group( 'multisite' )]
	public function test_a_user_notice_shows_only_on_its_site(): void {
		$site_id = $this->create_site( 'acme-notices' );
		switch_to_blog( $site_id );
		$this->notices()->add( $this->notice( 'saved' ), $this->admin );
		restore_current_blog();

		self::assertSame( array(), self::notices_in( $this->render( $this->admin ) ) );
		switch_to_blog( $site_id );
		self::assertSame( array( $this->dom_id( 'user', 'saved' ) ), \array_keys( self::notices_in( $this->render( $this->admin ) ) ) );
	}

	#[Group( 'multisite' )]
	public function test_a_site_notice_shows_only_on_its_site(): void {
		$site_id = $this->create_site( 'acme-notices' );
		add_user_to_blog( $site_id, $this->admin, 'administrator' );
		switch_to_blog( $site_id );
		$this->notices()->add( $this->notice( 'x', NoticeScope::Site, persistent: true ) );
		restore_current_blog();

		self::assertSame( array(), self::notices_in( $this->render( $this->admin ) ) );
		switch_to_blog( $site_id );
		self::assertSame( array( $this->dom_id( 'site', 'x' ) ), \array_keys( self::notices_in( $this->render( $this->admin ) ) ) );
	}

	#[Group( 'multisite' )]
	public function test_a_network_notice_shows_on_every_site_and_in_the_network_admin(): void {
		$site_id = $this->create_site( 'acme-notices' );
		add_user_to_blog( $site_id, $this->admin, 'administrator' );
		switch_to_blog( $site_id );
		$this->notices()->add( $this->notice( 'x', NoticeScope::Network, persistent: true, capability: 'read' ) );
		self::assertSame( array( $this->dom_id( 'network', 'x' ) ), \array_keys( self::notices_in( $this->render( $this->admin ) ) ) );
		restore_current_blog();

		self::assertSame( array( $this->dom_id( 'network', 'x' ) ), \array_keys( self::notices_in( $this->render( $this->admin ) ) ) );
		self::assertSame( array( $this->dom_id( 'network', 'x' ) ), \array_keys( self::notices_in( $this->render( $this->admin, screen: 'dashboard-network' ) ) ) );
	}

	protected function notices(): AdminNotices {
		return new AdminNotices( $this->identity, $this->logger );
	}

	// A fresh instance stands for the next request.
	protected function render( int $user_id, ?AdminNotices $notices = null, string $screen = 'dashboard', bool $block_editor = false ): string {
		$this->view_as( $user_id, $screen, $block_editor );
		\ob_start();
		( $notices ?? $this->notices() )->render_notices();

		return (string) \ob_get_clean();
	}

	protected function hide( int $user_id, string $key, string $state ): void {
		update_user_option(
			$user_id,
			"{$this->prefix}_hidden_notices",
			array(
				$key => array(
					'state' => $state,
					'at'    => \time(),
				),
			)
		);
	}

	protected function script_handle(): string {
		return "$this->prefix-notice-dismissal";
	}

	#[After]
	protected function remove_the_script(): void {
		wp_dequeue_script( $this->script_handle() );
		wp_deregister_script( $this->script_handle() );
	}
}
