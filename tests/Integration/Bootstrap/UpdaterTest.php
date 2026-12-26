<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\Bootstrap;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Bootstrap\Updater;
use Tiparna\Framework\Tests\Integration\Support\IsolatesHooksTrait;
use Tiparna\Framework\Tests\Integration\Support\WritesPluginFilesTrait;

#[CoversClass( Updater::class )]
final class UpdaterTest extends TestCase {
	use IsolatesHooksTrait;
	use WritesPluginFilesTrait;

	protected string $slug;

	protected string $hook_root;

	protected array $responses = array();

	protected array $requests = array();

	protected array $accepts = array();

	protected array $authorizations = array();

	#[\Override]
	public static function setUpBeforeClass(): void {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	}

	#[\Override]
	protected function setUp(): void {
		$suffix          = \bin2hex( \random_bytes( 3 ) );
		$this->slug      = "acme-updater-$suffix";
		$this->hook_root = "acme_updater_$suffix";
		add_filter( 'pre_http_request', array( $this, 'answer_request' ), 10, 3 );
	}

	#[\Override]
	protected function tearDown(): void {
		foreach ( $this->plugin_files as $plugin_file ) {
			$slug = \basename( $plugin_file, '.php' );
			delete_site_transient( "{$slug}_github_release_stable" );
			delete_site_transient( "{$slug}_github_release_prerelease" );
		}

		delete_site_transient( 'update_plugins' );
		wp_clean_plugins_cache( false );
	}

	// A latest-release status of 0 leaves the request unanswered, and a null asset count keeps every asset.
	public static function unusable_releases(): array {
		return array(
			'failed-fetch'            => array( 500 ),
			'unreachable-api'         => array( 0 ),
			'release-without-assets'  => array( 200, 'v2.0.0', 0 ),
			'release-without-the-zip' => array( 200, 'v2.0.0', 1 ),
			'unreadable-requirements' => array( 200, 'v2.0.0', null, 404 ),
			'tag-not-a-version'       => array( 200, 'preview' ),
			'unflagged-prerelease'    => array( 200, 'v2.1.0-beta.1' ),
			'requirement-not-version' => array( 200, 'v2.0.0', null, 200, array( 'Requires PHP' => '8.1<img src=x onerror=alert(1)>' ) ),
		);
	}

	public static function prerelease_lists(): array {
		return array(
			'newer-prerelease-listed-second' => array( '1.2.0-beta.1', array( 'v1.2.0-beta.1', 'v1.2.0-beta.2' ), '1.2.0-beta.2' ),
			'stable-successor'               => array( '1.2.0-beta.2', array( 'v1.2.0', 'v1.2.0-beta.2' ), '1.2.0' ),
			'word-tag-listed'                => array( '1.1.0-beta.1', array( 'preview', 'v1.2.0-beta.1' ), '1.2.0-beta.1' ),
			'unordered-label-listed'         => array( '2.1.0-beta.1', array( 'v2.1.0', 'v2.1.0-pre.1' ), '2.1.0' ),
			'uppercase-label-listed'         => array( '2.0.0-beta.1', array( 'v2.1.0-RC1', 'v2.0.0' ), '2.0.0' ),
		);
	}

	public static function github_update_uris(): array {
		return array(
			'with-scheme'    => array( 'https://github.com/acme/' ),
			'without-scheme' => array( 'github.com/acme/' ),
		);
	}

	public static function channel_switches(): array {
		return array(
			'prerelease-then-stable' => array( '2.0.0-beta.1', 'releases?per_page=10', '1.0.0', 'releases/latest' ),
			'stable-then-prerelease' => array( '1.0.0', 'releases/latest', '2.0.0-beta.1', 'releases?per_page=10' ),
		);
	}

	public static function foreign_details_requests(): array {
		return array(
			'another-slug'     => array( false, 'plugin_information', 'acme-another' ),
			'another-action'   => array( false, 'query_plugins', null ),
			'already-answered' => array( (object) array( 'name' => 'Answered elsewhere' ), 'plugin_information', null ),
		);
	}

	public static function plugins_without_updates(): array {
		return array(
			'no-update-uri' => array( array( 'Update URI' => '' ) ),
			'another-host'  => array( array( 'Update URI' => 'https://gitlab.com/acme/updater' ) ),
		);
	}

