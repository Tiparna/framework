<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\WooCommerce;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Core\PluginIdentity;
use Tiparna\Framework\Tests\Integration\Support\CreatesUsersTrait;
use Tiparna\Framework\Tests\Integration\Support\ProvidesRequirementFixturesTrait;
use Tiparna\Framework\WooCommerce\WooCommerceRequirement;

#[CoversClass( WooCommerceRequirement::class )]
final class WooCommerceRequirementTest extends TestCase {
	use CreatesUsersTrait;
	use ProvidesRequirementFixturesTrait;

	// Data providers run in every environment, WooCommerce's or not, so the installed version is resolved in the test.
	public static function met_floors(): array {
		return array(
			'at-the-floor'        => array( 'installed' ),
			'below-the-installed' => array( '11.2' ),
			'no-header'           => array( null ),
		);
	}

	#[DataProvider( 'met_floors' )]
	public function test_woocommerce_meeting_the_floor_passes_and_nobody_sees_a_notice( ?string $floor ): void {
		$headers = \is_null( $floor ) ? array() : array( 'WC requires at least' => 'installed' === $floor ? WC_VERSION : $floor );

		self::assertTrue( WooCommerceRequirement::check( new PluginIdentity( $this->write_plugin( $headers + array( 'Requires Plugins' => 'woocommerce' ) ), 'acme-shop', 'acme' ) ) );
		self::assertSame( '', $this->render_all_admin_notices( $this->create_user( 'acme_requirement_admin', 'administrator' ) ) );
	}

	public function test_woocommerce_below_the_floor_fails_and_only_users_who_can_activate_plugins_are_told_to_update_it(): void {
		$plugin_file = $this->write_plugin(
			array(
				'WC requires at least' => '99.1',
				'Requires Plugins'     => 'woocommerce',
			)
		);

		self::assertFalse( WooCommerceRequirement::check( new PluginIdentity( $plugin_file, 'acme-shop', 'acme' ) ) );

		$notice = \Dom\HTMLDocument::createFromString( $this->render_all_admin_notices( $this->create_user( 'acme_requirement_admin', 'administrator' ) ), \LIBXML_NOERROR )->querySelector( '.notice.notice-error' );
		self::assertNotNull( $notice );
		self::assertSame( 'Acme Shop needs WooCommerce 99.1 or later, so its features stay off until WooCommerce is updated.', \trim( $notice->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertSame( '', $this->render_all_admin_notices( $this->create_user( 'acme_requirement_editor', 'editor' ) ) );
	}

	public function test_the_notice_prints_the_plugins_name_and_floor_as_text(): void {
		$plugin_file = $this->write_plugin(
			array(
				'Plugin Name'          => 'Acme <b>Shop</b>',
				'WC requires at least' => '99.1<i>',
			)
		);
		WooCommerceRequirement::check( new PluginIdentity( $plugin_file, 'acme-shop', 'acme' ) );

		$notice = \Dom\HTMLDocument::createFromString( $this->render_all_admin_notices( $this->create_user( 'acme_requirement_admin', 'administrator' ) ), \LIBXML_NOERROR )->querySelector( '.notice.notice-error' );

		// WordPress core strips tags from the plugin's name, while the header's version reaches the notice as written.
		self::assertNotNull( $notice );
		self::assertSame( 'Acme Shop needs WooCommerce 99.1<i> or later, so its features stay off until WooCommerce is updated.', \trim( $notice->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertNull( $notice->querySelector( 'b, i' ) );
	}

	public function test_a_failed_check_reads_translations_only_when_the_notice_renders(): void {
		$plugin_file  = $this->write_plugin( array( 'WC requires at least' => '99.1' ) );
		$translations = 0;
		add_filter(
			'gettext_tiparna-framework',
			static function ( string $translation ) use ( &$translations ): string {
				++$translations;
				return $translation;
			}
		);

		WooCommerceRequirement::check( new PluginIdentity( $plugin_file, 'acme-shop', 'acme' ) );
		self::assertSame( 0, $translations );

		$this->render_all_admin_notices( $this->create_user( 'acme_requirement_admin', 'administrator' ) );
		self::assertGreaterThan( 0, $translations );
	}
}
