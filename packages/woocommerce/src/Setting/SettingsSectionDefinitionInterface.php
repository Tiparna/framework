<?php declare( strict_types=1 );

namespace DeepWebSolutions\Framework\WooCommerce\Setting;

\defined( 'ABSPATH' ) || exit;

/**
 * Defines a WooCommerce settings section, which asks for its label each time WooCommerce lists its tab's sections and for its fields each time WooCommerce asks for them.
 *
 * WooCommerce lists a tab's sections only after init, so the label is translated in the viewer's locale.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-import-type Section from SettingsSection
 */
interface SettingsSectionDefinitionInterface extends SectionFieldsDefinitionInterface {
	/**
	 * Returns the definition of the section, which must not throw.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $tab_id     The id of the tab that holds the section.
	 * @param   string $section_id The section's id.
	 *
	 * @return  Section
	 */
	public function get_settings_section( string $tab_id, string $section_id ): array;
}