	public static function unusable_configurations(): array {
		return array(
			'disabled'                 => array( static fn ( array $config ): array => array( 'enabled' => false ) + $config ),
			'not-an-array'             => array( static fn ( array $config ): mixed => null ),
			'repository-without-owner' => array( static fn ( array $config ): array => array( 'repository' => 'updater' ) + $config ),
			'repository-with-a-folder' => array( static fn ( array $config ): array => array( 'repository' => "{$config['repository']}/releases" ) + $config ),
			'repository-with-newline'  => array( static fn ( array $config ): array => array( 'repository' => "{$config['repository']}\n" ) + $config ),
			'empty-asset'              => array( static fn ( array $config ): array => array( 'asset' => '' ) + $config ),
			'unknown-channel'          => array( static fn ( array $config ): array => array( 'channel' => 'nightly' ) + $config ),
		);
	}

	public static function asset_answers(): array {
		return array(
			'redirect' => array( 302, 'https://release-assets.githubusercontent.com/signed' ),
			'file'     => array( 200, null ),
		);
	}

	public static function refusals(): array {
		return array(
			'expired-token'             => array( 'expired', 401, 'GitHub: 401 Unauthorized' ),
			'token-of-another-one'      => array( 'elsewhere', 404, 'GitHub: 404 Not Found' ),
			'site-that-lacks-the-token' => array( '', 404, 'GitHub: 404 Not Found' ),
		);
	}

	public static function quiet_failures(): array {
		return array(
			'public-repository' => array( null, 404, 'plugins.php' ),
			'failing-github'    => array( 'secret', 500, 'plugins.php' ),
			'another-screen'    => array( 'secret', 401, 'index.php' ),
		);
	}

	#[DataProvider( 'github_update_uris' )]
	public function test_a_stable_install_is_offered_the_latest_release_packaged_as_the_asset_named_after_its_text_domain( string $update_uri ): void {
		Updater::register( $this->write_plugin( $this->slug, array( 'Update URI' => $update_uri . $this->slug ) ) );
		$this->stage_latest( $this->release( 'v2.0.0' ) );

		$offer = $this->check_for_updates()->response[ $this->basename() ] ?? null;

		self::assertSame( $this->api_url( 'releases/latest' ), $this->requests[0] );
		self::assertIsObject( $offer );
		self::assertSame( '2.0.0', $offer->new_version );
		self::assertSame( $this->slug, $offer->slug );
		self::assertSame( "https://github.com/acme/$this->slug/releases/tag/v2.0.0", $offer->url );
		self::assertSame( $this->asset_url( 'v2.0.0' ), $offer->package );
	}

	public function test_a_prerelease_install_skips_drafts_and_caches_under_its_own_channel(): void {
		Updater::register( $this->write_plugin( $this->slug, array( 'Version' => '1.1.0-beta.3' ) ) );
		$this->stage_list( array( array( 'draft' => true ) + $this->release( 'v1.2.0-beta.2' ), $this->release( 'v1.2.0-beta.1' ) ) );

		$offer = $this->check_for_updates()->response[ $this->basename() ] ?? null;

		self::assertSame( $this->api_url( 'releases?per_page=10' ), $this->requests[0] );
		self::assertIsObject( $offer );
		self::assertSame( '1.2.0-beta.1', $offer->new_version );
		self::assertIsArray( get_site_transient( "{$this->slug}_github_release_prerelease" ) );
		self::assertFalse( get_site_transient( "{$this->slug}_github_release_stable" ) );
	}

	#[DataProvider( 'prerelease_lists' )]
	public function test_a_prerelease_install_is_offered_the_highest_listed_version( string $installed, array $tags, string $expected ): void {
		Updater::register( $this->write_plugin( $this->slug, array( 'Version' => $installed ) ) );
		$this->stage_list( \array_map( array( $this, 'release' ), $tags ) );

		$offer = $this->check_for_updates()->response[ $this->basename() ] ?? null;

		self::assertIsObject( $offer );
		self::assertSame( $expected, $offer->new_version );
		self::assertSame( $this->asset_url( "v$expected" ), $offer->package );
	}

	#[Group( 'options-table' )]
	public function test_an_up_to_date_install_is_listed_without_an_update_and_its_release_is_cached_for_an_hour(): void {
		Updater::register( $this->write_plugin( $this->slug, array( 'Version' => '2.0.0' ) ) );
		$this->stage_latest( $this->release( 'v2.0.0' ) );

		$updates = $this->check_for_updates();

		self::assertArrayNotHasKey( $this->basename(), $updates->response );
		self::assertSame( '2.0.0', $updates->no_update[ $this->basename() ]->new_version ?? null );
		self::assertEqualsWithDelta( HOUR_IN_SECONDS, $this->cache_lifetime( 'stable' ), 5 );
	}

