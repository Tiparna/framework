<?php declare( strict_types=1 );
/**
 * Loads the plugin's safeguards, registers its updater and, once the site meets its floors, loads its autoloader and functions, boots it on plugins_loaded, declares its WooCommerce feature compatibility and unschedules its jobs on deactivation, showing a notice where its bootstrap package is missing.
 *
 * Plugin Name:          Acme Consumer A
 * Description:          Adds a product data tab and an order-count export to WooCommerce, built on every framework package.
 * Version:              1.0.0
 * Requires at least:    7.2
 * Requires PHP:         8.5
 * Requires Plugins:     woocommerce
 * WC requires at least: 11.4
 * WC tested up to:      11.4
 * Author:               Acme
 * License:              GPL-3.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-3.0.html
 * Update URI:           https://github.com/acme/acme-consumer-a
 * Text Domain:          acme-consumer-a
 * Domain Path:          /languages
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @package Acme\ConsumerA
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
define( 'ACME_CA_FILE', __FILE__ );

require_once __DIR__ . '/Safeguards.php'; // Before the floor gate, so the restrictions hold on any runtime that parses the plugin.
Acme\ConsumerA\Safeguards::register();

$acme_ca_bootstrap = __DIR__ . '/vendor-prefixed/tiparna/framework-bootstrap/load.php';
if ( ! is_readable( $acme_ca_bootstrap ) ) { // The floor gate lives in the bootstrap package, so nothing built may load without it.
	add_action(
		'all_admin_notices',
		static function (): void {
			if ( current_user_can( 'activate_plugins' ) ) {
				printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html__( 'Acme Consumer A is missing some of its files, so its features stay off until the plugin is reinstalled.', 'acme-consumer-a' ) );
			}
		}
	);
	return;
}

require_once $acme_ca_bootstrap;
Acme\ConsumerA\Scoped\Tiparna\Framework\Bootstrap\Updater::register( __FILE__ ); // Before the floor gate, so a release that lowers the floors still reaches a site below them.
if ( ! Acme\ConsumerA\Scoped\Tiparna\Framework\Bootstrap\Requirements::check_floors( __FILE__ ) ) {
	return;
}

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/functions.php';

add_action(
	'plugins_loaded',
	static function (): void {
		acme_ca_plugin()->boot();
	},
	15
);
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) { // WooCommerce fires the hook in releases older than the class, below the floor the boot checks later.
			Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);
register_deactivation_hook(
	__FILE__,
	static function (): void {
		acme_ca_plugin()->deactivate();
	}
);
