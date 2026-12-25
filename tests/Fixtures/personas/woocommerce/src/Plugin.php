<?php declare( strict_types=1 );

namespace Acme\PersonaWooCommerce;

use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\Settings\EditScreen\ObjectForm;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\WooCommerce\EditScreen\Hosts\OrderMetaBox;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\WooCommerce\EditScreen\Stores\OrderMetaStore;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\WooCommerce\Logging\WooCommerceLogger;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\WooCommerce\ProductData\ProductDataTab;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\WooCommerce\Setting\SettingsTab;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\WooCommerce\WooCommerceRequirement;

\defined( 'ABSPATH' ) || exit;

/**
 * Registers the plugin's settings tab, product data tab and order box.
 *
 * @since   1.0.0
 * @version 1.0.0
 */
final class Plugin {
	// region METHODS

	/**
	 * Registers them once WooCommerce runs at the plugin's floor.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @return  void
	 */
	public function boot(): void {
		$identity = new PluginIdentity( ACME_PW_FILE, Packing::SLUG, Packing::PREFIX );
		if ( ! WooCommerceRequirement::check( $identity ) ) {
			return;
		}

		$notices = new AdminNotices( $identity, new WooCommerceLogger( $identity ) );
		$notices->register_hooks();

		new ProductDataTab( $identity, Packing::PREFIX, new Packing() )->register_hooks();
		new SettingsTab( Packing::PREFIX, new Packing() )->register_hooks();
		new ObjectForm( $identity, Packing::PREFIX, new Packing(), new OrderMetaBox(), $notices, new OrderMetaStore() )->register_hooks();
		add_action(
			'woocommerce_update_options_' . Packing::PREFIX,
			static function () use ( $identity ): void {
				new WooCommerceLogger( $identity, 'info' )->info( 'The packing settings were saved.' );
			}
		);
	}

	// endregion
}