	#[DataProvider( 'unusable_releases' )]
	#[Group( 'options-table' )]
	public function test_an_unusable_release_offers_nothing_and_is_fetched_again_after_five_minutes( int $latest_status, string $tag = '', ?int $assets = null, int $entry_status = 200, array $requirements = array() ): void {
		Updater::register( $this->write_plugin( $this->slug ) );
		if ( 200 === $latest_status ) {
			$release           = $this->release( $tag );
			$release['assets'] = \array_slice( $release['assets'], 0, $assets );
			$this->stage_latest( $release, '', $requirements );
		} elseif ( 0 !== $latest_status ) {
			$this->stage( $this->api_url( 'releases/latest' ), $latest_status, '' );
		}

		if ( 200 !== $entry_status ) {
			$this->stage( $this->raw_url( $tag ), $entry_status, "$entry_status: Not Found" );
		}

		$updates  = $this->check_for_updates();
		$requests = $this->requests;

		self::assertNotEmpty( $requests );
		self::assertArrayNotHasKey( $this->basename(), $updates->response );
		self::assertArrayNotHasKey( $this->basename(), $updates->no_update );
		self::assertSame( array(), get_site_transient( "{$this->slug}_github_release_stable" ) );
		self::assertEqualsWithDelta( 5 * MINUTE_IN_SECONDS, $this->cache_lifetime( 'stable' ), 5 );

		$this->check_for_updates();
		self::assertSame( $requests, $this->requests );

		update_option( "_site_transient_timeout_{$this->slug}_github_release_stable", \time() - 1 );
		$this->check_for_updates();
		self::assertSame( \array_merge( $requests, $requests ), $this->requests );
	}

	public static function unusable_records(): array {
		return array(
			'no-package'            => array( array( 'version' => '9.0.0' ) ),
			'field-of-another-type' => array(
				array(
					'version' => 9,
					'package' => 'https://github.com/acme/acme/releases/download/v9.0.0/acme.zip',
				),
			),
		);
	}

	#[DataProvider( 'unusable_records' )]
	public function test_an_unusable_cached_record_is_fetched_again( array $record ): void {
		Updater::register( $this->write_plugin( $this->slug ) );
		set_site_transient( "{$this->slug}_github_release_stable", $record, HOUR_IN_SECONDS );
		$this->stage_latest( $this->release( 'v2.0.0' ) );

		$offer = $this->check_for_updates()->response[ $this->basename() ] ?? null;

		self::assertSame( '2.0.0', $offer->new_version ?? null );
		self::assertSame( $this->asset_url( 'v2.0.0' ), get_site_transient( "{$this->slug}_github_release_stable" )['package'] ?? null );
		self::assertCount( 2, $this->requests );
	}

	public function test_a_requirement_past_the_first_8_kb_of_the_entry_file_reads_as_none(): void {
		Updater::register( $this->write_plugin( $this->slug ) );
		$this->stage_latest( $this->release( 'v2.0.0' ) );
		$this->stage( $this->raw_url( 'v2.0.0' ), 200, "<?php\n/**\n * Plugin Name: Acme Updater\n * " . \str_repeat( 'x', 8 * KB_IN_BYTES ) . "\n * Requires PHP: 99\n */\n" );

		$offer = $this->check_for_updates()->response[ $this->basename() ] ?? null;

		self::assertIsObject( $offer );
		self::assertSame( '', $offer->requires_php );
	}

	public function test_another_plugins_check_passes_through_without_a_request(): void {
		Updater::register( $this->write_plugin( $this->slug ) );
		$this->write_plugin( "$this->slug-other" );
		$this->stage_latest( $this->release( 'v2.0.0' ) );

		$updates = $this->check_for_updates();

		self::assertArrayNotHasKey( $this->basename( "$this->slug-other" ), $updates->response );
		self::assertArrayNotHasKey( $this->basename( "$this->slug-other" ), $updates->no_update );
		self::assertSame( array( $this->api_url( 'releases/latest' ), $this->raw_url( 'v2.0.0' ) ), $this->requests );
	}

	public function test_a_check_an_earlier_filter_answered_passes_through_without_a_request(): void {
		Updater::register( $this->write_plugin( $this->slug ) );
		$basename = $this->basename();
		add_filter(
			'update_plugins_github.com',
			static fn ( $update, array $plugin_data, string $plugin_file ): mixed => $basename === $plugin_file ? array( 'version' => '9.9.9' ) : $update,
			9,
			3
		);

		$offer = $this->check_for_updates()->response[ $basename ] ?? null;

		self::assertSame( '9.9.9', $offer->new_version ?? null );
		self::assertSame( array(), $this->requests );
	}

