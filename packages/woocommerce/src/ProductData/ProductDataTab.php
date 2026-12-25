<?php declare( strict_types=1 );

namespace Tiparna\Framework\WooCommerce\ProductData;

use Tiparna\Framework\Core\Infrastructure\Storage\StoredData;
use Tiparna\Framework\Core\PluginIdentity;
use Tiparna\Framework\Core\Shared\Exception\InvalidArgumentException;
use Tiparna\Framework\Settings\Forms;

\defined( 'ABSPATH' ) || exit;

/**
 * Adds a tab to WooCommerce's product data box whose panel edits product meta through field arrays.
 *
 * Fields are those of Forms, plus the class of the row and a name, and each stores under its name, or its id, without brackets. WooCommerce's woocommerce_wp_* functions draw the built-in types. A field with a render callable and a checkboxes group print in WooCommerce's row around Forms::render_control(), and that row is a paragraph, or for a group type a fieldset its label names, so render returns inline content, as Forms::render_control() asks with its phrasing flag.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-import-type FieldValidator from Forms
 * @phpstan-import-type FieldRenderer from Forms
 * @phpstan-type        ProductField array{type: string, id: string, title?: string, desc?: string, desc_tip?: bool|string, name?: string, default?: mixed, options?: array<int|string, string>, placeholder?: string, class?: string, css?: string, wrapper_class?: string, custom_attributes?: array<string, scalar>, disabled?: bool|list<int|string>, validate?: FieldValidator, render?: FieldRenderer}
 * @phpstan-type        Group array{class?: list<string>, fields: list<ProductField>}
 * @phpstan-type        Tab array{label: string, priority?: int, class?: list<string>, groups: list<Group>}
 */
final class ProductDataTab {
	// region FIELDS AND CONSTANTS

	/**
	 * The tab of each product the request has resolved, or null where the tab does not apply, keyed by the product's id.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array<int, Tab|null>
	 */
	protected array $tabs = array();

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   PluginIdentity                    $identity   The plugin's identity, whose hook root starts the tab's groups filter.
	 * @param   string                            $id         The tab's key among the product data tabs, which also prefixes its panel's HTML id.
	 * @param   ProductDataTabDefinitionInterface $definition The definition, which the tab asks for once per product, on first use after init.
	 *
	 * @throws  InvalidArgumentException Thrown when the id is not a valid key.
	 */
	public function __construct(
		protected PluginIdentity $identity,
		protected string $id,
		protected ProductDataTabDefinitionInterface $definition
	) {
		Forms::check_helper_id( $id );
	}

	// endregion

	// region METHODS

	/**
	 * Registers the hooks that add the tab, print its panel and save its fields.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function register_hooks(): void {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'render_panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_fields' ) );
	}

	// endregion

	// region HOOKS

	/**
	 * Adds the tab for a product the tab applies to.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<mixed> $tabs The product data tabs.
	 *
	 * @return  array<mixed>
	 */
	public function add_tab( array $tabs ): array {
		$product = $this->get_edited_product();
		$tab     = \is_null( $product ) ? null : $this->get_tab( $product );
		if ( \is_null( $tab ) ) {
			return $tabs;
		}

		$tabs[ $this->id ] = array(
			'label'    => $tab['label'],
			'target'   => "{$this->id}_product_data",
			'class'    => $tab['class'] ?? array(),
			'priority' => $tab['priority'] ?? 65, // Between WooCommerce's variations tab at 60 and its advanced tab at 70.
		);
		return $tabs;
	}

