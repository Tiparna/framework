<?php declare( strict_types=1 );

namespace DeepWebSolutions\Framework\Tests\Integration\Support;

trait ReachesRedisTrait {
	protected static function expect_redis(): void {
		self::assertTrue( \method_exists( $GLOBALS['wp_object_cache'], 'redis_status' ) && $GLOBALS['wp_object_cache']->redis_status(), 'The test runs behind the Redis drop-in.' );
	}

	protected static function redis(): object {
		return $GLOBALS['wp_object_cache']->redis_instance();
	}

	protected static function redis_key( string $name, string $group ): string {
		return $GLOBALS['wp_object_cache']->build_key( $name, $group );
	}

	protected static function redis_commands(): array {
		\preg_match_all( '/^cmdstat_(\w+):calls=(\d+),/m', (string) self::redis()->executeRaw( array( 'INFO', 'commandstats' ) ), $stats );

		return \array_combine( $stats[1], \array_map( 'intval', $stats[2] ) );
	}

	protected static function commands_since( array $before ): array {
		$sent = array();
		foreach ( self::redis_commands() as $command => $calls ) {
			if ( 'info' !== $command && ( $before[ $command ] ?? 0 ) !== $calls ) {
				$sent[ $command ] = $calls - ( $before[ $command ] ?? 0 );
			}
		}
		\ksort( $sent );

		return $sent;
	}
}
