<?php declare( strict_types=1 );
/**
 * Once the site meets the plugin's floors, loads its autoloader and boots it on plugins_loaded, showing a notice where its bootstrap package is missing.
 *
 * Plugin Name:          Acme Persona WooCommerce
 * Description:          Adds a WooCommerce settings tab and a product data tab through the woocommerce package, without the plugin kernel.
 * Version:              1.0.0
 * Requires at least:    7.2
 * Requires PHP:         8.5
 * Requires Plugins:     woocommerce
 * WC requires at least: 11.4
 * WC tested up to:      11.4
 * Author:               Acme
 * License:              GPL-3.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:          acme-persona-woocommerce
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @package Acme\PersonaWooCommerce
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
define( 'ACME_PW_FILE', __FILE__ );

$acme_pw_bootstrap = __DIR__ . '/vendor-prefixed/tiparna/framework-bootstrap/load.php';
if ( ! is_readable( $acme_pw_bootstrap ) ) { // The floor gate lives in the bootstrap package, so nothing built may load without it.
	add_action(
		'all_admin_notices',
		static function (): void {
			if ( current_user_can( 'activate_plugins' ) ) {
				printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html__( 'Acme Persona WooCommerce is missing some of its files, so its features stay off until the plugin is reinstalled.', 'acme-persona-woocommerce' ) );
			}
		}
	);
	return;
}

require_once $acme_pw_bootstrap;
if ( ! Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\Bootstrap\Requirements::check_floors( __FILE__ ) ) {
	return;
}

require_once __DIR__ . '/vendor/autoload.php';

add_action(
	'plugins_loaded',
	static function (): void {
		( new Acme\PersonaWooCommerce\Plugin() )->boot();
	},
	15
);
