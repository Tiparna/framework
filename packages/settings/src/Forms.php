<?php declare( strict_types=1 );

namespace Tiparna\Framework\Settings;

use Tiparna\Framework\Shared\Exception\InvalidArgumentException;

\defined( 'ABSPATH' ) || exit;

/**
 * Holds the form contract every settings helper and object form shares: the grammar of a form's id, the controls of its field arrays, the sanitizing of their submissions, the naming of their rejections and the preparation of their rows.
 *
 * A field array is a WooCommerce settings array whose title the host prints as the row label. Keys are added to the shape, never repurposed.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-type FieldValidator callable(mixed): (scalar|array<mixed>|\WP_Error|null)
 * @phpstan-type FieldRenderer  callable(array<string, mixed>, mixed, string, string, bool): string
 * @phpstan-type Field          array{type: string, id?: string, title?: string, desc?: string, desc_tip?: bool|string, default?: mixed, options?: array<int|string, string>, placeholder?: string, class?: string, css?: string, custom_attributes?: array<string, scalar>, disabled?: bool|list<int|string>, validate?: FieldValidator, render?: FieldRenderer}
 * @phpstan-type FieldRow       array{field: Field&array{id: string, title: string}, value: mixed, name: string, id: string, label_for?: string}
 */
final class Forms {
	// region FIELDS AND CONSTANTS

	/**
	 * The custom attributes each type's control gets unless its field sets them, merged under the field's own.
	 *
	 * A number input's default step of 1 would make a stored decimal invalid, and the browser would then refuse to submit the form.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array<string, array<string, string>>
	 */
	public const array DEFAULT_CUSTOM_ATTRIBUTES = array(
		'number' => array( 'step' => 'any' ),
	);

	/**
	 * The class each text-like control gets when its field sets none, as on WordPress core's settings screens.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array<string, string>
	 */
	protected const array SIZING_CLASSES = array(
		'text'     => 'regular-text',
		'email'    => 'regular-text',
		'url'      => 'regular-text',
		'number'   => 'small-text',
		'textarea' => 'large-text',
	);

	// endregion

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
	 * Returns the escaped markup of the field's control, without its row label.
	 *
	 * A group, as is_group() tells, renders in a fieldset its title names, or in its host's fieldset when it has no title. Phrasing content, for a host that prints a row's label and control in one paragraph and a group in a fieldset of its own, leaves a group's fieldset to its host whatever the group's title, and puts help in spans. A field with a render callable renders through it, and the callable receives the phrasing flag as its fifth argument, escapes, names and describes its control, prints its id through escape_attribute() as the row label does, and wraps a group the same way. Unless the field is disabled, the callable also prints a hidden empty input before its control, so that a field absent from a submission reads as unrendered or disabled.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Field  $field    The field.
	 * @param   mixed  $value    The stored value.
	 * @param   string $name     The name the control posts under.
	 * @param   string $id       The control's HTML id, which also prefixes the ids of its choices and help.
	 * @param   bool   $phrasing Optional. Whether the control renders as phrasing content. Default is false.
	 *
	 * @return  string
	 */
	public static function render_control( array $field, mixed $value, string $name, string $id, bool $phrasing = false ): string {
		if ( isset( $field['render'] ) ) {
			return $field['render']( $field, $value, $name, $id, $phrasing );
		}

		return match ( $field['type'] ) {
			'text', 'number', 'email', 'url' => self::render_input( $field, $value, $name, $id, $phrasing ),
			'textarea'                       => self::render_textarea( $field, $value, $name, $id, $phrasing ),
			'checkbox'                       => self::render_checkbox( $field, $value, $name, $id, $phrasing ),
			'select', 'multiselect'          => self::render_select( $field, $value, $name, $id, $phrasing ),
			'radio', 'checkboxes'            => self::render_choices( $field, $value, $name, $id, $phrasing ),
			default                          => '',
		};
	}

