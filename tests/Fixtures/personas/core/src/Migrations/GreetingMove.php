<?php declare( strict_types=1 );

namespace Acme\PersonaCore\Migrations;

use Acme\PersonaCore\Scoped\Tiparna\Framework\Core\Migration\BatchedMigrationStepInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Moves each user's own greeting from the meta key that version 0 stored it under to the plugin's own.
 *
 * @since   1.0.0
 * @version 1.0.0
 */
final class GreetingMove implements BatchedMigrationStepInterface {
	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @throws  \RuntimeException Thrown when the users could not be read or a greeting could not be stored.
	 */
	#[\Override]
	public function process_batch( int $last_id ): ?int {
		/** @var \wpdb $wpdb */
		global $wpdb;

		$wpdb->flush();
		$user_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT user_id FROM %i WHERE meta_key = %s AND user_id > %d ORDER BY user_id LIMIT 100', $wpdb->usermeta, 'acme_greeting', $last_id ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WordPress has no query for the users after an id.
		if ( '' !== $wpdb->last_error ) { // A failed query returns an empty list too, which would end the step with greetings left behind.
			throw new \RuntimeException( "The users with a greeting could not be read: $wpdb->last_error" ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
		}

		foreach ( \array_map( 'absint', $user_ids ) as $user_id ) {
			if ( ! metadata_exists( 'user', $user_id, 'acme_pc_greeting' ) && false === add_metadata( 'user', $user_id, 'acme_pc_greeting', wp_slash( get_metadata( 'user', $user_id, 'acme_greeting', true ) ), true ) ) {
				throw new \RuntimeException( "The greeting of user $user_id could not be stored." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
			}

			delete_metadata( 'user', $user_id, 'acme_greeting' );
			$last_id = $user_id;
		}

		return array() === $user_ids ? null : $last_id;
	}

	// endregion
}