	public function test_two_plugins_never_answer_for_each_other(): void {
		$other = "$this->slug-other";
		Updater::register( $this->write_plugin( $this->slug ) );
		Updater::register( $this->write_plugin( $other ) );
		$this->stage_latest( $this->release( 'v2.0.0' ) );
		$this->stage_latest( $this->release( 'v3.0.0', $other ), $other );

		$updates = $this->check_for_updates();

		self::assertSame( $this->asset_url( 'v2.0.0' ), $updates->response[ $this->basename() ]->package ?? null );
		self::assertSame( $this->asset_url( 'v3.0.0', $other ), $updates->response[ $this->basename( $other ) ]->package ?? null );
		self::assertCount( 4, $this->requests );
	}

	#[DataProvider( 'channel_switches' )]
	public function test_each_channel_caches_separately_so_a_switch_never_serves_the_other_channels_release( string $first_version, string $first_path, string $second_version, string $second_path ): void {
		Updater::register( $this->write_plugin( $this->slug, array( 'Version' => $first_version ) ) );
		$this->stage_release_at( $first_path, $this->release( 'v3.0.0' ) );
		$this->check_for_updates();

		$this->write_plugin( $this->slug, array( 'Version' => $second_version ) );
		$this->stage_release_at( $second_path, $this->release( 'v2.5.0' ) );
		$offer = $this->check_for_updates()->response[ $this->basename() ] ?? null;

		self::assertSame( $this->api_url( $second_path ), $this->requests[2] );
		self::assertIsObject( $offer );
		self::assertSame( '2.5.0', $offer->new_version );
	}

	public function test_details_for_its_own_slug_show_the_cached_release_without_another_request(): void {
		Updater::register(
			$this->write_plugin(
				$this->slug,
				array(
					'Author'     => 'Acme',
					'Plugin URI' => 'https://example.org/acme-updater',
				)
			)
		);
		$requirements = array(
			'Requires at least' => '6.0',
			'Requires PHP'      => '8.1',
			'Tested up to'      => '7.1',
		);
		$release      = array(
			'body_html'    => '<p>Fixes <b>the</b> widget.</p>',
			'published_at' => '2026-11-02T09:30:00Z',
		);
		$this->stage_latest( $release + $this->release( 'v2.0.0' ), '', $requirements );
		$this->check_for_updates();

		$details = plugins_api( 'plugin_information', array( 'slug' => $this->slug ) );

		self::assertIsObject( $details );
		self::assertSame( 'Acme Updater', $details->name );
		self::assertSame( $this->slug, $details->slug );
		self::assertSame( '2.0.0', $details->version );
		self::assertSame( $this->asset_url( 'v2.0.0' ), $details->download_link );
		self::assertSame( '6.0', $details->requires );
		self::assertSame( '8.1', $details->requires_php );
		self::assertSame( '7.1', $details->tested );
		self::assertSame( 'Acme', $details->author );
		self::assertSame( 'https://example.org/acme-updater', $details->homepage );
		self::assertSame( '2026-11-02T09:30:00Z', $details->last_updated );
		self::assertTrue( $details->external );
		self::assertSame( '<p>Fixes <b>the</b> widget.</p>', $details->sections['changelog'] );
		self::assertCount( 2, $this->requests );
		self::assertSame( 'application/vnd.github.html+json', $this->accepts[ $this->api_url( 'releases/latest' ) ] ?? null );
		self::assertSame( array( 'version', 'package', 'url', 'body', 'last_updated', 'requires', 'requires_php', 'tested' ), \array_keys( get_site_transient( "{$this->slug}_github_release_stable" ) ) );
	}

	public function test_details_for_its_own_slug_stay_local_without_a_release(): void {
		Updater::register( $this->write_plugin( $this->slug ) );
		$this->stage( $this->api_url( 'releases/latest' ), 500, '' );

		$details = plugins_api( 'plugin_information', array( 'slug' => $this->slug ) );

		self::assertIsObject( $details );
		self::assertSame( 'Acme Updater', $details->name );
		self::assertSame( $this->slug, $details->slug );
		self::assertSame( '1.0.0', $details->version );
		self::assertTrue( $details->external );
		self::assertObjectNotHasProperty( 'download_link', $details );
		self::assertSame( array(), $details->sections );
	}

	#[DataProvider( 'foreign_details_requests' )]
	public function test_other_details_requests_pass_through_without_a_request( mixed $result, string $action, ?string $slug ): void {
		Updater::register( $this->write_plugin( $this->slug ) );

		$details = apply_filters( 'plugins_api', $result, $action, (object) array( 'slug' => $slug ?? $this->slug ) );

		self::assertSame( $result, $details );
		self::assertSame( array(), $this->requests );
	}

