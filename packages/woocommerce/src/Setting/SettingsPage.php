<?php declare( strict_types=1 );

namespace Tiparna\Framework\WooCommerce\Setting;

use Tiparna\Framework\Core\Shared\Exception\InvalidArgumentException;

\defined( 'ABSPATH' ) || exit;

/**
 * The WooCommerce settings page behind a settings tab, which registers itself on construction, as WooCommerce's own pages do.
 *
 * It owns every field of its sections after WooCommerce's settings filter, including fields other plugins add there.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @internal
 */
final class SettingsPage extends \WC_Settings_Page {
	// region FIELDS AND CONSTANTS

	/**
	 * The labels of the tab's sections by id, with the default section under an empty id.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array<string, string>
	 */
	protected array $sections;

	/**
	 * The owner of the fields of the tab's sections.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     Fields
	 */
	protected Fields $owner;

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string                         $id         The tab's id, which the tab has checked.
	 * @param   SettingsTabDefinitionInterface $definition The tab's definition, which the page asks for its labels on construction and for a section's fields each time WooCommerce asks for them.
	 *
	 * @throws  InvalidArgumentException Thrown when a section's id is not one WooCommerce keeps as it is.
	 */
	public function __construct(
		string $id,
		protected SettingsTabDefinitionInterface $definition
	) {
		$tab         = $definition->get_settings_tab( $id );
		$section_ids = \array_map( 'strval', \array_keys( $tab['sections'] ) );
		foreach ( $section_ids as $section_id ) {
			Fields::check_id( $section_id );
		}

		$this->id       = $id;
		$this->label    = $tab['label'];
		$this->sections = $tab['sections'];
		parent::__construct();

		$this->owner = new Fields( $section_ids );
		$this->owner->register_hooks( $id );
	}

	// endregion

	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  array<string, string>
	 */
	#[\Override]
	protected function get_own_sections(): array {
		return $this->sections;
	}

	/**
	 * Returns the fields of one of the tab's sections, built each time WooCommerce asks, as its own pages build theirs, or those of a section another plugin registered on the tab.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $section_id The section's id.
	 *
	 * @return  array<mixed>
	 */
	#[\Override]
	protected function get_settings_for_section_core( mixed $section_id ): array {
		$section_id = \is_int( $section_id ) || \is_string( $section_id ) ? (string) $section_id : ''; // WooCommerce's REST registrar passes get_sections()' keys, which PHP holds as integers for ids such as '2025'.
		if ( ! isset( $this->sections[ $section_id ] ) ) {
			return parent::get_settings_for_section_core( $section_id );
		}

		return $this->definition->get_section_fields( $this->id, $section_id );
	}

	// endregion
}
