<?php declare( strict_types=1 );

namespace Tiparna\Framework\WooCommerce\Setting;

use Tiparna\Framework\Core\Shared\Exception\InvalidArgumentException;
use Tiparna\Framework\Settings\Forms;

\defined( 'ABSPATH' ) || exit;

/**
 * Adds a section of framework field arrays to a WooCommerce settings tab, WooCommerce's or a plugin's, through WooCommerce's sections and settings filters, saved through WooCommerce's settings API.
 *
 * A component constructs the section and calls its register_hooks() in its own register_hooks(), as WooCommerce's own sections join a tab when they load. The tab must return no fields for a section it does not define, as WooCommerce's own tabs and a SettingsTab do. A section whose id the tab's own or registered sections already hold stays off the tab's list and leaves that section's fields alone where it has any. The section owns its fields after WooCommerce's settings filter, including fields other plugins add there.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-type Section array{label: string}
 */
final class SettingsSection {
	// region FIELDS AND CONSTANTS

	/**
	 * The owner of the section's fields.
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
	 * @param   string                             $id         The section's id, which WooCommerce puts in the section's URL.
	 * @param   string                             $tab_id     The id of the tab the section joins.
	 * @param   SettingsSectionDefinitionInterface $definition The definition, which the section asks for its label each time WooCommerce lists the tab's sections and for its fields each time WooCommerce asks for them.
	 *
	 * @throws  InvalidArgumentException Thrown when the id is not a valid key, or it or the tab's id is not one WooCommerce keeps as it is.
	 */
	public function __construct(
		protected string $id,
		protected string $tab_id,
		protected SettingsSectionDefinitionInterface $definition
	) {
		Forms::check_helper_id( $id );
		Fields::check_id( $id );
		Fields::check_id( $tab_id );
		$this->owner = new Fields( array( $id ) );
	}

	// endregion

	// region METHODS

	/**
	 * Registers the hooks that list the section on its tab and supply its fields.
	 *
	 * Both run first on their filters, where WooCommerce merged the sections its deprecated registry held, so each sees only the tab's own and registered sections, and fields other plugins add on the settings filter follow the section's.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function register_hooks(): void {
		add_filter( "woocommerce_get_sections_$this->tab_id", array( $this, 'add_section' ), \PHP_INT_MIN );
		add_filter( "woocommerce_get_settings_$this->tab_id", array( $this, 'add_fields' ), \PHP_INT_MIN, 2 );
	}

	// endregion

	// region HOOKS

	/**
	 * Lists the section on its tab under the label its definition gives, unless the tab already lists its id, which it reports through _doing_it_wrong().
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<mixed> $sections The tab's section labels, keyed by section id.
	 *
	 * @return  array<mixed>
	 */
	public function add_section( array $sections ): array {
		if ( isset( $sections[ $this->id ] ) ) {
			_doing_it_wrong( __METHOD__, esc_html( "Settings tab '$this->tab_id' already lists a section with id '$this->id', so the framework's section stays off it." ), '2.0.0' );
			return $sections;
		}

		$sections[ $this->id ] = $this->definition->get_settings_section( $this->tab_id, $this->id )['label'];
		return $sections;
	}

	/**
	 * Returns the section's fields, built each time WooCommerce asks, as its own pages build theirs, and hooks the section to own and save them.
	 *
	 * A section whose id the tab or a registered section already fills gets fields from WooCommerce before this runs, so it adds none and never hooks its owner, which would otherwise claim the other section's fields.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<mixed> $settings   The fields WooCommerce holds for the requested section.
	 * @param   mixed        $section_id The requested section's id, which a tab overriding WooCommerce's settings methods may leave out.
	 *
	 * @return  array<mixed>
	 */
	public function add_fields( array $settings, mixed $section_id = '' ): array {
		if ( $this->id !== $section_id || array() !== $settings ) {
			return $settings;
		}

		$this->owner->register_hooks( $this->tab_id );
		return $this->definition->get_section_fields( $this->tab_id, $this->id );
	}

	// endregion
}
