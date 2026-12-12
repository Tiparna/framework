<?php declare( strict_types=1 );

namespace DeepWebSolutions\Framework\Bootstrap;

\defined( 'ABSPATH' ) || exit;

/**
 * Prints the admin notices a plugin shows when it cannot rely on its own components, such as before it boots.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class AdminNotice {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	protected function __construct() {}

	// endregion

	// region METHODS

	/**
	 * Prints an admin notice about the plugin to users who can activate plugins, as wp_admin_notice() prints it.
	 *
	 * It needs nothing beyond WordPress itself, so it reports problems found before a plugin has booted. An error prints its message without a paragraph wrap unless the arguments set one, since WordPress core's requirement messages are already paragraphs. Before WordPress 6.4, which has no wp_admin_notice(), it prints the same markup and honors only the type and paragraph_wrap arguments.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @phpstan-param array{type?: string, dismissible?: bool, id?: string, additional_classes?: array<string>, attributes?: array<string>, paragraph_wrap?: bool} $args
	 *
	 * @param   string|\WP_Error     $message The message, as HTML, or the error whose message to print.
	 * @param   array<string, mixed> $args    Optional. The notice's arguments, as wp_admin_notice() takes them. Default is an error notice.
	 *
	 * @return  void
	 */
	public static function print( $message, array $args = array( 'type' => 'error' ) ): void {
		if ( is_wp_error( $message ) ) {
			$message = $message->get_error_message();
			$args   += array( 'paragraph_wrap' => false );
		}

		if ( ! \is_string( $message ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		if ( \function_exists( 'wp_admin_notice' ) ) {
			wp_admin_notice( $message, $args );
			return;
		}

		$type = isset( $args['type'] ) && '' !== $args['type'] ? " notice-{$args['type']}" : '';
		echo wp_kses_post( '<div class="notice' . esc_attr( $type ) . '">' . ( false === ( $args['paragraph_wrap'] ?? true ) ? $message : "<p>$message</p>" ) . '</div>' );
	}

	// endregion
}
