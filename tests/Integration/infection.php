<?php declare( strict_types=1 );

// Infection loads the source files in a process without WordPress and WooCommerce, whose stubs declare the class that SettingsPage extends.
define( 'ABSPATH', __DIR__ . '/' );
require_once dirname( __DIR__, 2 ) . '/vendor/php-stubs/wordpress-stubs/wordpress-stubs.php';
require_once dirname( __DIR__, 2 ) . '/vendor/php-stubs/woocommerce-stubs/woocommerce-stubs.php';
