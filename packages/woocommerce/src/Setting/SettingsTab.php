<?php declare( strict_types=1 );

namespace Tiparna\Framework\WooCommerce\Setting;

use Tiparna\Framework\Core\Shared\Exception\InvalidArgumentException;
use Tiparna\Framework\Settings\Forms;

\defined( 'ABSPATH' ) || exit;

/**
 * Adds a WooCommerce settings tab whose sections hold framework field arrays, saved through WooCommerce's settings API.
 *
 * A component constructs the tab and calls its register_hooks() in its own register_hooks().
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-type Tab array{label: string, sections: array<string, string>}
 */
final class SettingsTab {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string                         $id         The tab's id, which WooCommerce puts in the tab's URL.
	 * @param   SettingsTabDefinitionInterface $definition The definition, which the tab asks for its labels when WooCommerce builds its settings pages and for a section's fields each time WooCommerce asks for them.
	 *
	 * @throws  InvalidArgumentException Thrown when the id is not a valid key, or not one WooCommerce keeps as it is.
	 */
	public function __construct(
		protected string $id,
		protected SettingsTabDefinitionInterface $definition
	) {
		Forms::check_helper_id( $id );
		Fields::check_id( $id );
	}

	// endregion

	// region METHODS

	/**
	 * Registers the hook that adds the tab to WooCommerce's settings pages.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function register_hooks(): void {
		add_filter( 'woocommerce_get_settings_pages', array( $this, 'add_page' ) );
	}

	// endregion

	// region HOOKS

	/**
	 * Adds the tab's settings page to WooCommerce's, which load the class it extends only for this filter.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<mixed> $pages WooCommerce's settings pages.
	 *
	 * @throws  InvalidArgumentException Thrown when a section's id is not one WooCommerce keeps as it is.
	 *
	 * @return  array<mixed>
	 */
	public function add_page( array $pages ): array {
		$pages[] = new SettingsPage( $this->id, $this->definition );
		return $pages;
	}

	// endregion
}
