<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\WooCommerce\EditScreen\Stores;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Core\Shared\Exception\InvalidArgumentException;
use Tiparna\Framework\Tests\Integration\Support\InterceptsQueriesTrait;
use Tiparna\Framework\Tests\Integration\Support\IsolatesHooksTrait;
use Tiparna\Framework\Tests\Integration\Support\IsolatesStorageTrait;
use Tiparna\Framework\Tests\Integration\WooCommerce\EditScreen\OrderFixturesTrait;
use Tiparna\Framework\WooCommerce\EditScreen\Stores\OrderMetaStore;

#[CoversClass( OrderMetaStore::class )]
final class OrderMetaStoreTest extends TestCase {
	use InterceptsQueriesTrait;
	use IsolatesHooksTrait;
	use IsolatesStorageTrait;
	use OrderFixturesTrait;

	#[DataProvider( 'order_storages' )]
	public function test_only_the_keys_the_order_has_are_returned_with_their_stored_values( string $storage ): void {
		$this->use_order_storage( $storage );
		$order = $this->create_order(
			array(
				"_{$this->prefix}_text"  => 'stored',
				"_{$this->prefix}_empty" => '',
				"_{$this->prefix}_list"  => array(),
			)
		);

		$values = new OrderMetaStore()->get_values( $order->get_id(), array( "_{$this->prefix}_text", "_{$this->prefix}_empty", "_{$this->prefix}_list", "_{$this->prefix}_absent" ) );

		self::assertSame(
			array(
				"_{$this->prefix}_text"  => 'stored',
				"_{$this->prefix}_empty" => '',
				"_{$this->prefix}_list"  => array(),
			),
			$values
		);
	}

	public function test_the_stored_value_is_read_past_woocommerces_view_filter(): void {
		$order = $this->create_order( array( "_{$this->prefix}_text" => 'stored' ) );
		add_filter( "woocommerce_order_get__{$this->prefix}_text", static fn (): string => 'filtered' );

		self::assertSame( array( "_{$this->prefix}_text" => 'stored' ), new OrderMetaStore()->get_values( $order->get_id(), array( "_{$this->prefix}_text" ) ) );
	}

	#[DataProvider( 'order_storages' )]
	public function test_values_are_stored_as_given_text_backslashes_included( string $storage ): void {
		$this->use_order_storage( $storage );
		$order = $this->create_order( array( "_{$this->prefix}_text" => 'old' ) );

		new OrderMetaStore()->update_values(
			$order->get_id(),
			array(
				"_{$this->prefix}_text" => 'O\'Brien C:\\dir',
				"_{$this->prefix}_list" => array( 'red', 'teal' ),
			)
		);

		self::assertSame( array( 'O\'Brien C:\\dir' ), $this->order_meta( $order->get_id(), "_{$this->prefix}_text" ) );
		self::assertSame( array( array( 'red', 'teal' ) ), $this->order_meta( $order->get_id(), "_{$this->prefix}_list" ) );
	}

	public static function storages_and_unstorable_values(): array {
		$object = (object) array( 'path' => 'C:\\reports' );
		return array(
			'order-tables-object'        => array( 'hpos', $object ),
			'order-tables-nested-object' => array( 'hpos', array( 'red', array( $object ) ) ),
			'posts-table-object'         => array( 'posts', $object ),
			'posts-table-nested-object'  => array( 'posts', array( 'red', array( $object ) ) ),
		);
	}

	#[DataProvider( 'storages_and_unstorable_values' )]
	public function test_a_value_holding_anything_but_scalars_null_and_arrays_throws_before_any_key_is_written( string $storage, mixed $value ): void {
		$this->use_order_storage( $storage );
		$order = $this->create_order();

		try {
			new OrderMetaStore()->update_values(
				$order->get_id(),
				array(
					"_{$this->prefix}_first" => 'Written first.',
					"_{$this->prefix}_value" => $value,
				)
			);
			self::fail( 'The store wrote a value it cannot keep.' );
		} catch ( InvalidArgumentException $exception ) {
			self::assertStringContainsString( "_{$this->prefix}_value", $exception->getMessage() );
		}

		self::assertSame( array(), $this->order_meta( $order->get_id(), "_{$this->prefix}_first" ) );
		self::assertSame( array(), $this->order_meta( $order->get_id(), "_{$this->prefix}_value" ) );
	}

