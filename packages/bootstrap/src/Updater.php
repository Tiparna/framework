<?php declare( strict_types=1 );

namespace Tiparna\Framework\Bootstrap;

\defined( 'ABSPATH' ) || exit;

/**
 * Offers a plugin's GitHub releases through WordPress's own update screens.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-type Config array{repository: string, asset: string, channel: 'stable'|'prerelease', slug: string, name: string, version: string, author: string, homepage: string, file: string, token: string|null}
 * @phpstan-type Release array{version: string, package: string, url: string, body: string, last_updated: string, requires: string, requires_php: string, tested: string}
 */
final class Updater {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	protected function __construct() {}

	// endregion

	// region METHODS

	/**
	 * Offers the plugin's GitHub releases as updates, and answers its "View details" request, while its Update URI points at github.com.
	 *
	 * With a token it reads a private repository, and while GitHub refuses that token, the Plugins and Updates screens say so. The token is sent to GitHub's API alone and stored nowhere.
	 *
	 * The Update URI is read whenever WordPress asks, so the updater answers nothing once it points elsewhere. A release that needs a newer WordPress is not offered, because WordPress's automatic updates check only the PHP requirement.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string      $plugin_file The path to the plugin's entry file.
	 * @param   string|null $token       Optional. The token that reads the plugin's private repository, where an empty one counts as refused, so a site that lacks it says so. Default is null, for a public repository.
	 *
	 * @return  void
	 */
	public static function register( string $plugin_file, ?string $token = null ): void {
		$basename = plugin_basename( $plugin_file );
		$access   = array( 'token' => $token ); // PHP prints a string argument into its stack traces, but not what an array holds.
		add_filter(
			'update_plugins_github.com',
			static function ( $update, $plugin_data, $file ) use ( $plugin_file, $basename, $access ) {
				if ( $basename !== $file || false !== $update ) {
					return $update;
				}

				$config = self::get_updater_config( $plugin_file, $access );
				if ( \is_null( $config ) ) {
					return false;
				}

				$release = self::get_release( $config );
				if ( \is_null( $release ) || ! is_wp_version_compatible( $release['requires'] ) ) {
					return false;
				}

				return array(
					'slug'         => $config['slug'],
					'version'      => $release['version'],
					'url'          => $release['url'],
					'package'      => $release['package'],
					'requires'     => $release['requires'],
					'requires_php' => $release['requires_php'],
					'tested'       => $release['tested'],
				);
			},
			10,
			3
		);

		add_filter(
			'plugins_api',
			static function ( $result, $action, $args ) use ( $plugin_file, $access ) {
				if ( false !== $result || 'plugin_information' !== $action || ! \is_object( $args ) ) {
					return $result;
				}

				$config = self::get_updater_config( $plugin_file, $access );
				if ( \is_null( $config ) || ( $args->slug ?? null ) !== $config['slug'] ) {
					return $result;
				}

				// Without a release the answer stays local, since WordPress would describe whichever plugin holds the slug on wordpress.org.
				$information = array(
					'name'     => $config['name'],
					'slug'     => $config['slug'],
					'version'  => $config['version'],
					'author'   => $config['author'],
					'homepage' => $config['homepage'],
					'sections' => array(), // WordPress's details screen reads the sections without a guard.
				);

				$release = self::get_release( $config );
				if ( ! \is_null( $release ) ) {
					$information = array(
						'version'       => $release['version'],
						'download_link' => $release['package'],
						'requires'      => $release['requires'],
						'requires_php'  => $release['requires_php'],
						'tested'        => $release['tested'],
						'last_updated'  => $release['last_updated'],
						'sections'      => array( 'changelog' => $release['body'] ), // GitHub renders the notes as HTML, which WordPress's details screen passes through kses.
					) + $information;
				}

				return (object) $information;
			},
			10,
			3
		);

		if ( \is_null( $token ) ) {
			return;
		}

		add_filter(
			'upgrader_pre_download',
			static function ( $reply, $package ) use ( $plugin_file, $access ) {
				if ( false !== $reply || ! \is_string( $package ) ) {
					return $reply;
				}

				$config = self::get_updater_config( $plugin_file, $access );
				return \is_null( $config ) || 0 !== \strpos( $package, "https://api.github.com/repos/{$config['repository']}/releases/assets/" ) ? $reply : self::download_asset( $package, $config );
			},
			10,
			2
		);

		add_action(
			'all_admin_notices',
			static function () use ( $plugin_file, $access ): void {
				$config = \in_array( $GLOBALS['pagenow'] ?? '', array( 'plugins.php', 'update-core.php' ), true ) ? self::get_updater_config( $plugin_file, $access ) : null;
				if ( \is_null( $config ) ) {
					return;
				}

				self::get_release( $config ); // Fetches again once the cached refusal has expired, so the notice stays for as long as GitHub refuses.
				$cached = get_site_transient( self::get_transient_name( $config ) );
				if ( \is_array( $cached ) && \is_int( $cached['refused'] ?? null ) ) {
					AdminNotice::print( esc_html( \sprintf( __( 'An error occurred while updating %1$s: %2$s' ), $config['name'], self::describe_status( $cached['refused'] ) ) ) ); // phpcs:ignore WordPress.WP.I18n -- WordPress's own text, since the package ships no translations.
				}
			}
		);
	}

