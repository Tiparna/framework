<?php declare( strict_types=1 );

namespace Tiparna\Framework\WooCommerce\Setting;

\defined( 'ABSPATH' ) || exit;

/**
 * Defines a WooCommerce settings tab, which asks for its labels when WooCommerce builds its settings pages and for a section's fields each time WooCommerce asks for them.
 *
 * WooCommerce builds its settings pages during init at the earliest, so the labels are translated in the viewer's locale.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-import-type Tab from SettingsTab
 */
interface SettingsTabDefinitionInterface extends SectionFieldsDefinitionInterface {
	/**
	 * Returns the tab's label and the labels of its sections by id, with the default section under an empty id, which must not throw.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $tab_id The tab's id.
	 *
	 * @return  Tab
	 */
	public function get_settings_tab( string $tab_id ): array;
}