	public function test_a_plugin_without_a_text_domain_is_offered_releases_under_its_folder_name(): void {
		Updater::register( $this->write_plugin( $this->slug, array( 'Text Domain' => '' ) ) );
		$this->stage_latest( $this->release( 'v2.0.0' ) );

		$offer = $this->check_for_updates()->response[ $this->basename() ] ?? null;

		self::assertIsObject( $offer );
		self::assertSame( $this->slug, $offer->slug );
		self::assertSame( $this->asset_url( 'v2.0.0' ), $offer->package );
	}

	public function test_a_plugin_file_outside_a_folder_and_without_a_text_domain_gets_no_updates(): void {
		$plugin_file = WP_PLUGIN_DIR . "/$this->slug.php";
		\file_put_contents( $plugin_file, "<?php\n/**\n * Plugin Name: Acme Updater\n * Version: 1.0.0\n * Update URI: https://github.com/acme/$this->slug\n */\n" );
		try {
			Updater::register( $plugin_file );

			self::assertFalse( apply_filters( 'update_plugins_github.com', false, array(), "$this->slug.php", array() ) );
			self::assertSame( array(), $this->requests );
		} finally {
			wp_delete_file( $plugin_file );
		}
	}

	#[DataProvider( 'plugins_without_updates' )]
	public function test_a_plugin_without_a_github_update_uri_gets_no_updates( array $headers ): void {
		$plugin_file = $this->write_plugin( $this->slug, $headers );

		Updater::register( $plugin_file );

		self::assertFalse( apply_filters( 'update_plugins_github.com', false, get_plugin_data( $plugin_file, false, false ), $this->basename(), array() ) );
		self::assertFalse( apply_filters( 'plugins_api', false, 'plugin_information', (object) array( 'slug' => $this->slug ) ) );
		self::assertSame( array(), $this->requests );
	}

	public function test_details_stop_once_the_update_uri_leaves_github(): void {
		Updater::register( $this->write_plugin( $this->slug ) );
		$this->write_plugin( $this->slug, array( 'Update URI' => "https://gitlab.com/acme/$this->slug" ) );

		self::assertFalse( apply_filters( 'plugins_api', false, 'plugin_information', (object) array( 'slug' => $this->slug ) ) );
		self::assertSame( array(), $this->requests );
	}

	public function test_an_offer_carries_the_release_requirements_and_a_php_floor_never_withholds_it(): void {
		Updater::register( $this->write_plugin( $this->slug ) );
		$requirements = array(
			'Requires at least' => '5.8',
			'Requires PHP'      => '99',
			'Tested up to'      => '7.1',
		);
		$this->stage_latest( $this->release( 'v2.0.0' ), '', $requirements );

		$offer = $this->check_for_updates()->response[ $this->basename() ] ?? null;

		self::assertIsObject( $offer );
		self::assertSame( '5.8', $offer->requires );
		self::assertSame( '99', $offer->requires_php );
		self::assertSame( '7.1', $offer->tested );
	}

	public function test_a_tested_version_that_is_not_a_version_reaches_the_offer_as_it_is(): void {
		Updater::register( $this->write_plugin( $this->slug ) );
		$this->stage_latest( $this->release( 'v2.0.0' ), '', array( 'Tested up to' => '7.1 beta' ) );

		$offer = $this->check_for_updates()->response[ $this->basename() ] ?? null;

		self::assertSame( '7.1 beta', $offer->tested ?? null );
	}

	#[Group( 'options-table' )]
	public function test_an_offer_needing_a_newer_wordpress_is_withheld(): void {
		Updater::register( $this->write_plugin( $this->slug ) );
		$this->stage_latest( $this->release( 'v2.0.0' ), '', array( 'Requires at least' => '99' ) );

		$updates = $this->check_for_updates();

		self::assertArrayNotHasKey( $this->basename(), $updates->response );
		self::assertArrayNotHasKey( $this->basename(), $updates->no_update );
		self::assertEqualsWithDelta( HOUR_IN_SECONDS, $this->cache_lifetime( 'stable' ), 5 );
	}

