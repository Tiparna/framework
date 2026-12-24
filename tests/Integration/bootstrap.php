<?php declare( strict_types=1 );

// WordPress ends the process with exit code 0 when it cannot load, which would otherwise pass the suite.
$tiparna_framework_loaded = false;
register_shutdown_function(
	static function () use ( &$tiparna_framework_loaded ): void {
		if ( ! $tiparna_framework_loaded ) {
			fwrite( STDERR, "WordPress exited while the Integration bootstrap was loading it.\n" );
			exit( 1 );
		}
	}
);

// Infection numbers the processes it runs side by side, and each has a database of its own.
$tiparna_framework_process = (string) getenv( 'TEST_TOKEN' );
if ( '' !== $tiparna_framework_process ) {
	putenv( "WORDPRESS_DB_NAME=wordpress_$tiparna_framework_process" ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- wp-config.php and the admin request processes read the name from the environment.
}

// wp-env maps the repository to wp-content/mu-plugins/framework, three levels below the WordPress root.
require_once dirname( __DIR__, 5 ) . '/wp-load.php';
// Admin pages load the plugin API before any admin notice renders.
require_once ABSPATH . 'wp-admin/includes/plugin.php';
// A plugin's entry file loads the bootstrap package, which core and woocommerce print their boot notices through.
require_once dirname( __DIR__, 2 ) . '/packages/bootstrap/load.php';

$tiparna_framework_loaded = true;

// The admin request processes share this opcache file cache, which each run starts empty, so no compiled script outlives the run.
define( 'TIPARNA_FRAMEWORK_OPCACHE', sys_get_temp_dir() . "/tiparna-framework-opcache$tiparna_framework_process" );
exec( 'rm -rf ' . escapeshellarg( TIPARNA_FRAMEWORK_OPCACHE ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- Empties the previous run's cache.
mkdir( TIPARNA_FRAMEWORK_OPCACHE ); // Opcache needs its cache directory to exist.
