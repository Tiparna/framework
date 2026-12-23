<?php declare( strict_types=1 );
/**
 * Removes the plugin's data where the site consents, through the framework's uninstall engine, once the site meets the plugin's floors.
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @package Acme\PersonaCore
 */

use Acme\PersonaCore\Options;
use Acme\PersonaCore\Plugin;
use Acme\PersonaCore\Scoped\Tiparna\Framework\Bootstrap\Requirements;
use Acme\PersonaCore\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Acme\PersonaCore\Scoped\Tiparna\Framework\Core\Uninstallation\Uninstaller;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$acme_pc_file = __DIR__ . '/acme-persona-core.php';
try {
	$acme_pc_bootstrap = __DIR__ . '/vendor-prefixed/tiparna/framework-bootstrap/load.php';
	if ( ! is_readable( $acme_pc_bootstrap ) ) {
		throw new RuntimeException( 'its bootstrap package is missing.' );
	}

	require_once $acme_pc_bootstrap;
	if ( ! Requirements::check_floors( $acme_pc_file ) ) {
		throw new RuntimeException( 'the site is below its PHP or WordPress floor.' );
	}

	require_once __DIR__ . '/vendor/autoload.php';
	// Read here, so a class whose file is missing keeps the data through this block's catch.
	$acme_pc_footprint = Plugin::FOOTPRINT;
	$acme_pc_consent   = Options::DELETE_DATA;
	if ( ! class_exists( Uninstaller::class ) ) {
		throw new RuntimeException( 'its uninstall engine is missing.' );
	}

	$acme_pc_identity = new PluginIdentity( $acme_pc_file, Plugin::SLUG, Plugin::PREFIX );
} catch ( Throwable $error ) {
	// WP-CLI then fails and keeps the files for a rerun on a complete build, while a web request deletes them and leaves the data.
	if ( defined( 'WP_CLI' ) && true === WP_CLI ) {
		throw $error;
	}

	error_log( 'Acme Persona Core kept its data on uninstall, because ' . $error->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The uninstall request has no other channel.
	return;
}

try {
	Uninstaller::run(
		$acme_pc_identity,
		$acme_pc_footprint,
		array(
			'consent' => array( 'option' => $acme_pc_consent ),
		)
	);
} catch ( RuntimeException $exception ) {
	if ( defined( 'WP_CLI' ) && true === WP_CLI ) {
		throw $exception;
	}

	// wp_die() ends the request before WordPress deletes the files, so the next uninstall retries, and shows the reason where a throw shows only the critical-error page.
	wp_die( esc_html( $exception->getMessage() ), '', array( 'response' => 500 ) );
}