	/**
	 * Prints the panel of a product the tab applies to, with one options group per group.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function render_panel(): void {
		$product = $this->get_edited_product();
		$tab     = \is_null( $product ) ? null : $this->get_tab( $product );
		if ( \is_null( $product ) || \is_null( $tab ) ) {
			return;
		}

		echo '<div id="' . esc_attr( "{$this->id}_product_data" ) . '" class="panel woocommerce_options_panel hidden">';
		foreach ( $this->get_groups( $tab, $product ) as $group ) {
			echo '<div class="' . esc_attr( \implode( ' ', \array_merge( array( 'options_group' ), $group['class'] ?? array() ) ) ) . '">';
			foreach ( $group['fields'] as $field ) {
				$this->print_row( $field, $product );
			}

			echo '</div>';
		}

		echo '</div>';
	}

	/**
	 * Sets the accepted fields of the edit form's submission on the product WooCommerce is about to save, for a product the tab applies to.
	 *
	 * A field the form did not post, because it was not rendered or is disabled, keeps its stored value, and a rejected field keeps its stored value and adds one of WooCommerce's meta box errors that names it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product being saved.
	 *
	 * @throws  InvalidArgumentException Thrown when the value a field's validate returns holds anything but scalars, null and arrays, before any value is set.
	 *
	 * @return  void
	 */
	public function save_fields( \WC_Product $product ): void {
		$tab = $this->get_tab( $product );
		if ( \is_null( $tab ) ) {
			return;
		}

		$fields = array();
		foreach ( $this->get_groups( $tab, $product ) as $group ) {
			foreach ( $group['fields'] as $field ) {
				$fields[ $field['id'] ] = $field;
			}
		}

		$posted    = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WooCommerce verifies its meta box nonce and the edit_post capability before it fires this action, and Forms::sanitize_fields() sanitizes each field.
		$submitted = array();
		foreach ( $fields as $id => $field ) {
			if ( \array_key_exists( $this->get_key( $field ), $posted ) ) {
				$submitted[ $id ] = $posted[ $this->get_key( $field ) ];
			}
		}

		$result = Forms::sanitize_fields( \array_values( $fields ), $submitted );
		StoredData::check_values( $result['values'] );
		foreach ( $result['values'] as $id => $value ) {
			$product->update_meta_data( $this->get_key( $fields[ $id ] ), $value ); // @phpstan-ignore argument.type (WooCommerce stores any value its data store can serialize, though its docblock lists only strings and arrays.)
		}

		foreach ( $result['errors'] as $id => $error ) {
			// WooCommerce prints its meta box errors through wp_kses_post(), which would keep markup from a title or a rejection's message.
			\WC_Admin_Meta_Boxes::add_error( esc_html( Forms::get_rejection_message( Forms::get_title( $fields[ $id ] ), $error ) ) );
		}
	}

	// endregion

	// region HELPERS

	/**
	 * Returns the tab for the product, or null when the tab does not apply to it, resolving it once per product.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product being edited or saved.
	 *
	 * @return  Tab|null
	 */
	protected function get_tab( \WC_Product $product ): ?array {
		$product_id = $product->get_id();
		if ( ! \array_key_exists( $product_id, $this->tabs ) ) {
			$this->tabs[ $product_id ] = $this->definition->get_product_data_tab( $this->id, $product );
		}

		return $this->tabs[ $product_id ];
	}

	/**
	 * Returns the tab's groups for the product, as other plugins filter them.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Tab         $tab     The tab for the product.
	 * @param   \WC_Product $product The product being edited or saved.
	 *
	 * @return  list<Group>
	 */
	protected function get_groups( array $tab, \WC_Product $product ): array {
		/**
		 * Filters the groups of the product data tab, so that other plugins can add groups or fields.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   list<Group> $groups  The tab's groups.
		 * @param   \WC_Product $product The product being edited or saved.
		 * @param   string      $tab_id  The tab's key among the product data tabs.
		 */
		$groups = apply_filters( "{$this->identity->hook_root}/product_data_tab/groups", $tab['groups'], $product, $this->id );

		foreach ( $groups as $index => $group ) {
			$groups[ $index ]['fields'] = array();
			foreach ( $group['fields'] as $field ) {
				if ( isset( $field['id'] ) ) {
					$groups[ $index ]['fields'][] = $field;
				} else {
					_doing_it_wrong( __METHOD__, esc_html( "Product data tab '$this->id' leaves out a field without an id." ), '2.0.0' );
				}
			}
		}

		return $groups;
	}

