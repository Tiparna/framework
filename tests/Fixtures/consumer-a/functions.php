<?php declare( strict_types=1 );
/**
 * Defines the plugin's accessor and loads the files in includes/, which hold more of its functions.
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @package Acme\ConsumerA
 */

use Acme\ConsumerA\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Returns the plugin's composition root, built on first use.
 *
 * Only the function is contract, not the composition root it returns.
 *
 * @api
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @return  Plugin
 */
function acme_ca_plugin(): Plugin {
	static $plugin = null;
	if ( ! $plugin instanceof Plugin ) {
		$plugin = new Plugin();
	}

	return $plugin;
}

$acme_ca_includes = glob( __DIR__ . '/includes/*.php' );
if ( false === $acme_ca_includes ) {
	throw new RuntimeException( 'The includes directory could not be read.' );
}

sort( $acme_ca_includes );
foreach ( $acme_ca_includes as $acme_ca_include ) {
	if ( ! str_starts_with( basename( $acme_ca_include ), '_' ) ) { // An underscore prefix keeps a file from loading.
		require_once $acme_ca_include;
	}
}
