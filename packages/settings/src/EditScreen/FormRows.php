<?php declare( strict_types=1 );

namespace DeepWebSolutions\Framework\Settings\EditScreen;

use DeepWebSolutions\Framework\Settings\Forms;

\defined( 'ABSPATH' ) || exit;

/**
 * Prints an object form's rows in the layouts WordPress core gives its own fields: a titled form-table, as on its profile and term screens, or stacked blocks that fit any context of a meta box, as in its post meta boxes.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-import-type Row from ObjectFormHostInterface
 */
final class FormRows {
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
	 * Prints the form's title and its rows as a form-table, a group's title as plain text, as do_settings_fields() prints a row without a label.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @internal
	 *
	 * @param   string    $title The form's title, escaped.
	 * @param   list<Row> $rows  The rows, one per field.
	 *
	 * @return  void
	 */
	public static function render_table( string $title, array $rows ): void {
		echo '<h2>' . $title . '</h2><table class="form-table" role="presentation">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The form escapes its title.
		foreach ( $rows as $row ) {
			$heading = \is_null( $row['label_for'] ) ? $row['title'] : '<label for="' . Forms::escape_attribute( $row['label_for'] ) . '">' . $row['title'] . '</label>';
			echo '<tr><th scope="row">' . $heading . '</th><td>' . $row['control'] . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The form escapes titles and controls.
		}

		echo '</table>';
	}

	/**
	 * Prints the form's rows stacked, each a block with its label above its control, a group's title as plain text, as WordPress core prints its page attributes box.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   list<Row> $rows The rows, one per field.
	 *
	 * @return  void
	 */
	public static function render_stacked( array $rows ): void {
		foreach ( $rows as $row ) {
			$heading = \is_null( $row['label_for'] ) ? '<span class="post-attributes-label">' . $row['title'] . '</span>' : '<label class="post-attributes-label" for="' . Forms::escape_attribute( $row['label_for'] ) . '">' . $row['title'] . '</label>';
			echo '<div class="form-field"><p class="post-attributes-label-wrapper">' . $heading . '</p>' . $row['control'] . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The form escapes titles and controls.
		}
	}

	// endregion
}