	public function test_the_configuration_filter_runs_at_check_time_with_the_defaults_and_the_basename(): void {
		Updater::register( $this->write_plugin( $this->slug ) );
		$calls = array();
		add_filter(
			"$this->hook_root/github_updater/config",
			static function ( array $config, string $plugin_basename ) use ( &$calls ): array {
				$calls[] = array( $config, $plugin_basename );
				return $config;
			},
			10,
			2
		);
		$this->stage_latest( $this->release( 'v2.0.0' ) );

		$this->check_for_updates();
		plugins_api( 'plugin_information', array( 'slug' => $this->slug ) );

		$defaults = array(
			'enabled'    => true,
			'repository' => "acme/$this->slug",
			'asset'      => "$this->slug.zip",
			'channel'    => 'stable',
		);
		self::assertSame( \array_fill( 0, 2, array( $defaults, $this->basename() ) ), $calls );
	}

	#[DataProvider( 'unusable_configurations' )]
	public function test_a_disabled_or_unusable_configuration_offers_nothing_and_leaves_details_to_wordpress( \Closure $filter ): void {
		Updater::register( $this->write_plugin( $this->slug ) );
		add_filter( "$this->hook_root/github_updater/config", $filter );
		$this->stage_latest( $this->release( 'v2.0.0' ) );

		$updates = $this->check_for_updates();

		self::assertArrayNotHasKey( $this->basename(), $updates->response );
		self::assertArrayNotHasKey( $this->basename(), $updates->no_update );
		self::assertFalse( apply_filters( 'plugins_api', false, 'plugin_information', (object) array( 'slug' => $this->slug ) ) );
		self::assertSame( array(), $this->requests );
	}

	public function test_a_filtered_repository_asset_and_channel_drive_the_request_the_package_and_the_cache(): void {
		Updater::register( $this->write_plugin( $this->slug ) );
		add_filter(
			"$this->hook_root/github_updater/config",
			static fn (): array => array(
				'repository' => 'acme/elsewhere',
				'asset'      => 'bundle.zip',
				'channel'    => 'prerelease',
			)
		);
		$release           = $this->release( 'v2.0.0-beta.1' );
		$release['assets'] = array(
			array(
				'name'                 => 'bundle.zip',
				'browser_download_url' => 'https://github.com/acme/elsewhere/releases/download/v2.0.0-beta.1/bundle.zip',
			),
		) + $release['assets'];
		$this->stage( 'https://api.github.com/repos/acme/elsewhere/releases?per_page=10', 200, (string) wp_json_encode( array( $release ) ) );
		$this->stage( "https://raw.githubusercontent.com/acme/elsewhere/v2.0.0-beta.1/$this->slug.php", 200, "<?php\n" );

		$offer = $this->check_for_updates()->response[ $this->basename() ] ?? null;

		self::assertSame( 'https://api.github.com/repos/acme/elsewhere/releases?per_page=10', $this->requests[0] );
		self::assertSame( 'https://github.com/acme/elsewhere/releases/download/v2.0.0-beta.1/bundle.zip', $offer->package ?? null );
		self::assertIsArray( get_site_transient( "{$this->slug}_github_release_prerelease" ) );
		self::assertFalse( get_site_transient( "{$this->slug}_github_release_stable" ) );
	}

	public function test_a_private_repository_is_read_through_the_api_with_the_token(): void {
		Updater::register( $this->write_plugin( $this->slug ), 'secret' );
		$this->stage_private( 'v2.0.0', array( 'Requires PHP' => '8.5' ) );

		$offer = $this->check_for_updates()->response[ $this->basename() ] ?? null;

		self::assertSame( array( $this->api_url( 'releases/latest' ), $this->api_url( "contents/$this->slug.php?ref=v2.0.0" ) ), $this->requests );
		self::assertSame( array( 'Bearer secret', 'Bearer secret' ), \array_values( $this->authorizations ) );
		self::assertSame( '2.0.0', $offer->new_version ?? null );
		self::assertSame( '8.5', $offer->requires_php ?? null );
		self::assertSame( $this->api_url( 'releases/assets/7' ), $offer->package ?? null );
		self::assertStringNotContainsString( 'secret', (string) wp_json_encode( array( $offer, get_site_transient( "{$this->slug}_github_release_stable" ) ) ) );
	}

	public function test_a_public_repository_is_read_without_a_token(): void {
		Updater::register( $this->write_plugin( $this->slug ) );
		$this->stage_latest( $this->release( 'v2.0.0' ) );

		$this->check_for_updates();

		self::assertSame( array( null, null ), \array_values( $this->authorizations ) );
	}

