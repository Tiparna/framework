<?php declare( strict_types=1 );

namespace Tiparna\Framework\Tests\Integration\Core;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tiparna\Framework\Core\PluginIdentity;
use Tiparna\Framework\Core\PluginRequirements;
use Tiparna\Framework\Tests\Integration\Support\CreatesUsersTrait;
use Tiparna\Framework\Tests\Integration\Support\ProvidesRequirementFixturesTrait;

#[CoversClass( PluginRequirements::class )]
final class PluginRequirementsTest extends TestCase {
	use CreatesUsersTrait;
	use ProvidesRequirementFixturesTrait;

	public function test_met_requirements_pass_and_nobody_sees_a_notice(): void {
		self::assertTrue( PluginRequirements::check( new PluginIdentity( $this->write_plugin( array() ), 'acme-shop', 'acme' ), array( 'Acme Core 2.0' => true ) ) );
		self::assertSame( '', $this->render_all_admin_notices( $this->create_user( 'acme_requirement_admin', 'administrator' ) ) );
	}

	public function test_each_unmet_requirement_is_named_as_text_to_users_who_can_activate_plugins(): void {
		$requirements = array(
			'Acme Core 2.0'          => false,
			'PHP extension mbstring' => true,
			'setting <b>uploads</b>' => false,
		);

		self::assertFalse( PluginRequirements::check( new PluginIdentity( $this->write_plugin( array() ), 'acme-shop', 'acme' ), $requirements ) );

		$notice = \Dom\HTMLDocument::createFromString( $this->render_all_admin_notices( $this->create_user( 'acme_requirement_admin', 'administrator' ) ), \LIBXML_NOERROR )->querySelector( '.notice.notice-error' );
		self::assertSame( 'Acme Shop needs Acme Core 2.0, setting <b>uploads</b>, so its features stay off until that is available.', \trim( (string) $notice?->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertSame( '', $this->render_all_admin_notices( $this->create_user( 'acme_requirement_editor', 'editor' ) ) );
	}
}
