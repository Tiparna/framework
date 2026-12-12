<?php declare( strict_types=1 );
/**
 * Loads the classes a plugin's entry file calls before any autoloader.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package DeepWebSolutions\Framework\Bootstrap
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/src/AdminNotice.php';
require_once __DIR__ . '/src/Requirements.php';
require_once __DIR__ . '/src/Updater.php';