	#[DataProvider( 'asset_answers' )]
	public function test_a_private_package_is_downloaded_without_sending_the_token_past_githubs_api( int $status, ?string $location ): void {
		Updater::register( $this->write_plugin( $this->slug ), 'secret' );
		$package = $this->api_url( 'releases/assets/7' );
		$this->stage( $package, $status, 'the zip', \is_null( $location ) ? array() : array( 'location' => $location ) );
		$this->stage( (string) $location, 200, 'the zip' );

		$file = ( new \WP_Upgrader() )->download_package( $package );

		self::assertIsString( $file );
		self::assertSame( 'the zip', \file_get_contents( $file ) );
		wp_delete_file( $file );
		self::assertSame( 'application/octet-stream', $this->accepts[ $package ] );
		self::assertSame( array( $package => 'Bearer secret' ), \array_filter( $this->authorizations ) );
		self::assertSame( \array_filter( array( $package, $location ) ), $this->requests );
	}

	public function test_a_refused_download_fails_with_githubs_answer_and_leaves_no_file(): void {
		Updater::register( $this->write_plugin( $this->slug ), 'expired' );
		$package = $this->api_url( 'releases/assets/7' );
		$this->stage( $package, 401, '{"message":"Bad credentials"}' );

		$error = ( new \WP_Upgrader() )->download_package( $package );

		self::assertInstanceOf( \WP_Error::class, $error );
		self::assertSame( 'GitHub: 401 Unauthorized', $error->get_error_message() );
		self::assertSame( array(), \glob( get_temp_dir() . "$this->slug*" ) );
	}

	public function test_another_plugins_package_is_left_to_wordpress(): void {
		Updater::register( $this->write_plugin( $this->slug ), 'secret' );

		$reply = apply_filters( 'upgrader_pre_download', false, $this->api_url( 'releases/assets/7', 'another' ), new \WP_Upgrader(), array() );

		self::assertFalse( $reply );
		self::assertSame( array(), $this->requests );
	}

	#[DataProvider( 'refusals' )]
	public function test_the_plugins_screen_shows_that_github_refuses_the_token_until_it_accepts_one( string $token, int $status, string $answer ): void {
		Updater::register( $this->write_plugin( $this->slug ), $token );
		$this->stage( $this->api_url( 'releases/latest' ), $status, '{}' );

		$notice = $this->render_notices( 'plugins.php' );
		$again  = $this->render_notices( 'update-core.php' );

		self::assertStringContainsString( "An error occurred while updating Acme Updater: $answer", $notice );
		self::assertSame( $notice, $again );
		self::assertCount( 1, $this->requests );
		self::assertSame( '' === $token ? null : "Bearer $token", $this->authorizations[ $this->requests[0] ] );

		delete_site_transient( "{$this->slug}_github_release_stable" );
		$this->stage_private( 'v2.0.0' );

		self::assertSame( '', $this->render_notices( 'plugins.php' ) );
	}

	#[DataProvider( 'quiet_failures' )]
	public function test_no_notice_shows_without_a_refused_token( ?string $token, int $status, string $screen ): void {
		Updater::register( $this->write_plugin( $this->slug ), $token );
		$this->stage( $this->api_url( 'releases/latest' ), $status, '{}' );
		$this->check_for_updates();

		self::assertSame( '', $this->render_notices( $screen ) );
	}

	public function answer_request( mixed $preempt, array $args, string $url ): mixed {
		if ( \str_starts_with( $url, 'https://api.wordpress.org/plugins/update-check/' ) ) {
			$body = array(
				'plugins'      => array(),
				'translations' => array(),
				'no_update'    => array(),
			);
			return self::response( 200, (string) wp_json_encode( $body ) );
		}

		if ( \in_array( wp_parse_url( $url, \PHP_URL_HOST ), array( 'api.github.com', 'raw.githubusercontent.com', 'release-assets.githubusercontent.com' ), true ) ) {
			$this->requests[]             = $url;
			$this->accepts[ $url ]        = $args['headers']['Accept'] ?? null;
			$this->authorizations[ $url ] = $args['headers']['Authorization'] ?? null;
		}

		if ( true === ( $args['stream'] ?? false ) && isset( $this->responses[ $url ] ) ) {
			\file_put_contents( $args['filename'], $this->responses[ $url ]['body'] );
		}

		return $this->responses[ $url ] ?? new \WP_Error( 'http_request_failed', "Nothing answers $url." );
	}

	protected function release( string $tag, string $slug = '' ): array {
		$slug = '' === $slug ? $this->slug : $slug;
		return array(
			'tag_name' => $tag,
			'draft'    => false,
			'html_url' => "https://github.com/acme/$slug/releases/tag/$tag",
			'body'     => "Notes for $tag.",
			'assets'   => array(
				array(
					'name'                 => 'checksums.txt',
					'browser_download_url' => "https://github.com/acme/$slug/releases/download/$tag/checksums.txt",
				),
				array(
					'name'                 => "$slug.zip",
					'browser_download_url' => $this->asset_url( $tag, $slug ),
				),
			),
		);
	}

