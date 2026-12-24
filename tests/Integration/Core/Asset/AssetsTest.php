<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\Core\Asset;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Core\Asset\Assets;
use Tiparna\Framework\Core\PluginIdentity;

#[CoversClass( Assets::class )]
final class AssetsTest extends TestCase {
	protected const string PLUGIN_FILE = __DIR__ . '/../../../Fixtures/Core/acme-boot.php';

	protected const string SCRIPT = 'acme-assets-script';

	protected const string STYLE = 'acme-assets-style';

	#[\Override]
	protected function tearDown(): void {
		wp_deregister_script( self::SCRIPT );
		wp_deregister_style( self::STYLE );
	}

	public function test_a_script_registers_with_the_given_and_its_build_s_script_dependencies_and_its_build_s_version_and_translations(): void {
		self::assertTrue( new Assets( new PluginIdentity( self::PLUGIN_FILE, 'acme-plugin', 'acme' ) )->register_script( self::SCRIPT, 'assets/build/editor.js', array( 'jquery', 'wp-blocks' ), array( 'in_footer' => true ) ) );

		$script = wp_scripts()->registered[ self::SCRIPT ];
		self::assertSame( plugin_dir_url( self::PLUGIN_FILE ) . 'assets/build/editor.js', $script->src );
		self::assertSame( array( 'jquery', 'wp-blocks', 'wp-i18n' ), $script->deps );
		self::assertSame( 'a1b2c3', $script->ver );
		self::assertSame( 1, $script->extra['group'] ?? null );
		self::assertSame( 'acme-plugin', $script->textdomain );
		self::assertSame( plugin_dir_path( self::PLUGIN_FILE ) . 'languages', $script->translations_path );
	}

	public function test_a_style_registers_with_the_given_dependencies_its_build_s_version_and_a_right_to_left_variant(): void {
		self::assertTrue( new Assets( new PluginIdentity( self::PLUGIN_FILE, 'acme-plugin', 'acme' ) )->register_style( self::STYLE, 'assets/build/editor.css', array( 'wp-components' ) ) );

		$style = wp_styles()->registered[ self::STYLE ];
		self::assertSame( plugin_dir_url( self::PLUGIN_FILE ) . 'assets/build/editor.css', $style->src );
		self::assertSame( array( 'wp-components' ), $style->deps );
		self::assertSame( 'a1b2c3', $style->ver );
		self::assertSame( 'replace', $style->extra['rtl'] ?? null );
	}

	public function test_a_style_without_a_right_to_left_file_keeps_its_own_file_on_right_to_left_sites(): void {
		self::assertTrue( new Assets( new PluginIdentity( self::PLUGIN_FILE, 'acme-plugin', 'acme' ) )->register_style( self::STYLE, 'assets/build/vendor.css' ) );

		self::assertArrayNotHasKey( 'rtl', wp_styles()->registered[ self::STYLE ]->extra );
	}

	public function test_the_style_chunk_of_an_entry_takes_the_entry_s_version(): void {
		self::assertTrue( new Assets( new PluginIdentity( self::PLUGIN_FILE, 'acme-plugin', 'acme' ) )->register_style( self::STYLE, 'assets/build/style-editor.css' ) );

		self::assertSame( 'a1b2c3', wp_styles()->registered[ self::STYLE ]->ver );
	}

	public function test_the_stylesheet_of_an_entry_named_like_a_style_chunk_takes_its_own_version(): void {
		self::assertTrue( new Assets( new PluginIdentity( self::PLUGIN_FILE, 'acme-plugin', 'acme' ) )->register_style( self::STYLE, 'assets/build/style-guide.css' ) );

		self::assertSame( 'd4e5f6', wp_styles()->registered[ self::STYLE ]->ver );
	}

	public function test_a_stylesheet_without_an_asset_file_is_versioned_by_its_modification_time(): void {
		self::assertTrue( new Assets( new PluginIdentity( self::PLUGIN_FILE, 'acme-plugin', 'acme' ) )->register_style( self::STYLE, 'assets/build/vendor.css' ) );

		self::assertSame( (string) \filemtime( plugin_dir_path( self::PLUGIN_FILE ) . 'assets/build/vendor.css' ), wp_styles()->registered[ self::STYLE ]->ver );
	}

	public function test_a_script_named_like_a_style_chunk_takes_no_entry_s_asset_file(): void {
		self::assertTrue( new Assets( new PluginIdentity( self::PLUGIN_FILE, 'acme-plugin', 'acme' ) )->register_script( self::SCRIPT, 'assets/build/style-editor.js' ) );

		$script = wp_scripts()->registered[ self::SCRIPT ];
		self::assertSame( array(), $script->deps );
		self::assertSame( (string) \filemtime( plugin_dir_path( self::PLUGIN_FILE ) . 'assets/build/style-editor.js' ), $script->ver );
	}

	public function test_a_script_built_without_an_asset_file_registers_without_dependencies_or_translations_at_its_modification_time(): void {
		self::assertTrue( new Assets( new PluginIdentity( self::PLUGIN_FILE, 'acme-plugin', 'acme' ) )->register_script( self::SCRIPT, 'assets/build/vendor.js' ) );

		$script = wp_scripts()->registered[ self::SCRIPT ];
		self::assertSame( array(), $script->deps );
		self::assertNull( $script->textdomain );
		self::assertSame( (string) \filemtime( plugin_dir_path( self::PLUGIN_FILE ) . 'assets/build/vendor.js' ), $script->ver );
	}

	public function test_a_handle_registered_elsewhere_keeps_its_script_and_gains_no_translations(): void {
		wp_register_script( self::SCRIPT, 'https://example.com/other.js', array(), '1', true );

		self::assertFalse( new Assets( new PluginIdentity( self::PLUGIN_FILE, 'acme-plugin', 'acme' ) )->register_script( self::SCRIPT, 'assets/build/editor.js' ) );
		self::assertSame( 'https://example.com/other.js', wp_scripts()->registered[ self::SCRIPT ]->src );
		self::assertNull( wp_scripts()->registered[ self::SCRIPT ]->textdomain );
	}
}
