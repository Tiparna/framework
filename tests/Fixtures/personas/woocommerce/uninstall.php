<?php declare( strict_types=1 );
/**
 * Removes the plugin's data where the site consents, through the framework's uninstall engine, once the site meets the plugin's floors.
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @package Acme\PersonaWooCommerce
 */

use Acme\PersonaWooCommerce\Options;
use Acme\PersonaWooCommerce\Packing;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\Bootstrap\Requirements;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\Core\Uninstallation\Uninstaller;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\WooCommerce\Uninstallation\MetaTypes;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$acme_pw_file = __DIR__ . '/acme-persona-woocommerce.php';
try {
	$acme_pw_bootstrap = __DIR__ . '/vendor-prefixed/tiparna/framework-bootstrap/load.php';
	if ( ! is_readable( $acme_pw_bootstrap ) ) {
		throw new RuntimeException( 'its bootstrap package is missing.' );
	}

	require_once $acme_pw_bootstrap;
	if ( ! Requirements::check_floors( $acme_pw_file ) ) {
		throw new RuntimeException( 'the site is below its PHP or WordPress floor.' );
	}

	require_once __DIR__ . '/vendor/autoload.php';
	// Read here, so a class whose file is missing keeps the data through this block's catch.
	$acme_pw_footprint  = Packing::FOOTPRINT;
	$acme_pw_consent    = Options::DELETE_DATA;
	$acme_pw_meta_types = MetaTypes::DEFINITIONS;
	if ( ! class_exists( Uninstaller::class ) ) {
		throw new RuntimeException( 'its uninstall engine is missing.' );
	}

	$acme_pw_identity = new PluginIdentity( $acme_pw_file, Packing::SLUG, Packing::PREFIX );
} catch ( Throwable $error ) {
	// WP-CLI then fails and keeps the files for a rerun on a complete build, while a web request deletes them and leaves the data.
	if ( defined( 'WP_CLI' ) && true === WP_CLI ) {
		throw $error;
	}

	error_log( 'Acme Persona WooCommerce kept its data on uninstall, because ' . $error->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The uninstall request has no other channel.
	return;
}

try {
	Uninstaller::run(
		$acme_pw_identity,
		$acme_pw_footprint,
		array(
			'consent'    => array( 'option' => $acme_pw_consent ),
			'meta_types' => $acme_pw_meta_types,
		)
	);
} catch ( RuntimeException $exception ) {
	if ( defined( 'WP_CLI' ) && true === WP_CLI ) {
		throw $exception;
	}

	// wp_die() ends the request before WordPress deletes the files, so the next uninstall retries, and shows the reason where a throw shows only the critical-error page.
	wp_die( esc_html( $exception->getMessage() ), '', array( 'response' => 500 ) );
}