	protected function stage( string $url, int $code, string $body, array $headers = array() ): void {
		$this->responses[ $url ] = array( 'headers' => $headers ) + self::response( $code, $body );
	}

	// A private release, whose website address answers nobody and whose owner GitHub spells in its own case.
	protected function stage_private( string $tag, array $requirements = array() ): void {
		$release              = $this->release( $tag );
		$release['assets'][1] = array(
			'id'  => 7,
			'url' => \str_replace( '/acme/', '/Acme/', $this->api_url( 'releases/assets/7' ) ),
		) + $release['assets'][1];
		$this->stage_latest( $release, '', $requirements );
		$this->responses[ $this->api_url( "contents/$this->slug.php?ref=$tag" ) ] = $this->responses[ $this->raw_url( $tag ) ];
		unset( $this->responses[ $this->raw_url( $tag ) ] );
	}

	protected function render_notices( string $screen ): string {
		wp_set_current_user( 1 );
		$previous           = $GLOBALS['pagenow'] ?? null;
		$GLOBALS['pagenow'] = $screen; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- The updater reads the screen from it.
		\ob_start();
		do_action( 'all_admin_notices' );
		$notices            = (string) \ob_get_clean();
		$GLOBALS['pagenow'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- Put back.
		wp_set_current_user( 0 );

		return $notices;
	}

	protected function stage_latest( array $release, string $slug = '', array $requirements = array() ): void {
		$this->stage( $this->api_url( 'releases/latest', $slug ), 200, (string) wp_json_encode( $release ) );
		$this->stage_entry_file( $release['tag_name'], $slug, $requirements );
	}

	protected function api_url( string $path, string $slug = '' ): string {
		return 'https://api.github.com/repos/acme/' . ( '' === $slug ? $this->slug : $slug ) . "/$path";
	}

	protected function raw_url( string $tag, string $slug = '' ): string {
		$slug = '' === $slug ? $this->slug : $slug;
		return "https://raw.githubusercontent.com/acme/$slug/$tag/$slug.php";
	}

	protected function stage_list( array $releases ): void {
		$this->stage( $this->api_url( 'releases?per_page=10' ), 200, (string) wp_json_encode( $releases ) );
		foreach ( $releases as $release ) {
			$this->stage_entry_file( $release['tag_name'] );
		}
	}

	protected function stage_release_at( string $path, array $release ): void {
		'releases/latest' === $path ? $this->stage_latest( $release ) : $this->stage_list( array( $release ) );
	}

	protected function stage_entry_file( string $tag, string $slug = '', array $requirements = array() ): void {
		$lines = array( 'Plugin Name: Acme Updater' );
		foreach ( $requirements as $name => $value ) {
			$lines[] = "$name: $value";
		}

		$this->stage( $this->raw_url( $tag, $slug ), 200, "<?php\n/**\n * " . \implode( "\n * ", $lines ) . " */\n" );
	}

	protected function asset_url( string $tag, string $slug = '' ): string {
		$slug = '' === $slug ? $this->slug : $slug;
		return "https://github.com/acme/$slug/releases/download/$tag/$slug.zip";
	}

	protected function basename( string $slug = '' ): string {
		$slug = '' === $slug ? $this->slug : $slug;
		return "$slug/$slug.php";
	}

	protected function write_plugin( string $slug, array $headers = array() ): string {
		$headers += array(
			'Plugin Name' => 'Acme Updater',
			'Version'     => '1.0.0',
			'Text Domain' => $slug,
			'Update URI'  => "https://github.com/acme/$slug",
		);

		$plugin_file = $this->write_plugin_file( WP_PLUGIN_DIR, $slug, $headers );
		wp_clean_plugins_cache( false );

		return $plugin_file;
	}

	protected function check_for_updates(): object {
		$plugins = array();
		foreach ( $this->plugin_files as $plugin_file ) {
			$plugins[ plugin_basename( $plugin_file ) ] = get_plugin_data( $plugin_file, false, false );
		}

		wp_cache_set( 'plugins', array( '' => $plugins ), 'plugins' ); // Otherwise WordPress reads the whole plugins folder, where a mutation run's other processes add and remove plugins.
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();

		$updates = get_site_transient( 'update_plugins' );
		self::assertIsObject( $updates );

		return $updates;
	}

	protected function cache_lifetime( string $channel ): int {
		return (int) get_option( "_site_transient_timeout_{$this->slug}_github_release_$channel" ) - \time();
	}

	protected static function response( int $code, string $body ): array {
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}
}
