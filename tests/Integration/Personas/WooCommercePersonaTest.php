<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\Personas;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Tests\Integration\Support\CreatesUsersTrait;
use Tiparna\Framework\Tests\Integration\Support\InstallsConsumersTrait;
use Tiparna\Framework\Tests\Integration\Support\SerializesFormsTrait;

#[CoversNothing]
final class WooCommercePersonaTest extends TestCase {
	use CreatesUsersTrait;
	use InstallsConsumersTrait;
	use SerializesFormsTrait;

	protected int $admin;
	protected array $spec;

	#[\Override]
	protected function setUp(): void {
		$this->admin = $this->create_user( 'acme_pw_admin', 'administrator' );
		$this->spec  = array( 'activate' => $this->install_consumer( 'personas/woocommerce', 'acme-persona-woocommerce' ) );
	}

	public function test_the_settings_tab_saves_its_field_through_woocommerce_and_logs_the_save_under_the_plugin_s_source(): void {
		$path = 'admin.php?page=wc-settings&tab=acme_pw';
		$data = self::serialize_form( $this->consumer_request( 'GET', $path, $this->admin, $this->spec )['body'], 'form#mainform', array( 'acme_pw_default_box' => 'Large' ) ) + array( 'save' => 'Save changes' );

		$saved = $this->consumer_request( 'POST', $path, $this->admin, $this->spec, $data );

		self::assertSame( 'Large', get_option( 'acme_pw_default_box' ) );
		self::assertContains( array( 'info', 'The packing settings were saved.', 'acme-persona-woocommerce' ), $saved['records']['logs'] ?? array() );
	}

	public function test_the_product_data_tab_saves_its_field_on_the_product_through_the_edit_form(): void {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Acme box' );
		$product->save();

		try {
			$data = self::serialize_form( $this->consumer_request( 'GET', "post.php?post={$product->get_id()}&action=edit", $this->admin, $this->spec )['body'], 'form#post', array( '_acme_pw_box' => 'Small' ) ) + array( 'save' => 'Update' );
			$this->consumer_request( 'POST', 'post.php', $this->admin, $this->spec, $data );

			self::assertSame( 'Small', wc_get_product( $product->get_id() )?->get_meta( '_acme_pw_box' ) );
		} finally {
			$product->delete( true );
		}
	}

	public function test_the_order_box_saves_its_field_on_the_order_through_the_edit_screen(): void {
		$order = wc_create_order();

		try {
			$path = "admin.php?page=wc-orders&action=edit&id={$order->get_id()}";
			$data = self::serialize_form( $this->consumer_request( 'GET', $path, $this->admin, $this->spec )['body'], 'form#order', array( 'acme_pw[_acme_pw_box]' => 'Small' ) ) + array( 'save' => 'Update' );
			$this->consumer_request( 'POST', $path, $this->admin, $this->spec, $data );
			wp_cache_flush();

			self::assertSame( 'Small', wc_get_order( $order->get_id() )?->get_meta( '_acme_pw_box' ) );
		} finally {
			$order->delete( true );
		}
	}

	public function test_a_consenting_uninstall_removes_the_plugin_s_options_and_product_meta(): void {
		update_option( 'acme_pw_default_box', 'Large' );
		update_option( 'acme_pw_delete_data', 'yes' );
		$product = new \WC_Product_Simple();
		$product->update_meta_data( '_acme_pw_box', 'Small' );
		$product->save();

		try {
			$request = $this->consumer_request( 'GET', 'index.php', $this->admin, array( 'uninstall' => $this->spec['activate'] ) );

			self::assertTrue( $request['records']['deleted'] );
			self::assertFalse( get_option( 'acme_pw_default_box' ) );
			self::assertFalse( get_option( 'acme_pw_delete_data' ) );
			self::assertSame( '', get_post_meta( $product->get_id(), '_acme_pw_box', true ) );
		} finally {
			$product->delete( true );
		}
	}
}
