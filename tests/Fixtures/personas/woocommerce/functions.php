<?php declare( strict_types=1 );
/**
 * Registers the plugin's settings tab and product data tab once WooCommerce is loaded at the plugin's floor.
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @package Acme\PersonaWooCommerce
 */

use Acme\PersonaWooCommerce\Packing;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\WooCommerce\Logging\WooCommerceLogger;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\WooCommerce\ProductData\ProductDataTab;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\WooCommerce\Setting\SettingsTab;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\WooCommerce\WooCommerceRequirement;

defined( 'ABSPATH' ) || exit;

add_action(
	'plugins_loaded',
	static function (): void {
		$identity = new PluginIdentity( ACME_PW_FILE, Packing::SLUG, Packing::PREFIX );
		if ( ! WooCommerceRequirement::check( $identity ) ) {
			return;
		}

		new ProductDataTab( $identity, Packing::PREFIX, new Packing() )->register_hooks();
		new SettingsTab( Packing::PREFIX, new Packing() )->register_hooks();
		add_action(
			'woocommerce_update_options_' . Packing::PREFIX,
			static function () use ( $identity ): void {
				new WooCommerceLogger( $identity, 'info' )->info( 'The packing settings were saved.' );
			}
		);
	},
	15
);
