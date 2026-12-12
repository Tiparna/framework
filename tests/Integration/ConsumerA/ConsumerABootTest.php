<?php declare( strict_types=1 );

namespace DeepWebSolutions\Framework\Tests\Integration\ConsumerA;

use DeepWebSolutions\Framework\Tests\Integration\Support\CreatesUsersTrait;
use DeepWebSolutions\Framework\Tests\Integration\Support\InstallsConsumersTrait;
use DeepWebSolutions\Framework\Tests\Integration\Support\ProductFixturesTrait;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class ConsumerABootTest extends TestCase {
	use CreatesUsersTrait;
	use InstallsConsumersTrait;
	use ProductFixturesTrait;

	public function test_the_plugin_boots_and_its_components_register_their_hooks(): void {
		$plugin  = $this->install_consumer( 'consumer-a', 'acme-consumer-a' );
		$request = $this->consumer_request( 'GET', 'index.php', $this->make_user( 'acme_ca_admin', 'administrator' ), array( 'activate' => $plugin ) );

		self::assertNull( $request['died'] );
		self::assertStringContainsString( 'id="wpfooter"', $request['body'] );
		self::assertSame( 'succeeded', $request['records']['consumer_a']['status'] );
		self::assertSame( 1, $request['records']['consumer_a']['boot_succeeded'] );
		self::assertTrue( $request['records']['export_hooked'] );
		self::assertFalse( $request['records']['unloaded_include'] );
	}

	public function test_a_gated_subtree_is_skipped_and_its_children_never_load(): void {
		$plugin  = $this->install_consumer( 'consumer-a', 'acme-consumer-a' );
		$request = $this->consumer_request( 'GET', 'index.php', $this->make_user( 'acme_ca_admin', 'administrator' ), array( 'activate' => $plugin ) );

		self::assertSame( array( 'Acme\\ConsumerA\\Reports\\Reports', 'Acme\\ConsumerA\\FaultInjector' ), $request['records']['consumer_a']['skipped'] );
		self::assertFalse( $request['records']['reports_page_class'] );
	}

	public function test_the_product_edit_screen_shows_the_plugins_tab(): void {
		$product = $this->make_product();
		$plugin  = $this->install_consumer( 'consumer-a', 'acme-consumer-a' );
		$request = $this->consumer_request( 'GET', "post.php?post={$product->get_id()}&action=edit", $this->make_user( 'acme_ca_admin', 'administrator' ), array( 'activate' => $plugin ) );

		self::assertNull( $request['died'] );
		self::assertStringContainsString( 'id="acme_ca_packing_product_data"', $request['body'] );
		self::assertStringContainsString( 'Packing note', $request['body'] );
	}
}