	/**
	 * Returns the accepted values and the rejections of a submission, keyed by field id, for the defined, present and enabled fields only.
	 *
	 * Absent, rejected and undefined ids stay out of the values. A field with validate hands its submission, alone, to the callable, which returns the value to store or a WP_Error, and no type sanitizer runs before or after it. Without validate, the field's type sanitizes the submission and checks its choices. Every WP_Error message is plain text, which the host escapes.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   list<Field>             $fields    The fields.
	 * @param   array<array-key, mixed> $submitted The unslashed submission, keyed by field id, in which a cleared multi-value field is an empty string.
	 *
	 * @return  array{values: array<string, scalar|array<mixed>|null>, errors: array<string, \WP_Error>}
	 */
	#[\NoDiscard]
	public static function sanitize_fields( array $fields, array $submitted ): array {
		$result = array(
			'values' => array(),
			'errors' => array(),
		);
		foreach ( $fields as $field ) {
			$id = $field['id'] ?? null;
			if ( \is_null( $id ) || ! \array_key_exists( $id, $submitted ) || self::is_disabled( $field ) ) {
				continue;
			}

			$raw = $submitted[ $id ];
			if ( '' === $raw && \in_array( $field['type'], array( 'multiselect', 'checkboxes' ), true ) ) {
				$raw = array();
			}

			if ( isset( $field['validate'] ) ) {
				$value = $field['validate']( $raw );
			} elseif ( isset( $field['render'] ) ) {
				$value = self::reject( 'missing_validate' );
			} else {
				$value = match ( $field['type'] ) {
					'text', 'textarea'          => self::sanitize_text( $field, $raw ),
					'email'                     => self::sanitize_email( $raw ),
					'url'                       => self::sanitize_url( $raw ),
					'number'                    => self::sanitize_number( $field, $raw ),
					'checkbox'                  => self::sanitize_checkbox( $raw ),
					'select', 'radio'           => self::sanitize_choice( $field, $raw ),
					'multiselect', 'checkboxes' => self::sanitize_choices( $field, $raw ),
					default                     => self::reject( 'unknown_type' ),
				};
			}

			if ( is_wp_error( $value ) ) {
				$result['errors'][ $id ] = $value;
			} else {
				$result['values'][ $id ] = $value;
			}
		}

		return $result;
	}

	/**
	 * Returns whether the field is disabled, which holds when its custom attributes carry disabled, whatever its value, or a checkbox's top-level disabled is truthy.
	 *
	 * That is where WooCommerce renders a control disabled, and browsers submit no disabled control. A radio's top-level disabled lists disabled choices instead, and other types ignore it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Field $field The field.
	 *
	 * @return  bool
	 */
	public static function is_disabled( array $field ): bool {
		return \array_key_exists( 'disabled', \array_change_key_case( $field['custom_attributes'] ?? array() ) ) || ( 'checkbox' === $field['type'] && (bool) ( $field['disabled'] ?? false ) );
	}

	/**
	 * Returns whether the field renders as a group in a fieldset its title names, which holds for a radio, a checkboxes group and a checkbox with a desc.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Field $field The field.
	 *
	 * @return  bool
	 */
	public static function is_group( array $field ): bool {
		return \in_array( $field['type'], array( 'radio', 'checkboxes' ), true ) || ( 'checkbox' === $field['type'] && '' !== ( $field['desc'] ?? '' ) );
	}

	/**
	 * Returns whether a checkbox's value counts as checked, which holds for yes, '1' and true.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $value The stored or submitted value.
	 *
	 * @return  bool
	 */
	public static function is_checked( mixed $value ): bool {
		return \in_array( $value, array( 'yes', '1', true ), true );
	}

	/**
	 * Returns the field's title, or its id when the title is empty, so that every row label, legend and rejection names its field.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Field $field The field.
	 *
	 * @return  string
	 */
	public static function get_title( array $field ): string {
		return '' !== ( $field['title'] ?? '' ) ? $field['title'] : ( $field['id'] ?? '' );
	}

	/**
	 * Returns the plain-text message for a rejected field, which names the field and adds the rejection's message when it has one.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string    $title The field's title.
	 * @param   \WP_Error $error The rejection.
	 *
	 * @return  string
	 */
	public static function get_rejection_message( string $title, \WP_Error $error ): string {
		$message = $error->get_error_message();
		if ( '' === $message ) {
			/* translators: %s: The field's title. */
			return \sprintf( __( '%s was not saved because its value is not valid, and keeps its previous value. The other changes were saved.', 'tiparna-framework' ), $title );
		}

		/* translators: 1: The field's title. 2: What to enter instead. */
		return \sprintf( __( '%1$s was not saved and keeps its previous value. The other changes were saved. %2$s', 'tiparna-framework' ), $title, $message );
	}

