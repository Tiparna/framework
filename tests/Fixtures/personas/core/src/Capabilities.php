<?php declare( strict_types=1 );

namespace Acme\PersonaCore;

\defined( 'ABSPATH' ) || exit;

/**
 * Names the plugin's capabilities and the roles that receive them.
 *
 * @since   1.0.0
 * @version 1.0.0
 */
final class Capabilities {
	// region FIELDS AND CONSTANTS

	/**
	 * The capability to see the greeting.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @var     string
	 */
	public const string VIEW_GREETING = 'acme_pc_view_greeting';

	/**
	 * The capabilities each role receives.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @var     array<string, list<string>>
	 */
	public const array GRANTS = array(
		'administrator' => array( self::VIEW_GREETING ),
		'editor'        => array( self::VIEW_GREETING ),
	);

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 */
	protected function __construct() {}

	// endregion
}
