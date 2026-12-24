<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\Support;

use Infection\StreamWrapper\IncludeInterceptor;
use PHPUnit\Framework\Attributes\After;
use Tiparna\Framework\Tests\Support\RunsProcessesTrait;

trait RunsAdminRequestsTrait {
	use RunsProcessesTrait;

	protected array $session_cookies = array();
	protected array $session_tokens  = array();

	// Each request runs in its own PHP process, and the processes share an opcache file cache, so WordPress and WooCommerce compile once per run. A request records no error or, given $fatal, the one fatal error whose message holds it.
	protected function admin_request( string $method, string $path, int $user_id, string $fixture, mixed $spec, array $post = array(), ?string $fatal = null ): array {
		$file  = (string) \strtok( $path, '?' );
		$query = array();
		\parse_str( (string) \parse_url( $path, \PHP_URL_QUERY ), $query );
		$result = (string) \tempnam( \sys_get_temp_dir(), 'acme-request-' );

		// Timestamp checks keep a rewritten file fresh, since no file younger than two seconds is cached, and recorded warnings replay a cached file's compile-time deprecations to the request's error handler.
		$command = array(
			\PHP_BINARY,
			'-dopcache.enable_cli=1',
			'-dopcache.file_cache=' . TIPARNA_FRAMEWORK_OPCACHE,
			'-dopcache.file_cache_only=1',
			'-dopcache.validate_timestamps=1',
			'-dopcache.file_update_protection=2',
			'-dopcache.record_warnings=1',
			__DIR__ . '/admin-request.php',
		);

		list( , $body, $stderr ) = self::run_process(
			$command,
			input: \serialize( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- The request process reads it.
				array(
					'method'  => $method,
					'host'    => (string) \parse_url( home_url(), \PHP_URL_HOST ) . ( \is_int( \parse_url( home_url(), \PHP_URL_PORT ) ) ? ':' . \parse_url( home_url(), \PHP_URL_PORT ) : '' ),
					'uri'     => '/wp-admin/' . $path,
					'file'    => $file,
					'get'     => $query,
					'post'    => $post,
					'cookies' => 0 === $user_id ? array() : $this->get_session_cookies( $user_id ),
					'fixture' => $fixture,
					'spec'    => $spec,
					'result'  => $result,
					'mutant'  => \class_exists( IncludeInterceptor::class, false ) ? \array_map( new \ReflectionClass( IncludeInterceptor::class )->getStaticPropertyValue( ... ), array( 'intercept', 'replacement' ) ) : array(), // The source file that Infection swaps in this process, and its replacement.
				)
			)
		);

		$outcome = \unserialize( (string) \file_get_contents( $result ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- The request process wrote it.
		\unlink( $result );
		self::assertIsArray( $outcome, $stderr . $body );
		if ( \is_null( $fatal ) ) {
			self::assertSame( array(), $outcome['errors'], $stderr );
		} else {
			self::assertCount( 1, $outcome['errors'], $stderr );
			self::assertStringContainsString( $fatal, $outcome['errors'][0] );
		}

		wp_cache_flush_runtime(); // The request wrote through WordPress, so only this process's copies are stale, and a persistent store keeps what the next request reads.
		return $outcome + array( 'body' => $body );
	}

	protected function get_session_cookies( int $user_id ): array {
		if ( ! isset( $this->session_cookies[ $user_id ] ) ) {
			$expiration                        = \time() + DAY_IN_SECONDS;
			$token                             = \WP_Session_Tokens::get_instance( $user_id )->create( $expiration );
			$this->session_tokens[ $user_id ]  = $token;
			$this->session_cookies[ $user_id ] = array(
				AUTH_COOKIE      => wp_generate_auth_cookie( $user_id, $expiration, 'auth', $token ),
				LOGGED_IN_COOKIE => wp_generate_auth_cookie( $user_id, $expiration, 'logged_in', $token ),
			);
		}

		return $this->session_cookies[ $user_id ];
	}

	#[After]
	protected function destroy_session_tokens(): void {
		foreach ( $this->session_tokens as $user_id => $token ) {
			\WP_Session_Tokens::get_instance( $user_id )->destroy( $token );
		}
	}
}
