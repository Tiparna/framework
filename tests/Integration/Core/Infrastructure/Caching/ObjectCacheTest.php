<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\Core\Infrastructure\Caching;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Core\Infrastructure\Caching\ObjectCache;
use Tiparna\Framework\Core\Shared\Exception\InvalidArgumentException;
use Tiparna\Framework\Tests\Integration\Support\IsolatesHooksTrait;
use Tiparna\Framework\Tests\Integration\Support\IsolatesStorageTrait;
use Tiparna\Framework\Tests\Support\RunsProcessesTrait;

#[CoversClass( ObjectCache::class )]
final class ObjectCacheTest extends TestCase {
	use IsolatesHooksTrait;
	use IsolatesStorageTrait;
	use RunsProcessesTrait;

	public static function invalid_regions(): array {
		return array(
			'uppercase'        => array( 'Cache' ),
			'colon'            => array( 'acme:cache' ),
			'space'            => array( 'acme cache' ),
			'dot'              => array( 'acme.cache' ),
			'trailing-newline' => array( "cache\n" ),
		);
	}

	#[DataProvider( 'invalid_regions' )]
	public function test_a_region_that_makes_the_group_no_lowercase_identifier_is_rejected( string $region ): void {
		$this->expectException( InvalidArgumentException::class );

		new ObjectCache( $this->identity, $region );
	}

	// The prefix, an underscore and the region fill the group's 64 characters.
	public function test_a_group_past_64_characters_is_rejected(): void {
		$this->expectException( InvalidArgumentException::class );

		new ObjectCache( $this->identity, \str_repeat( 'r', 64 - \strlen( $this->prefix ) ) );
	}

	public function test_a_valid_group_is_accepted(): void {
		$dashed  = new ObjectCache( $this->identity, 'cache-2' );
		$longest = new ObjectCache( $this->identity, \str_repeat( 'r', 63 - \strlen( $this->prefix ) ) );

		self::assertTrue( $dashed->set( 'key', 'Dashed.' ) );
		self::assertTrue( $longest->set( 'key', 'Longest.' ) );
		self::assertSame( array( 'Dashed.', 'Longest.' ), array( $dashed->get( 'key' ), $longest->get( 'key' ) ) );
	}

	public function test_an_entry_is_stored_under_the_hash_of_its_key_with_the_salt_it_was_written_under(): void {
		$this->cache()->set( 'key', array( 'a' => 1 ) );

		self::assertSame(
			array(
				'value'      => maybe_serialize( array( 'a' => 1 ) ),
				'generation' => wp_cache_get( 'last_changed', $this->group() ),
			),
			wp_cache_get( \md5( 'key' ), $this->group() )
		);
	}

	#[Group( 'redis' )]
	public function test_an_entry_is_stored_in_redis_as_its_salt_and_one_key_named_by_its_hash(): void {
		self::expect_redis();

		$this->cache()->set( 'key', 'Value.' );

		self::assertEqualsCanonicalizing( array( self::redis_key( 'last_changed', $this->group() ), self::redis_key( \md5( 'key' ), $this->group() ) ), self::redis()->keys( self::redis_key( '*', $this->group() ) ) );
	}

	public function test_a_key_named_last_changed_leaves_the_salt_alone(): void {
		$cache = $this->cache();
		$cache->set( 'other', 'Other.' );
		$salt = wp_cache_get( 'last_changed', $this->group() );

		$cache->set( 'last_changed', 'Value.' );

		self::assertSame( $salt, wp_cache_get( 'last_changed', $this->group() ) );
		self::assertSame( 'Other.', $cache->get( 'other' ) );
	}

	// Redis reports -1 for a key without a lifetime.
	public static function lifetimes(): array {
		return array(
			'null-until-evicted' => array( null, -1 ),
			'seconds'            => array( 120, 120 ),
			'hours-interval'     => array( new \DateInterval( 'PT2H' ), 7200 ),
		);
	}

