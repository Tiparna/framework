<?php declare( strict_types=1 );
/**
 * Once the site meets the plugin's floors, loads its autoloader and functions, boots it on plugins_loaded and unschedules its jobs on deactivation, showing a notice where its bootstrap package is missing.
 *
 * Plugin Name:       Acme Persona Core
 * Description:       Adds a greeting shortcode and stores its settings by a migration, built on the core package alone.
 * Version:           1.0.0
 * Requires at least: 7.2
 * Requires PHP:      8.5
 * Author:            Acme
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       acme-persona-core
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @package Acme\PersonaCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * The path of the plugin's main file.
 *
 * @api
 *
 * @since   1.0.0
 * @version 1.0.0
 */
define( 'ACME_PC_FILE', __FILE__ );

$acme_pc_bootstrap = __DIR__ . '/vendor-prefixed/tiparna/framework-bootstrap/load.php';
if ( ! is_readable( $acme_pc_bootstrap ) ) { // The floor gate lives in the bootstrap package, so nothing built may load without it.
	add_action(
		'all_admin_notices',
		static function (): void {
			if ( current_user_can( 'activate_plugins' ) ) {
				printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html__( 'Acme Persona Core is missing some of its files, so its features stay off until the plugin is reinstalled.', 'acme-persona-core' ) );
			}
		}
	);
	return;
}

require_once $acme_pc_bootstrap;
if ( ! Acme\PersonaCore\Scoped\Tiparna\Framework\Bootstrap\Requirements::check_floors( __FILE__ ) ) {
	return;
}

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/functions.php';

add_action(
	'plugins_loaded',
	static function (): void {
		acme_pc_plugin()->boot();
	},
	15
);
register_deactivation_hook(
	__FILE__,
	static function (): void {
		acme_pc_plugin()->deactivate();
	}
);
