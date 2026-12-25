<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\WooCommerce;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Core\PluginIdentity;
use Tiparna\Framework\Tests\Integration\Support\CreatesUsersTrait;
use Tiparna\Framework\Tests\Integration\Support\ProvidesRequirementFixturesTrait;
use Tiparna\Framework\WooCommerce\WooCommerceRequirement;

#[CoversClass( WooCommerceRequirement::class )]
#[Group( 'without-woocommerce' )]
final class WooCommerceRequirementWithoutWooCommerceTest extends TestCase {
	use CreatesUsersTrait;
	use ProvidesRequirementFixturesTrait;

	public function test_a_missing_woocommerce_fails_and_only_users_who_can_activate_plugins_see_wordpress_cores_dependency_message(): void {
		self::assertFalse( \defined( 'WC_VERSION' ) );
		$plugin_file = $this->write_plugin(
			array(
				'WC requires at least' => '11.2',
				'Requires Plugins'     => 'woocommerce',
			)
		);

		self::assertFalse( WooCommerceRequirement::check( new PluginIdentity( $plugin_file, 'acme-shop', 'acme' ) ) );

		// On a network, only a super admin can activate plugins unless the network enables the plugins menu.
		$super_admin = $this->create_user( 'acme_requirement_super_admin', 'administrator' );
		grant_super_admin( $super_admin );
		$html  = $this->render_all_admin_notices( $super_admin );
		$error = validate_plugin_requirements( plugin_basename( $plugin_file ) );
		revoke_super_admin( $super_admin );

		self::assertInstanceOf( \WP_Error::class, $error );
		self::assertSame( 'plugin_missing_dependencies', $error->get_error_code() );
		$expected = wp_get_admin_notice(
			$error->get_error_message(),
			array(
				'type'           => 'error',
				'paragraph_wrap' => false,
			)
		);
		self::assertSame( wp_kses_post( $expected ), $html );
		self::assertSame( '', $this->render_all_admin_notices( $this->create_user( 'acme_requirement_admin', 'administrator' ) ) );
	}
}