	#[DataProvider( 'lifetimes' )]
	#[Group( 'redis' )]
	public function test_an_entry_reaches_redis_with_its_lifetime( null|int|\DateInterval $ttl, int $seconds ): void {
		self::expect_redis();
		$cache = $this->cache();

		$cache->set( 'key', 'Value.', $ttl );
		$cache->setMultiple( array( 'other' => 'Value.' ), $ttl );

		self::assertSame( array( $seconds, $seconds ), array( self::redis()->ttl( self::redis_key( \md5( 'key' ), $this->group() ) ), self::redis()->ttl( self::redis_key( \md5( 'other' ), $this->group() ) ) ) );
	}

	public function test_only_the_first_read_starts_the_salt(): void {
		$fired = $this->record_last_changed();
		$cache = $this->cache();

		$cache->getMultiple( array( 'key' ) );
		self::assertSame( array( array( $this->group(), false ) ), $fired->getArrayCopy() );

		$cache->get( 'key' );
		$cache->has( 'key' );
		$cache->set( 'key', 'Value.' );
		$cache->setMultiple( array( 'other' => 'Value.' ) );
		$cache->set( 'more', 'Value.' );

		self::assertSame( array( array( $this->group(), false ) ), $fired->getArrayCopy() );
	}

	public static function unusable_salts(): array {
		return array(
			'empty'   => array( '' ),
			'integer' => array( 5 ),
			'array'   => array( array( 'token' ) ),
		);
	}

	#[DataProvider( 'unusable_salts' )]
	public function test_a_salt_holding_no_non_empty_string_reads_as_none_and_is_replaced( mixed $stored ): void {
		wp_cache_set( 'last_changed', $stored, $this->group() );
		wp_cache_set(
			\md5( 'key' ),
			array(
				'value'      => 'Value.',
				'generation' => $stored,
			),
			$this->group()
		);
		$cache = $this->cache();

		self::assertSame( 'Default.', $cache->get( 'key', 'Default.' ) );
		self::assertTrue( $cache->set( 'other', 'Other.' ) );
		self::assertTrue( $cache->setMultiple( array( 'more' => 'More.' ) ) );
		self::assertIsString( wp_cache_get( 'last_changed', $this->group() ) );
		self::assertNotSame( '', wp_cache_get( 'last_changed', $this->group() ) );
		self::assertSame( 'Other.', $cache->get( 'other' ) );
		self::assertSame( 'More.', $cache->get( 'more' ) );
	}

	public function test_a_first_batch_write_starts_the_salt(): void {
		$fired = $this->record_last_changed();
		$cache = $this->cache();

		self::assertTrue( $cache->setMultiple( array( 'key' => 'Value.' ) ) );

		self::assertSame( array( array( $this->group(), false ) ), $fired->getArrayCopy() );
		self::assertSame( 'Value.', $cache->get( 'key' ) );
	}

	public function test_clearing_fires_the_last_changed_action_and_stores_a_random_salt(): void {
		$fired = $this->record_last_changed();
		$cache = $this->cache();
		$cache->set( 'key', 'Value.' );
		$salt = wp_cache_get( 'last_changed', $this->group() );

		self::assertTrue( $cache->clear() );
		$first = wp_cache_get( 'last_changed', $this->group() );
		self::assertTrue( $cache->clear() );
		$second = wp_cache_get( 'last_changed', $this->group() );

		self::assertMatchesRegularExpression( '/\A[0-9a-f]{16}\z/', $first );
		self::assertMatchesRegularExpression( '/\A[0-9a-f]{16}\z/', $second );
		self::assertNotSame( $first, $second );
		self::assertSame(
			array(
				array( $this->group(), false ),
				array( $this->group(), $salt ),
				array( $this->group(), $first ),
			),
			$fired->getArrayCopy()
		);
		self::assertFalse( $cache->has( 'key' ) );
	}

	// Putting the previous time back acts as microtime() returning the same value within one microsecond.
	public function test_a_clear_whose_last_changed_time_repeats_still_makes_every_entry_miss(): void {
		$cache = $this->cache();
		$cache->set( 'key', 'Value.' );
		add_action( 'wp_cache_set_last_changed', static fn ( string $group, string $time, mixed $previous ): bool => wp_cache_set( 'last_changed', $previous, $group ), 10, 3 );

		self::assertTrue( $cache->clear() );

		self::assertFalse( $cache->has( 'key' ) );
	}

