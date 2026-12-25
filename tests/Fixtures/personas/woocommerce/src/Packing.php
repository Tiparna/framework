<?php declare( strict_types=1 );

namespace Acme\PersonaWooCommerce;

use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\Settings\EditScreen\ObjectFormDefinitionInterface;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\WooCommerce\ProductData\ProductDataTabDefinitionInterface;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\WooCommerce\Setting\SettingsTabDefinitionInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Defines the plugin's packing fields: the store's default box on its settings tab, each product's box on its product data tab, and the box an order went out in on the order's screen.
 *
 * @since   1.0.0
 * @version 1.0.0
 */
final class Packing implements ObjectFormDefinitionInterface, ProductDataTabDefinitionInterface, SettingsTabDefinitionInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The plugin's slug, which is also its text domain, its log source and, in snake case, the root of its hook names.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @var     string
	 */
	public const string SLUG = 'acme-persona-woocommerce';

	/**
	 * The prefix of the plugin's tabs, options and meta keys.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @var     string
	 */
	public const string PREFIX = 'acme_pw';

	/**
	 * The meta key of each product's and each order's box.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @var     string
	 */
	public const string META_BOX = '_acme_pw_box';

	/**
	 * The plugin's stored data by kind, which uninstall reads.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @var     array{option_prefixes: list<non-empty-string>, meta: array{post: list<non-empty-string>, order: list<non-empty-string>}}
	 */
	public const array FOOTPRINT = array(
		'option_prefixes' => array( self::PREFIX . '_' ),
		'meta'            => array(
			'post'  => array( self::META_BOX ),
			'order' => array( self::META_BOX ),
		),
	);

	// endregion

	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 */
	#[\Override]
	public function get_settings_tab( string $tab_id ): array {
		return array(
			'label'    => __( 'Packing', 'acme-persona-woocommerce' ),
			'sections' => array( '' => __( 'General', 'acme-persona-woocommerce' ) ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 */
	#[\Override]
	public function get_section_fields( string $tab_id, string $section_id ): array {
		return array(
			array(
				'type'  => 'text',
				'id'    => 'acme_pw_default_box',
				'title' => __( 'Default box', 'acme-persona-woocommerce' ),
			),
			array(
				'type'  => 'checkbox',
				'id'    => Options::DELETE_DATA,
				'title' => __( 'Data on uninstall', 'acme-persona-woocommerce' ),
				'desc'  => __( 'Delete the packing data when the plugin is uninstalled', 'acme-persona-woocommerce' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 */
	#[\Override]
	public function get_object_form( string $form_id, int $object_id ): array {
		return array(
			'title'      => __( 'Packing', 'acme-persona-woocommerce' ),
			'capability' => 'edit_shop_orders',
			'fields'     => array(
				array(
					'type'  => 'text',
					'id'    => self::META_BOX,
					'title' => __( 'Box', 'acme-persona-woocommerce' ),
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 */
	#[\Override]
	public function get_product_data_tab( string $tab_id, \WC_Product $product ): array {
		return array(
			'label'  => __( 'Packing', 'acme-persona-woocommerce' ),
			'groups' => array(
				array(
					'fields' => array(
						array(
							'type'  => 'text',
							'id'    => self::META_BOX,
							'title' => __( 'Box', 'acme-persona-woocommerce' ),
						),
					),
				),
			),
		);
	}

	// endregion
}