	// endregion

	// region HELPERS

	/**
	 * Returns the plugin's updater configuration, after its configuration filter, with the plugin's identity, or null when its Update URI does not point at github.com, updates are off or the configuration is unusable.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string                    $plugin_file The path to the plugin's entry file.
	 * @param   array{token: string|null} $access      The token register() was given, which the filter does not see.
	 *
	 * @return  Config|null
	 */
	protected static function get_updater_config( string $plugin_file, array $access ): ?array {
		if ( ! \function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$headers = get_plugin_data( $plugin_file, false, false ); // WordPress reads a missing Text Domain as the plugin's folder name.
		$slug    = $headers['TextDomain'];
		// WordPress reads the Update URI header from 5.8, and names the update hook after the host of the sanitized URI, which gains a scheme when it has none.
		$uri = wp_parse_url( esc_url_raw( $headers['UpdateURI'] ?? '' ) );
		if ( '' === $slug || ! \is_array( $uri ) || 'github.com' !== ( $uri['host'] ?? '' ) ) {
			return null;
		}

		$defaults = array(
			'enabled'    => true,
			'repository' => \trim( $uri['path'] ?? '', '/' ),
			'asset'      => "$slug.zip",
			'channel'    => false === \strpos( $headers['Version'], '-' ) ? 'stable' : 'prerelease',
		);

		/**
		 * Filters the GitHub updater's configuration for the plugin whose text domain, in snake case, roots the hook name.
		 *
		 * A key the filter leaves out keeps its default.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   array{enabled: bool, repository: string, asset: string, channel: 'stable'|'prerelease'} $config          Whether updates are offered, the owner/name repository, the release asset's file name, and the channel, by default 'prerelease' where the installed version holds a hyphen, as 2.1.0-rc.1 does, and 'stable' otherwise: 'stable' follows the latest release, 'prerelease' the highest of the ten newest releases.
		 * @param   string                                                                                  $plugin_basename The plugin's basename.
		 */
		$config = apply_filters( \str_replace( '-', '_', $slug ) . '/github_updater/config', $defaults, plugin_basename( $plugin_file ) );
		if ( ! \is_array( $config ) ) {
			return null;
		}

		$config += $defaults;
		if ( true !== $config['enabled'] || ! \is_string( $config['repository'] ) || 1 !== \preg_match( '#^[\w.-]+/[\w.-]+$#D', $config['repository'] )
			|| ! \is_string( $config['asset'] ) || '' === $config['asset'] || ! \in_array( $config['channel'], array( 'stable', 'prerelease' ), true ) ) {
			return null;
		}

		return array(
			'repository' => $config['repository'],
			'asset'      => $config['asset'],
			'channel'    => $config['channel'],
			'slug'       => $slug,
			'name'       => $headers['Name'],
			'version'    => $headers['Version'],
			'author'     => $headers['Author'],
			'homepage'   => $headers['PluginURI'],
			'file'       => \basename( $plugin_file ),
			'token'      => $access['token'],
		);
	}

	/**
	 * Returns the name of the site transient that caches the channel's release.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Config $config The plugin's updater configuration.
	 *
	 * @return  string
	 */
	protected static function get_transient_name( array $config ): string {
		return "{$config['slug']}_github_release_{$config['channel']}";
	}

	/**
	 * Returns the channel's newest release when its asset and the requirements of its tagged entry file are usable, from the plugin's cache while it holds one and otherwise from GitHub, or null.
	 *
	 * A failed fetch or an unusable release is cached as empty, or as the status with which GitHub refused a token, so update checks back off from a failing API. GitHub's release list is not ordered by version, so the prerelease channel takes the highest version among the ten it lists first, stable releases included.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Config $config The plugin's updater configuration.
	 *
	 * @return  Release|null
	 */
	protected static function get_release( array $config ): ?array {
		$transient = self::get_transient_name( $config );
		$cached    = get_site_transient( $transient );
		if ( \is_array( $cached ) && ( array() === $cached || isset( $cached['refused'] ) ) ) {
			return null;
		}

		$cached_release = self::read_release( $cached );
		if ( ! \is_null( $cached_release ) ) {
			return $cached_release;
		}

		$api      = "https://api.github.com/repos/{$config['repository']}/";
		$response = wp_remote_get( $api . ( 'prerelease' === $config['channel'] ? 'releases?per_page=10' : 'releases/latest' ), array( 'headers' => self::get_request_headers( $config, 'application/vnd.github.html+json' ) ) );
		$status   = (int) wp_remote_retrieve_response_code( $response );
		$releases = 200 === $status ? \json_decode( wp_remote_retrieve_body( $response ), true ) : null;

		$candidates = \is_array( $releases ) && 'prerelease' === $config['channel'] ? $releases : array( $releases );
		$newest     = array();
		$tag        = '';
		$version    = '';
		foreach ( $candidates as $candidate ) {
			if ( ! \is_array( $candidate ) || true === ( $candidate['draft'] ?? false ) || ! \is_string( $candidate['tag_name'] ?? null ) ) {
				continue;
			}

			$candidate_version = \ltrim( $candidate['tag_name'], 'v' );
			// PHP's version_compare() orders only these labels below their release as their names say, and misorders others, such as 'pre', 'patch' or 'Beta'.
			if ( 1 !== \preg_match( '/^\d+(?:\.\d+)*(?:-(?:dev|alpha|beta|rc)(?:\.?\d+)?)?$/', $candidate_version ) ) {
				continue;
			}

			// GitHub's prerelease flag is set by hand, so a suffixed tag can be the latest release.
			if ( 'stable' === $config['channel'] && false !== \strpos( $candidate_version, '-' ) ) {
				continue;
			}

			if ( '' === $version || \version_compare( $candidate_version, $version, '>' ) ) {
				$newest  = $candidate;
				$tag     = $candidate['tag_name'];
				$version = $candidate_version;
			}
		}

		$package = null;
		foreach ( \is_array( $newest['assets'] ?? null ) ? $newest['assets'] : array() as $asset ) {
			if ( \is_array( $asset ) && ( $asset['name'] ?? null ) === $config['asset'] ) {
				$package = $asset['browser_download_url'] ?? null;
				if ( ! \is_null( $config['token'] ) ) { // GitHub's website takes no token, and the API address it lists spells the owner its own way, which the download would not recognize.
					$package = \is_int( $asset['id'] ?? null ) ? "{$api}releases/assets/{$asset['id']}" : null;
				}
				break;
			}
		}

		$release    = null;
		$entry_file = null;
		if ( ! \is_null( $package ) ) {
			$ref        = \rawurlencode( $tag );
			$response   = \is_null( $config['token'] )
				? wp_remote_get( "https://raw.githubusercontent.com/{$config['repository']}/$ref/{$config['file']}" ) // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Reads the release's plugin headers, never served to visitors, and does not count toward the API's limit for requests without a token.
				: wp_remote_get( "{$api}contents/{$config['file']}?ref=$ref", array( 'headers' => self::get_request_headers( $config, 'application/vnd.github.raw+json' ) ) );
			$status     = (int) wp_remote_retrieve_response_code( $response );
			$entry_file = 200 === $status ? wp_remote_retrieve_body( $response ) : null;
		}

		if ( ! \is_null( $entry_file ) ) {
			// WordPress's get_file_data() reads only paths, so the fetched entry file is parsed with the same pattern.
			$entry_file   = \str_replace( "\r", "\n", \substr( $entry_file, 0, 8 * KB_IN_BYTES ) );
			$headers      = array(
				'requires'     => 'Requires at least',
				'requires_php' => 'Requires PHP',
				'tested'       => 'Tested up to',
			);
			$requirements = array();
			foreach ( $headers as $field => $header ) {
				$requirements[ $field ] = 1 === \preg_match( '/^(?:[ \t]*<\?(?:php)?)?[ \t\/*#@]*' . \preg_quote( $header, '/' ) . ':(.*)$/mi', $entry_file, $match ) ? \trim( (string) \preg_replace( '/\s*(?:\*\/|\?>).*/', '', $match[1] ) ) : '';
			}

			// WordPress prints the PHP requirement unescaped on its details screen, so a requirement that is not a version makes the release unusable, while the tested version passes through core's kses.
			$checked = \array_diff_key( $requirements, array( 'tested' => true ) );
			if ( \preg_grep( '/^(?:\d+(?:\.\d+)*)?$/', $checked ) === $checked ) {
				$release = self::read_release(
					array(
						'version'      => $version,
						'package'      => $package,
						'url'          => $newest['html_url'] ?? null,
						'body'         => $newest['body_html'] ?? '',
						'last_updated' => $newest['published_at'] ?? '',
					) + $requirements
				);
			}
		}

		$is_refused = ! \is_null( $config['token'] ) && 400 <= $status && 500 > $status; // GitHub answers 404 for a private repository that the token does not reach.
		set_site_transient( $transient, $release ?? ( $is_refused ? array( 'refused' => $status ) : array() ), \is_null( $release ) ? 5 * MINUTE_IN_SECONDS : HOUR_IN_SECONDS );
		return $release;
	}

	/**
	 * Returns the value as a release record, with an empty string for each missing or null field, or null when it has no package or a field of another type.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $value The candidate record.
	 *
	 * @return  Release|null
	 */
	protected static function read_release( $value ): ?array {
		if ( ! \is_array( $value ) ) {
			return null;
		}

		$release = array();
		foreach ( array( 'version', 'package', 'url', 'body', 'last_updated', 'requires', 'requires_php', 'tested' ) as $field ) {
			$release[ $field ] = $value[ $field ] ?? '';
			if ( ! \is_string( $release[ $field ] ) ) {
				return null;
			}
		}

		return '' === $release['package'] ? null : $release;
	}

	/**
	 * Returns the headers of a request to GitHub's API, with the plugin's token where it has one.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Config $config The plugin's updater configuration.
	 * @param   string $accept The media type to ask for.
	 *
	 * @return  array<string, string>
	 */
	protected static function get_request_headers( array $config, string $accept ): array {
		return array( 'Accept' => $accept ) + ( '' === (string) $config['token'] ? array() : array( 'Authorization' => "Bearer {$config['token']}" ) );
	}

	/**
	 * Downloads a private repository's release asset and returns the path to the temporary file, or an error.
	 *
	 * GitHub's API answers with the file or with a signed address on its file storage. WordPress sends a request's headers along to wherever it is redirected, so the signed address is fetched in a request of its own, which carries no token.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $url    The asset's API address.
	 * @param   Config $config The plugin's updater configuration.
	 *
	 * @return  string|\WP_Error
	 */
	protected static function download_asset( string $url, array $config ) {
		$file     = wp_tempnam( $config['asset'] );
		$response = wp_safe_remote_get(
			$url,
			array(
				'headers'     => self::get_request_headers( $config, 'application/octet-stream' ),
				'timeout'     => 300, // As long as WordPress gives a package.
				'redirection' => 0,
				'stream'      => true,
				'filename'    => $file,
			)
		);
		$status   = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 === $status ) {
			return $file;
		}

		wp_delete_file( $file );
		$location = wp_remote_retrieve_header( $response, 'location' );
		if ( \is_string( $location ) && '' !== $location ) {
			return download_url( $location );
		}

		return is_wp_error( $response ) ? $response : new \WP_Error( 'http_error', self::describe_status( $status ) );
	}

	/**
	 * Returns GitHub's answer as a short text, such as "GitHub: 401 Unauthorized".
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $status The HTTP status.
	 *
	 * @return  string
	 */
	protected static function describe_status( int $status ): string {
		return \trim( "GitHub: $status " . get_status_header_desc( $status ) );
	}

	// endregion
}
