<?php declare( strict_types=1 );

namespace Acme\PersonaSettings;

use Acme\PersonaSettings\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Acme\PersonaSettings\Scoped\Tiparna\Framework\Core\Infrastructure\Logging\ErrorLogLogger;
use Acme\PersonaSettings\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Acme\PersonaSettings\Scoped\Tiparna\Framework\Settings\EditScreen\Hosts\PostMetaBox;
use Acme\PersonaSettings\Scoped\Tiparna\Framework\Settings\EditScreen\ObjectForm;
use Acme\PersonaSettings\Scoped\Tiparna\Framework\Settings\Option\OptionsPage;

\defined( 'ABSPATH' ) || exit;

/**
 * Registers the plugin's settings page and its form on the post edit screen.
 *
 * @since   1.0.0
 * @version 1.0.0
 */
final class Plugin {
	// region METHODS

	/**
	 * Builds the plugin's identity and registers the settings page, the form and the notices of the form's rejections.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @return  void
	 */
	public function boot(): void {
		$identity = new PluginIdentity( ACME_PS_FILE, Settings::SLUG, Settings::PREFIX );
		$notices  = new AdminNotices( $identity, new ErrorLogLogger( $identity ) );
		$notices->register_hooks();

		new OptionsPage( $identity, Settings::PREFIX, new Settings() )->register_hooks();
		new ObjectForm( $identity, Settings::PREFIX . '_details', new Details(), new PostMetaBox( array( 'post' ) ), $notices )->register_hooks();
	}

	// endregion
}