	#[DataProvider( 'order_storages' )]
	public function test_a_stored_empty_value_survives_a_round_trip( string $storage ): void {
		$this->use_order_storage( $storage );
		$order = $this->create_order();
		$store = new OrderMetaStore();

		$store->update_values(
			$order->get_id(),
			array(
				"_{$this->prefix}_empty" => '',
				"_{$this->prefix}_list"  => array(),
			)
		);
		wp_cache_flush_runtime();

		self::assertSame(
			array(
				"_{$this->prefix}_empty" => '',
				"_{$this->prefix}_list"  => array(),
			),
			$store->get_values( $order->get_id(), array( "_{$this->prefix}_empty", "_{$this->prefix}_list" ) )
		);
	}

	#[DataProvider( 'order_storages' )]
	public function test_an_unchanged_value_counts_as_stored_and_a_failed_write_returns_an_error( string $storage ): void {
		$this->use_order_storage( $storage );
		$order  = $this->create_order();
		$store  = new OrderMetaStore();
		$values = array(
			'123'                   => 5,
			"_{$this->prefix}_off"  => false,
			"_{$this->prefix}_none" => null,
			"_{$this->prefix}_list" => array( 'red', 5 ),
		);

		self::assertTrue( $store->update_values( $order->get_id(), $values ) );
		self::assertTrue( $store->update_values( $order->get_id(), $values ) );

		$this->fail_queries( 'teal' );
		$failed = $store->update_values( $order->get_id(), array( "_{$this->prefix}_list" => array( 'teal' ) ) );

		self::assertInstanceOf( \WP_Error::class, $failed );
		self::assertSame( 'Some of the values could not be saved. Try again.', $failed->get_error_message() );
	}

	public function test_a_deleted_order_returns_an_error(): void {
		$stored = new OrderMetaStore()->update_values( \PHP_INT_MAX, array( "_{$this->prefix}_text" => 'new' ) );

		self::assertInstanceOf( \WP_Error::class, $stored );
		self::assertSame( 'The values were not saved, because the order no longer exists.', $stored->get_error_message() );
	}

	#[DataProvider( 'order_storages' )]
	public function test_an_integer_like_key_keeps_one_row_through_repeated_writes( string $storage ): void {
		$this->use_order_storage( $storage );
		$order = $this->create_order();
		$store = new OrderMetaStore();

		$store->update_values(
			$order->get_id(),
			array(
				'123' => 'first',
				'-9'  => 'first',
			)
		);
		$store->update_values(
			$order->get_id(),
			array(
				'123' => 'second',
				'-9'  => 'second',
			)
		);

		self::assertSame( array( 'second' ), $this->order_meta( $order->get_id(), '123' ) );
		self::assertSame( array( 'second' ), $this->order_meta( $order->get_id(), '-9' ) );
	}

	#[DataProvider( 'order_storages' )]
	public function test_a_write_saves_the_order_once_so_its_update_hook_sees_the_values( string $storage ): void {
		$this->use_order_storage( $storage );
		$order = $this->create_order();
		$seen  = array();
		add_action(
			'woocommerce_update_order',
			function ( int $order_id ) use ( &$seen ): void {
				$seen[] = wc_get_order( $order_id )->get_meta( "_{$this->prefix}_b", true, 'edit' );
			}
		);

		new OrderMetaStore()->update_values(
			$order->get_id(),
			array(
				"_{$this->prefix}_a" => 'one',
				"_{$this->prefix}_b" => 'two',
			)
		);

		self::assertSame( array( 'two' ), $seen );
	}
}
