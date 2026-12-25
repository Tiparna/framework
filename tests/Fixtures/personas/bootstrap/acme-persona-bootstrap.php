<?php declare( strict_types=1 );
/**
 * Registers the plugin's updater and, once the site meets its floors, shows that it is running, showing a notice where its bootstrap package is missing.
 *
 * Plugin Name:       Acme Persona Bootstrap
 * Description:       Shows an admin notice, gated on its floors and updated from GitHub by the bootstrap package alone.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Acme
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Update URI:        https://github.com/acme/acme-persona-bootstrap
 * Text Domain:       acme-persona-bootstrap
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @package Acme\PersonaBootstrap
 */

defined( 'ABSPATH' ) || exit;

$acme_pb_bootstrap = __DIR__ . '/vendor-prefixed/tiparna/framework-bootstrap/load.php';
if ( ! is_readable( $acme_pb_bootstrap ) ) { // The floor gate lives in the bootstrap package, so nothing built may load without it.
	add_action(
		'all_admin_notices',
		static function (): void {
			if ( current_user_can( 'activate_plugins' ) ) {
				printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html__( 'Acme Persona Bootstrap is missing some of its files, so its features stay off until the plugin is reinstalled.', 'acme-persona-bootstrap' ) );
			}
		}
	);
	return;
}

require_once $acme_pb_bootstrap;
Acme\PersonaBootstrap\Scoped\Tiparna\Framework\Bootstrap\Updater::register( __FILE__ ); // Before the floor gate, so a release that lowers the floors still reaches a site below them.
if ( ! Acme\PersonaBootstrap\Scoped\Tiparna\Framework\Bootstrap\Requirements::check_floors( __FILE__ ) ) {
	return;
}

add_action(
	'all_admin_notices',
	static function (): void {
		Acme\PersonaBootstrap\Scoped\Tiparna\Framework\Bootstrap\AdminNotice::print( esc_html__( 'Acme Persona Bootstrap is running.', 'acme-persona-bootstrap' ), array( 'type' => 'info' ) );
	}
);
