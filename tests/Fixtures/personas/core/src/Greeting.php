<?php declare( strict_types=1 );

namespace Acme\PersonaCore;

use Acme\PersonaCore\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Adds the greeting shortcode, which prints a user's own greeting, or the one the plugin's settings hold, to those who may see it.
 *
 * @since   1.0.0
 * @version 1.0.0
 */
final class Greeting implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The meta key of a user's own greeting.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @var     string
	 */
	public const string META_GREETING = 'acme_pc_greeting';

	// endregion

	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register_shortcode' ) );
	}

	// endregion

	// region HOOKS

	/**
	 * Registers the greeting shortcode.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @return  void
	 */
	public function register_shortcode(): void {
		add_shortcode( Plugin::PREFIX . '_greeting', array( $this, 'render' ) );
	}

	/**
	 * Returns the current user's own greeting, or the one the plugin's settings hold, or nothing for a user who may not see it.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @return  string
	 */
	public function render(): string {
		if ( ! current_user_can( Capabilities::VIEW_GREETING ) ) { // phpcs:ignore WordPress.WP.Capabilities.Undetermined -- The plugin's own capability.
			return '';
		}

		$own = get_user_meta( get_current_user_id(), self::META_GREETING, true );
		return esc_html( \is_string( $own ) && '' !== $own ? $own : Options::get_string( Options::GREETING ) );
	}

	// endregion
}