	/**
	 * Throws when the id is not valid as the id of a settings helper or an object form.
	 *
	 * The pattern accepts every v1 option key, meta key, prefix and slug, so that ports keep their keys.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $id The id.
	 *
	 * @throws  InvalidArgumentException Thrown when the id is not a valid helper id.
	 *
	 * @return  void
	 */
	public static function check_helper_id( string $id ): void {
		if ( 1 !== \preg_match( '/\A_?[a-z][a-z0-9_-]*\z/', $id ) ) {
			throw new InvalidArgumentException( "Helper id '$id' is not a lowercase letter, after an optional underscore, followed by lowercase letters, digits, underscores and hyphens." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Developer-facing, never rendered.
		}
	}

	/**
	 * Returns the markup of a hidden input.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $name  The name the input posts under.
	 * @param   string $value The value the input posts.
	 *
	 * @return  string
	 */
	public static function render_hidden_input( string $name, string $value ): string {
		return '<input' . self::render_attributes(
			array(
				'type'  => 'hidden',
				'name'  => $name,
				'value' => $value,
			)
		) . ' />';
	}

	/**
	 * Returns the value escaped for an HTML attribute, which the browser decodes back to the value exactly and which esc_attr() leaves unchanged.
	 *
	 * Its ampersands are encoded first, because esc_attr() leaves existing entities as they are, so a stored &amp; would otherwise post back as &.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $value The value.
	 *
	 * @return  string
	 */
	public static function escape_attribute( string $value ): string {
		return esc_attr( \str_replace( '&', '&amp;', $value ) );
	}

	/**
	 * Returns the row each field with an id renders as.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @internal
	 *
	 * @param   list<Field>             $fields The fields.
	 * @param   array<array-key, mixed> $values The stored values, keyed by field id.
	 * @param   string                  $prefix The prefix of the names and HTML ids, such as a form id, or an empty string where each field posts under its own id.
	 *
	 * @return  list<FieldRow>
	 */
	public static function get_rows( array $fields, array $values, string $prefix ): array {
		$rows = array();
		foreach ( $fields as $field ) {
			if ( ! isset( $field['id'] ) ) {
				continue;
			}

			$field['title'] = self::get_title( $field );

			$row = array(
				'field' => $field,
				'value' => \array_key_exists( $field['id'], $values ) ? $values[ $field['id'] ] : ( $field['default'] ?? '' ),
				'name'  => '' === $prefix ? $field['id'] : "{$prefix}[{$field['id']}]",
				'id'    => '' === $prefix ? $field['id'] : "$prefix.{$field['id']}",
			);
			if ( ! self::is_group( $field ) ) {
				$row['label_for'] = $row['id'];
			}

			$rows[] = $row;
		}

		return $rows;
	}

	// endregion

	// region HELPERS

	/**
	 * Returns the markup of a text, number, email or url input.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Field  $field    The field.
	 * @param   mixed  $value    The stored value.
	 * @param   string $name     The name the control posts under.
	 * @param   string $id       The control's HTML id.
	 * @param   bool   $phrasing Whether the control renders as phrasing content.
	 *
	 * @return  string
	 */
	protected static function render_input( array $field, mixed $value, string $name, string $id, bool $phrasing ): string {
		$help   = self::get_help( $field, $id );
		$custom = self::get_custom_attributes( $field ) + ( self::DEFAULT_CUSTOM_ATTRIBUTES[ $field['type'] ] ?? array() );

		$attributes = array(
			'type'             => $field['type'],
			'id'               => $id,
			'name'             => $name,
			'value'            => self::to_string( $value ),
			'class'            => $field['class'] ?? self::SIZING_CLASSES[ $field['type'] ],
			'style'            => $field['css'] ?? null,
			'placeholder'      => $field['placeholder'] ?? null,
			'disabled'         => self::is_disabled( $field ),
			'aria-describedby' => self::get_described_by( $help ),
		);

		return '<input' . self::render_attributes( $attributes, $custom ) . ' />' . self::render_help( $help, $phrasing );
	}

	/**
	 * Returns the markup of a textarea.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Field  $field    The field.
	 * @param   mixed  $value    The stored value.
	 * @param   string $name     The name the control posts under.
	 * @param   string $id       The control's HTML id.
	 * @param   bool   $phrasing Whether the control renders as phrasing content.
	 *
	 * @return  string
	 */
	protected static function render_textarea( array $field, mixed $value, string $name, string $id, bool $phrasing ): string {
		$help       = self::get_help( $field, $id );
		$attributes = array(
			'id'               => $id,
			'name'             => $name,
			'class'            => $field['class'] ?? self::SIZING_CLASSES['textarea'],
			'style'            => $field['css'] ?? null,
			'placeholder'      => $field['placeholder'] ?? null,
			'disabled'         => self::is_disabled( $field ),
			'aria-describedby' => self::get_described_by( $help ),
		);

		// HTML parsing drops a newline right after the opening tag, so one is printed for it to drop instead of the value's own.
		return '<textarea' . self::render_attributes( $attributes, self::get_custom_attributes( $field ) ) . ">\n" . esc_textarea( self::to_string( $value ) ) . '</textarea>' . self::render_help( $help, $phrasing );
	}

	/**
	 * Returns the markup of a checkbox, which posts yes when checked and the preceding hidden no otherwise.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Field  $field    The field.
	 * @param   mixed  $value    The stored value.
	 * @param   string $name     The name the control posts under.
	 * @param   string $id       The control's HTML id.
	 * @param   bool   $phrasing Whether the control renders as phrasing content.
	 *
	 * @return  string
	 */
	protected static function render_checkbox( array $field, mixed $value, string $name, string $id, bool $phrasing ): string {
		$help       = self::get_help( $field, $id );
		$disabled   = self::is_disabled( $field );
		$attributes = array(
			'type'             => 'checkbox',
			'id'               => $id,
			'name'             => $name,
			'value'            => 'yes',
			'class'            => $field['class'] ?? null,
			'style'            => $field['css'] ?? null,
			'checked'          => self::is_checked( $value ),
			'disabled'         => $disabled,
			'aria-describedby' => self::get_described_by( $help ),
		);
		$control    = ( $disabled ? '' : self::render_hidden_input( $name, 'no' ) ) . '<input' . self::render_attributes( $attributes, self::get_custom_attributes( $field ) ) . ' />';

		if ( '' === ( $field['desc'] ?? '' ) ) {
			return $control . self::render_help( $help, $phrasing );
		}

		$labeled = '<label' . self::render_attributes( array( 'for' => $id ) ) . '>' . $control . ' ' . wp_kses_post( $field['desc'] ) . '</label>' . self::render_help( $help, $phrasing );
		if ( $phrasing || '' === ( $field['title'] ?? '' ) ) {
			return $labeled;
		}

		return '<fieldset>' . self::render_legend( $field ) . $labeled . '</fieldset>';
	}

	/**
	 * Returns the markup of a select or multiselect.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Field  $field    The field.
	 * @param   mixed  $value    The stored value.
	 * @param   string $name     The name the control posts under.
	 * @param   string $id       The control's HTML id.
	 * @param   bool   $phrasing Whether the control renders as phrasing content.
	 *
	 * @return  string
	 */
	protected static function render_select( array $field, mixed $value, string $name, string $id, bool $phrasing ): string {
		$help     = self::get_help( $field, $id );
		$multiple = 'multiselect' === $field['type'];
		$disabled = self::is_disabled( $field );
		$chosen   = self::get_chosen( $value, $multiple );

		$options = '';
		foreach ( $field['options'] ?? array() as $key => $label ) {
			$options .= '<option' . self::render_attributes(
				array(
					'value'    => (string) $key,
					'selected' => \in_array( (string) $key, $chosen, true ),
				)
			) . '>' . esc_html( $label ) . '</option>';
		}

		$attributes = array(
			'id'               => $id,
			'name'             => $multiple ? $name . '[]' : $name,
			'multiple'         => $multiple,
			'class'            => $field['class'] ?? null,
			'style'            => $field['css'] ?? null,
			'disabled'         => $disabled,
			'aria-describedby' => self::get_described_by( $help ),
		);

		return ( $multiple && ! $disabled ? self::render_hidden_input( $name, '' ) : '' ) . '<select' . self::render_attributes( $attributes, self::get_custom_attributes( $field ) ) . '>' . $options . '</select>' . self::render_help( $help, $phrasing );
	}

	/**
	 * Returns the markup of a radio or checkboxes group, with positional choice ids so no choice key can collide with another id.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Field  $field    The field.
	 * @param   mixed  $value    The stored value.
	 * @param   string $name     The name the group posts under.
	 * @param   string $id       The HTML id that prefixes the choice and help ids.
	 * @param   bool   $phrasing Whether the group renders as phrasing content.
	 *
	 * @return  string
	 */
	protected static function render_choices( array $field, mixed $value, string $name, string $id, bool $phrasing ): string {
		$help     = self::get_help( $field, $id );
		$multiple = 'checkboxes' === $field['type'];
		$disabled = self::is_disabled( $field );
		$chosen   = self::get_chosen( $value, $multiple );
		$custom   = self::get_custom_attributes( $field );
		$hosted   = $phrasing || '' === ( $field['title'] ?? '' );

		$choices = $multiple && ! $disabled ? self::render_hidden_input( $name, '' ) : '';
		$index   = 0;
		foreach ( $field['options'] ?? array() as $key => $label ) {
			$attributes = array(
				'type'             => $multiple ? 'checkbox' : 'radio',
				'id'               => "$id.$index",
				'name'             => $multiple ? $name . '[]' : $name,
				'value'            => (string) $key,
				'class'            => $field['class'] ?? null,
				'style'            => $field['css'] ?? null,
				'checked'          => \in_array( (string) $key, $chosen, true ),
				'disabled'         => $disabled || self::is_disabled_choice( $field, $key ),
				'aria-describedby' => $hosted ? self::get_described_by( $help ) : null,
			);
			$choices   .= '<label' . self::render_attributes( array( 'for' => "$id.$index" ) ) . '><input' . self::render_attributes( $attributes, $custom ) . ' /> ' . esc_html( $label ) . '</label><br />';
			++$index;
		}

		if ( $hosted ) { // A host that names the group in a fieldset of its own passes no title or the phrasing flag.
			return $choices . self::render_help( $help, $phrasing );
		}

		return '<fieldset' . self::render_attributes( array( 'aria-describedby' => self::get_described_by( $help ) ) ) . '>' . self::render_legend( $field ) . $choices . self::render_help( $help, $phrasing ) . '</fieldset>';
	}

	/**
	 * Returns the screen-reader legend that names a fieldset by the field's title.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Field $field The field.
	 *
	 * @return  string
	 */
	protected static function render_legend( array $field ): string {
		return '<legend class="screen-reader-text"><span>' . esc_html( $field['title'] ?? '' ) . '</span></legend>';
	}

	/**
	 * Returns the markup of the help texts.
	 *
	 * A text sits in a paragraph, which WordPress's admin styles as a description, unless it holds an element that ends a paragraph, which would end it before that element and leave the element the control names empty, so such a text sits in a div. Phrasing content takes its texts in spans instead, since a paragraph holds no other element.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, string> $help     The help texts, keyed by their ids.
	 * @param   bool                  $phrasing Whether the control renders as phrasing content.
	 *
	 * @return  string
	 */
	protected static function render_help( array $help, bool $phrasing ): string {
		$html = '';
		foreach ( $help as $help_id => $text ) {
			$text = wp_kses_post( $text );
			$tag  = 'span';
			if ( ! $phrasing ) {
				$tag = 1 === \preg_match( '#<(?:address|article|aside|blockquote|details|dialog|div|dl|fieldset|figcaption|figure|footer|form|h[1-6]|header|hgroup|hr|main|menu|nav|ol|p|pre|search|section|table|ul)\b#i', $text ) ? 'div' : 'p';
			}

			$html .= "<$tag" . self::render_attributes(
				array(
					'class' => 'description',
					'id'    => $help_id,
				)
			) . ">$text</$tag>";
		}

		return $html;
	}

	/**
	 * Returns the attributes as HTML, where a custom attribute never sets one the framework sets or leaves off.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, string|bool|null> $own    The framework's attributes, where true prints a bare attribute and false or null prints none.
	 * @param   array<string, string>           $custom The field's custom attributes.
	 *
	 * @return  string
	 */
	protected static function render_attributes( array $own, array $custom = array() ): string {
		$html = '';
		foreach ( $own + $custom as $name => $value ) {
			if ( \is_null( $value ) || false === $value ) {
				continue;
			}

			$html .= true === $value ? " $name" : " $name=\"" . self::escape_attribute( $value ) . '"';
		}

		return $html;
	}

	/**
	 * Returns the field's help texts keyed by their ids: a desc that is not a checkbox's label, then a string desc_tip.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Field  $field The field.
	 * @param   string $id    The control's HTML id.
	 *
	 * @return  array<string, string>
	 */
	protected static function get_help( array $field, string $id ): array {
		$help = array();
		if ( 'checkbox' !== $field['type'] && '' !== ( $field['desc'] ?? '' ) ) {
			$help[ "$id.description" ] = $field['desc'];
		}

		if ( \is_string( $field['desc_tip'] ?? null ) && '' !== $field['desc_tip'] ) {
			$help[ "$id.help" ] = $field['desc_tip'];
		}

		return $help;
	}

	/**
	 * Returns the aria-describedby value that links the help texts, or null when there are none.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, string> $help The help texts, keyed by their ids.
	 *
	 * @return  string|null
	 */
	protected static function get_described_by( array $help ): ?string {
		return array() === $help ? null : \implode( ' ', \array_keys( $help ) );
	}

	/**
	 * Returns the field's custom attributes whose names are valid and not event handlers, lowercased and with string values.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Field $field The field.
	 *
	 * @return  array<string, string>
	 */
	protected static function get_custom_attributes( array $field ): array {
		$attributes = array();
		foreach ( $field['custom_attributes'] ?? array() as $name => $value ) {
			$name = \strtolower( (string) $name );
			if ( 1 === \preg_match( '/\A[a-z][a-z0-9-]*\z/', $name ) && ! \str_starts_with( $name, 'on' ) ) {
				$attributes[ $name ] = self::to_string( $value );
			}
		}

		return $attributes;
	}

	/**
	 * Returns the stored choices as strings, so integer-keyed options match the strings a form posts.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $value    The stored value.
	 * @param   bool  $multiple Whether the field holds a list of choices.
	 *
	 * @return  list<string>
	 */
	protected static function get_chosen( mixed $value, bool $multiple ): array {
		if ( ! $multiple ) {
			return array( self::to_string( $value ) );
		}

		return \is_array( $value ) ? \array_values( \array_map( self::to_string( ... ), $value ) ) : array();
	}

	/**
	 * Returns the submission as plain text without its tags, or a WP_Error when it is not text.
	 *
	 * WordPress's sanitizers encode a '<' that no '>' closes, and the quotes and ampersands after it. Every output escapes the stored text, so it holds them as typed, except a '<' that could open a tag, which stays encoded.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Field $field The field.
	 * @param   mixed $raw   The unslashed submission.
	 *
	 * @return  string|\WP_Error
	 */
	protected static function sanitize_text( array $field, mixed $raw ): string|\WP_Error {
		if ( ! self::is_text( $raw ) ) {
			return self::reject( 'invalid_value' );
		}

		$encoded = \str_replace( '&', '&amp;', (string) $raw ); // An entity the user typed then decodes back to itself.
		$text    = 'textarea' === $field['type'] ? sanitize_textarea_field( $encoded ) : sanitize_text_field( $encoded );
		return wp_specialchars_decode( (string) \preg_replace( '#&lt;(?=[a-z/!?])#i', '&amp;lt;', $text ), \ENT_QUOTES );
	}

	/**
	 * Returns the submission as a trimmed email address, or a WP_Error when sanitize_email() would empty or rewrite it, which would erase the stored address or store a different one.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $raw The unslashed submission.
	 *
	 * @return  string|\WP_Error
	 */
	protected static function sanitize_email( mixed $raw ): string|\WP_Error {
		if ( ! self::is_text( $raw ) ) {
			return self::reject( 'invalid_value' );
		}

		$email = \trim( (string) $raw );
		return '' === $email || ( sanitize_email( $email ) === $email && false !== is_email( $email ) ) ? $email : self::reject( 'invalid_email' );
	}

	/**
	 * Returns the submission as a URL safe to store, or a WP_Error when esc_url_raw() would empty it, as it does for a disallowed or mistyped scheme.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $raw The unslashed submission.
	 *
	 * @return  string|\WP_Error
	 */
	protected static function sanitize_url( mixed $raw ): string|\WP_Error {
		if ( ! self::is_text( $raw ) ) {
			return self::reject( 'invalid_value' );
		}

		$url = \trim( (string) $raw );
		if ( '' === $url ) {
			return '';
		}

		$safe = esc_url_raw( $url );
		return '' === $safe ? self::reject( 'invalid_url' ) : $safe;
	}

	/**
	 * Returns the submission as the canonical text of a number, or a WP_Error for anything else that is not empty, and for a number below the field's min, above its max or off the grid its step lays from its min, or from zero.
	 *
	 * The attributes are those the control renders with, read as the browser reads them, so an unparseable min or max is ignored and a step that is neither any nor a positive number counts as 1. The grid is checked on the decimal digits, which floating point cannot hold for a step such as 0.01, so a number whose digits at the grid's precision leave PHP's integer range is rejected.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Field $field The field.
	 * @param   mixed $raw   The unslashed submission.
	 *
	 * @return  string|\WP_Error
	 */
	protected static function sanitize_number( array $field, mixed $raw ): string|\WP_Error {
		if ( ! self::is_text( $raw ) ) {
			return self::reject( 'invalid_value' );
		}

		$text = \trim( (string) $raw );
		if ( '' === $text ) {
			return '';
		}

		$number = self::to_canonical_number( $text );
		if ( \is_null( $number ) ) {
			return self::reject( 'invalid_number' );
		}

		$attributes = self::get_custom_attributes( $field ) + self::DEFAULT_CUSTOM_ATTRIBUTES['number'];
		$min        = self::to_canonical_number( $attributes['min'] ?? '' );
		$max        = self::to_canonical_number( $attributes['max'] ?? '' );
		if ( ! \is_null( $min ) && self::compare_numbers( $number, $min ) < 0 ) {
			return self::reject( 'number_below_min', $min );
		}

		if ( ! \is_null( $max ) && self::compare_numbers( $number, $max ) > 0 ) {
			return self::reject( 'number_above_max', $max );
		}

		if ( 'any' === \strtolower( $attributes['step'] ) ) {
			return $number;
		}

		$step = self::to_canonical_number( $attributes['step'] );
		if ( \is_null( $step ) || '0' === $step || \str_starts_with( $step, '-' ) ) {
			$step = '1';
		}

		$base   = $min ?? '0';
		$places = \max( \array_map( static fn ( string $part ): int => \strlen( \explode( '.', "$part." )[1] ), array( $number, $base, $step ) ) );
		$scaled = array();
		foreach ( array( $number, $base, $step ) as $part ) {
			list( $whole, $fraction ) = \explode( '.', "$part." );
			$digits                   = \ltrim( \ltrim( $whole, '-' ) . \str_pad( $fraction, $places, '0' ), '0' );
			$scaled[]                 = \filter_var( ( \str_starts_with( $whole, '-' ) ? '-' : '' ) . ( '' === $digits ? '0' : $digits ), \FILTER_VALIDATE_INT );
		}

		// The difference between the number and the grid's origin must stay an integer too, which PHP would turn into a float past its range.
		list( $value, $origin, $interval ) = $scaled;
		if ( ! \is_int( $value ) || ! \is_int( $origin ) || ! \is_int( $interval ) || ( $origin < 0 ? $value > \PHP_INT_MAX + $origin : $value < \PHP_INT_MIN + $origin ) ) {
			return self::reject( 'invalid_number' );
		}

		return 0 === ( $value - $origin ) % $interval ? $number : self::reject( 'number_off_step', $step, $base );
	}

	/**
	 * Returns a number in HTML's floating-point grammar as its canonical text, without an exponent, a plus sign or padding zeros and with -0 as 0, or null for any other text and for a number a float cannot hold.
	 *
	 * The text keeps every digit given, because a float would round them. A number input renders any other numeric text, such as +1 or 1., as empty, so the next save would clear it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $text The text.
	 *
	 * @return  string|null
	 */
	protected static function to_canonical_number( string $text ): ?string {
		$text = \trim( $text );
		if ( 1 !== \preg_match( '/\A-?(?:\d+(?:\.\d+)?|\.\d+)(?:[eE][-+]?\d+)?\z/', $text ) || ! \is_finite( (float) $text ) ) {
			return null;
		}

		list( $mantissa, $exponent ) = \explode( 'e', \strtolower( $text ) ) + array( 1 => '0' );
		list( $whole, $fraction )    = \explode( '.', \ltrim( $mantissa, '-' ) ) + array( 1 => '' );
		$digits                      = $whole . $fraction;
		if ( '' === \trim( $digits, '0' ) ) {
			return '0';
		}

		if ( 0.0 === (float) $text ) { // Digits a float rounds to zero would take an exponent's worth of zeros to write out.
			return null;
		}

		$point = \strlen( $whole ) + (int) $exponent;
		if ( $point < 1 ) {
			$digits = \str_repeat( '0', 1 - $point ) . $digits;
			$point  = 1;
		}

		$digits   = \str_pad( $digits, $point, '0' );
		$whole    = \ltrim( \substr( $digits, 0, $point ), '0' );
		$fraction = \rtrim( \substr( $digits, $point ), '0' );

		return ( \str_starts_with( $mantissa, '-' ) ? '-' : '' ) . ( '' === $whole ? '0' : $whole ) . ( '' === $fraction ? '' : ".$fraction" );
	}

	/**
	 * Returns -1, 0 or 1 as the first canonical number is less than, equal to or greater than the second.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $first  The first number, as to_canonical_number() writes it.
	 * @param   string $second The second number, as to_canonical_number() writes it.
	 *
	 * @return  int
	 */
	protected static function compare_numbers( string $first, string $second ): int {
		$negative = \str_starts_with( $first, '-' );
		if ( \str_starts_with( $second, '-' ) !== $negative ) {
			return $negative ? -1 : 1;
		}

		list( $first_whole, $first_fraction )   = \explode( '.', \ltrim( $first, '-' ) ) + array( 1 => '' );
		list( $second_whole, $second_fraction ) = \explode( '.', \ltrim( $second, '-' ) ) + array( 1 => '' );
		$places                                 = \max( \strlen( $first_fraction ), \strlen( $second_fraction ) );
		$order                                  = ( \strlen( $first_whole ) <=> \strlen( $second_whole ) ) ?: ( \strcmp( $first_whole . \str_pad( $first_fraction, $places, '0' ), $second_whole . \str_pad( $second_fraction, $places, '0' ) ) <=> 0 );

		return $negative ? -$order : $order;
	}

	/**
	 * Returns yes or no for a checkbox submission, or a WP_Error for any other value.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $raw The unslashed submission.
	 *
	 * @return  string|\WP_Error
	 */
	protected static function sanitize_checkbox( mixed $raw ): string|\WP_Error {
		return match ( true ) {
			self::is_checked( $raw )                          => 'yes',
			\in_array( $raw, array( 'no', '', false ), true ) => 'no',
			default                                           => self::reject( 'invalid_choice' ),
		};
	}

	/**
	 * Returns the submitted choice of a select or radio as a string, or a WP_Error when it is not one of the field's enabled choices.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Field $field The field.
	 * @param   mixed $raw   The unslashed submission.
	 *
	 * @return  string|\WP_Error
	 */
	protected static function sanitize_choice( array $field, mixed $raw ): string|\WP_Error {
		if ( ! self::is_text( $raw ) ) {
			return self::reject( 'invalid_value' );
		}

		return \in_array( (string) $raw, self::get_allowed_choices( $field ), true ) ? (string) $raw : self::reject( 'invalid_choice' );
	}

	/**
	 * Returns the submitted choices of a multiselect or checkboxes group as a list of distinct strings, or a WP_Error when one is not among the field's choices.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Field $field The field.
	 * @param   mixed $raw   The unslashed submission.
	 *
	 * @return  list<string>|\WP_Error
	 */
	protected static function sanitize_choices( array $field, mixed $raw ): array|\WP_Error {
		if ( ! \is_array( $raw ) ) {
			return self::reject( 'invalid_value' );
		}

		$choices = array();
		foreach ( $raw as $choice ) {
			if ( ! self::is_text( $choice ) ) {
				return self::reject( 'invalid_value' );
			}

			$choices[] = (string) $choice;
		}

		return array() === \array_diff( $choices, self::get_allowed_choices( $field ) ) ? \array_values( \array_unique( $choices ) ) : self::reject( 'invalid_choice' );
	}

	/**
	 * Returns the keys of the field's enabled choices as strings, which is how a form posts them.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Field $field The field.
	 *
	 * @return  list<string>
	 */
	protected static function get_allowed_choices( array $field ): array {
		$allowed = array();
		foreach ( \array_keys( $field['options'] ?? array() ) as $key ) {
			if ( ! self::is_disabled_choice( $field, $key ) ) {
				$allowed[] = (string) $key;
			}
		}

		return $allowed;
	}

	/**
	 * Returns whether a radio's top-level disabled list names the choice, compared strictly with the choice's key as WooCommerce compares it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Field      $field The field.
	 * @param   int|string $key   The choice's key in the field's options.
	 *
	 * @return  bool
	 */
	protected static function is_disabled_choice( array $field, int|string $key ): bool {
		return 'radio' === $field['type'] && \is_array( $field['disabled'] ?? null ) && \in_array( $key, $field['disabled'], true );
	}

	/**
	 * Returns the rejection under the code, with the message that tells the user what to enter instead.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @phpstan-param 'invalid_value'|'invalid_choice'|'invalid_email'|'invalid_url'|'invalid_number'|'number_below_min'|'number_above_max'|'number_off_step'|'unknown_type'|'missing_validate' $code
	 *
	 * @param   string $code      The rejection's code.
	 * @param   string ...$values The values the message names, such as the bound a number missed.
	 *
	 * @return  \WP_Error
	 */
	protected static function reject( string $code, string ...$values ): \WP_Error {
		$message = match ( $code ) {
			'invalid_value'    => __( 'Enter a valid value.', 'tiparna-framework' ),
			'invalid_choice'   => __( 'Choose one of the available options.', 'tiparna-framework' ),
			'invalid_email'    => __( 'Enter a valid email address, such as name@example.com.', 'tiparna-framework' ),
			'invalid_url'      => __( 'Enter a valid URL, such as https://example.com.', 'tiparna-framework' ),
			'invalid_number'   => __( 'Enter a number, such as 12 or 3.5.', 'tiparna-framework' ),
			/* translators: %s: The smallest number the field accepts. */
			'number_below_min' => __( 'Enter a number of at least %s.', 'tiparna-framework' ),
			/* translators: %s: The largest number the field accepts. */
			'number_above_max' => __( 'Enter a number of at most %s.', 'tiparna-framework' ),
			/* translators: 1: The step between the numbers the field accepts. 2: The number the steps start from. */
			'number_off_step'  => __( 'Enter a number in steps of %1$s from %2$s.', 'tiparna-framework' ),
			'unknown_type'     => __( 'This field cannot be saved because its type is not supported.', 'tiparna-framework' ),
			'missing_validate' => __( 'This field cannot be saved because nothing validates its value.', 'tiparna-framework' ),
		};

		// Only a message that names values goes through sprintf(), so that a translation's literal percent sign cannot throw.
		return new \WP_Error( $code, array() === $values ? $message : \sprintf( $message, ...$values ) );
	}

	/**
	 * Returns whether the value is a string, an int or a finite float, the values a single-value field accepts.
	 *
	 * PHP 8.5 warns when it casts NAN to a string.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @phpstan-assert-if-true string|int|float $value
	 *
	 * @param   mixed $value The value.
	 *
	 * @return  bool
	 */
	protected static function is_text( mixed $value ): bool {
		return \is_string( $value ) || \is_int( $value ) || ( \is_float( $value ) && \is_finite( $value ) );
	}

	/**
	 * Returns a string, an int, a finite float or a bool as a string, and anything else as an empty string.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $value The value.
	 *
	 * @return  string
	 */
	protected static function to_string( mixed $value ): string {
		return \is_bool( $value ) || self::is_text( $value ) ? (string) $value : '';
	}

	// endregion
}