	public function test_another_callers_last_changed_change_clears_the_cache(): void {
		$cache = $this->cache();
		$cache->clear();
		$cache->set( 'key', 'Value.' );

		wp_cache_set_last_changed( $this->group() );

		self::assertFalse( $cache->has( 'key' ) );
	}

	public function test_clearing_leaves_stale_entries_for_the_object_cache_to_evict(): void {
		$cache = $this->cache();
		$cache->set( 'key', 'Value.' );
		$entry = wp_cache_get( \md5( 'key' ), $this->group() );

		self::assertTrue( $cache->clear() );

		self::assertSame( $entry, wp_cache_get( \md5( 'key' ), $this->group() ) );
	}

	// Another request clears the cache between this one's miss and its write, and the last read is a third request's.
	#[Group( 'redis' )]
	public function test_a_value_worked_out_before_another_process_clears_never_reads_as_new(): void {
		self::expect_redis();
		$cache = $this->cache();
		self::assertNull( $cache->get( 'key' ) );
		list( $exit_code, , $errors ) = self::run_process( array( 'wp', 'cache', 'set', 'last_changed', 'cleared', $this->group() ), ABSPATH );
		self::assertSame( 0, $exit_code, $errors );

		$cache->set( 'key', 'Old.' );
		wp_cache_flush_runtime();

		self::assertNull( $cache->get( 'key' ) );
	}

	// The SQLite drop-in answers a key it read missing from memory for the rest of the request, after another process stored it.
	public function test_a_delete_removes_an_entry_another_process_stored_after_this_one_read_it_missing(): void {
		$cache = $this->cache();
		$cache->set( 'other', 'Value.' );
		self::assertFalse( $cache->has( 'key' ) );
		list( $exit_code, , $errors ) = self::run_process( array( 'wp', 'eval', \sprintf( "wp_cache_set( '%s', 'Stored.', '%s' );", \md5( 'key' ), $this->group() ) ), ABSPATH );
		self::assertSame( 0, $exit_code, $errors );

		self::assertTrue( $cache->delete( 'key' ) );
		self::assertFalse( wp_cache_get( \md5( 'key' ), $this->group(), true ) );
	}

	// Each call reads the salt and the entries from Redis, as the next request does with its runtime cache empty.
	public static function commands(): array {
		return array(
			'empty-batches' => array(
				false,
				static function ( ObjectCache $cache ): void {
					$cache->getMultiple( array() );
					$cache->setMultiple( array() );
					$cache->deleteMultiple( array() );
				},
				array(),
			),
			'batch-read'    => array(
				true,
				static fn ( ObjectCache $cache ): iterable => $cache->getMultiple( array( 'a', 'b', 'c' ) ),
				array(
					'get'  => 1,
					'mget' => 1,
				),
			),
			'batch-delete'  => array(
				true,
				static fn ( ObjectCache $cache ): bool => $cache->deleteMultiple( array( 'a', 'b' ) ),
				array(
					'del'  => 2,
					'mget' => 1,
				),
			),
		);
	}

	#[DataProvider( 'commands' )]
	#[Group( 'redis' )]
	public function test_a_new_cache_sends_redis_only_the_commands_its_call_needs( bool $seeded, \Closure $call, array $commands ): void {
		self::expect_redis();
		if ( $seeded ) {
			$this->cache()->setMultiple(
				array(
					'a' => 'A.',
					'b' => 'B.',
				)
			);
		}

		wp_cache_flush_runtime();

		$before = self::redis_commands();
		$call( $this->cache() );

		self::assertSame( $commands, self::commands_since( $before ) );
	}

	protected function cache(): ObjectCache {
		return new ObjectCache( $this->identity, 'cache' );
	}

	protected function group(): string {
		return "{$this->prefix}_cache";
	}

	protected function record_last_changed(): \ArrayObject {
		$fired = new \ArrayObject();
		add_action(
			'wp_cache_set_last_changed',
			static function ( string $group, string $time, mixed $previous ) use ( $fired ): void {
				$fired[] = array( $group, $previous );
			},
			10,
			3
		);

		return $fired;
	}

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
