<?php declare( strict_types=1 );
/**
 * Registers the plugin's updater and, once the site meets its floors, loads its autoloader and functions and boots it on plugins_loaded, showing a notice where its bootstrap package is missing.
 *
 * Plugin Name:       Acme Consumer B
 * Description:       Adds a settings page, built on every framework package but woocommerce.
 * Version:           1.0.0
 * Requires at least: 7.2
 * Requires PHP:      8.5
 * Author:            Acme
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Update URI:        https://github.com/acme/acme-consumer-b
 * Text Domain:       acme-consumer-b
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @package Acme\ConsumerB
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
define( 'ACME_CB_FILE', __FILE__ );

$acme_cb_bootstrap = __DIR__ . '/vendor-prefixed/tiparna/framework-bootstrap/load.php';
if ( ! is_readable( $acme_cb_bootstrap ) ) { // The floor gate lives in the bootstrap package, so nothing built may load without it.
	add_action(
		'all_admin_notices',
		static function (): void {
			if ( current_user_can( 'activate_plugins' ) ) {
				printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html__( 'Acme Consumer B is missing some of its files, so its features stay off until the plugin is reinstalled.', 'acme-consumer-b' ) );
			}
		}
	);
	return;
}

require_once $acme_cb_bootstrap;
Acme\ConsumerB\Scoped\Tiparna\Framework\Bootstrap\Updater::register( __FILE__ ); // Before the floor gate, so a release that lowers the floors still reaches a site below them.
if ( ! Acme\ConsumerB\Scoped\Tiparna\Framework\Bootstrap\Requirements::check_floors( __FILE__ ) ) {
	return;
}

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/functions.php';

add_action(
	'plugins_loaded',
	static function (): void {
		acme_cb_plugin()->boot();
	},
	15
);