	/**
	 * Prints the field's row in WooCommerce's product data markup, with its stored value.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   ProductField $field   The field.
	 * @param   \WC_Product  $product The product being edited.
	 *
	 * @return  void
	 */
	protected function print_row( array $field, \WC_Product $product ): void {
		$id    = $field['id'];
		$key   = $this->get_key( $field );
		$title = Forms::get_title( $field );
		// WooCommerce reads post meta by id when the value is null, and the edit context keeps a view filter's value from being saved back.
		$value = ProductMeta::get_value( $product, $key, $field['default'] ?? '', 'edit' );

		if ( isset( $field['render'] ) || \in_array( $field['type'], array( 'radio', 'checkboxes' ), true ) ) {
			$row_class = \trim( "form-field {$id}_field " . ( $field['wrapper_class'] ?? '' ) );
			$group     = Forms::is_group( $field );
			// WooCommerce's stylesheet moves a label in the panel over the row's title, and only the choices of this list stay in place.
			echo $group ? '<fieldset class="' . esc_attr( $row_class ) . '"><legend>' . wp_kses_post( $title ) . '</legend><ul class="wc-radios" role="presentation"><li>' : '<p class="' . esc_attr( $row_class ) . '"><label for="' . Forms::escape_attribute( $id ) . '">' . wp_kses_post( $title ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Forms::escape_attribute() escapes the id as the control's id is.
			// The row's legend or label names the control, so Forms draws it as phrasing content, as WooCommerce's own rows hold theirs.
			echo Forms::render_control( $field, $value, $key, $id, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_control() escapes the control, and a render callable its own.
			echo $group ? '</li></ul></fieldset>' : '</p>';

			return;
		}

		// WooCommerce's functions print either a description or a tip, so a tip of its own joins the description, as Forms prints both below the control.
		$tip = $field['desc_tip'] ?? false;
		$row = array(
			'label'       => $title,
			'description' => \trim( ( $field['desc'] ?? '' ) . ( \is_string( $tip ) ? " $tip" : '' ) ),
			'desc_tip'    => true === $tip,
			'style'       => $field['css'] ?? '',
			'name'        => $key,
			'value'       => $value,
		) + $field;

		switch ( $field['type'] ) {
			case 'text':
			case 'number':
			case 'email':
			case 'url':
				if ( \is_string( $row['value'] ) ) { // WooCommerce prints the value through esc_attr(), which leaves an escaped value unchanged.
					$row['value'] = Forms::escape_attribute( $row['value'] );
				}

				$row['custom_attributes'] = ( $field['custom_attributes'] ?? array() ) + ( Forms::DEFAULT_CUSTOM_ATTRIBUTES[ $field['type'] ] ?? array() );
				woocommerce_wp_text_input( $row );
				break;
			case 'textarea':
				woocommerce_wp_textarea_input( $row );
				break;
			case 'checkbox':
				if ( Forms::is_disabled( $field ) ) { // WooCommerce ignores a checkbox's top-level disabled, and prints its hidden unchecked input even for a disabled checkbox.
					$row['custom_attributes'] = ( $field['custom_attributes'] ?? array() ) + array( 'disabled' => 'disabled' );
				} else {
					$row['unchecked_value'] = 'no';
				}

				$row['value'] = Forms::is_checked( $row['value'] ) ? 'yes' : 'no'; // WooCommerce checks the box only for 'yes'.
				woocommerce_wp_checkbox( array( 'checked_value' => 'yes' ) + $row );
				break;
			case 'select':
				woocommerce_wp_select( $row );
				break;
			case 'multiselect':
				if ( ! Forms::is_disabled( $field ) ) {
					echo Forms::render_hidden_input( $key, '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_hidden_input() escapes the input.
				}

				$row['name']              = "{$key}[]";
				$row['custom_attributes'] = ( $field['custom_attributes'] ?? array() ) + array( 'multiple' => 'multiple' );
				woocommerce_wp_select( $row );
				break;
		}
	}

	/**
	 * Returns the meta key the field stores under, its name or its id without brackets.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   ProductField $field The field.
	 *
	 * @return  string
	 */
	protected function get_key( array $field ): string {
		return \rtrim( $field['name'] ?? $field['id'], '[]' );
	}

	/**
	 * Returns the product that WooCommerce's product data box is editing, or null outside it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  \WC_Product|null
	 */
	protected function get_edited_product(): ?\WC_Product {
		$product = $GLOBALS['product_object'] ?? null;
		return $product instanceof \WC_Product ? $product : null;
	}

	// endregion
}
