<?php declare( strict_types=1 );

namespace DeepWebSolutions\Framework\Settings\EditScreen\Hosts;

use DeepWebSolutions\Framework\Settings\EditScreen\ObjectForm;
use DeepWebSolutions\Framework\Settings\EditScreen\ObjectFormHostInterface;
use DeepWebSolutions\Framework\Settings\EditScreen\ObjectStoreInterface;
use DeepWebSolutions\Framework\Settings\EditScreen\Stores\MetadataStore;
use DeepWebSolutions\Framework\Settings\Forms;

\defined( 'ABSPATH' ) || exit;

/**
 * Hosts an object form in a meta box on the edit screens of posts of the given types, with the field rows stacked so that they fit any of the box's contexts.
 *
 * A row is a block, so a field's render callable may return block content.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-import-type Row from ObjectFormHostInterface
 */
final class PostMetaBox implements ObjectFormHostInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The form the box hosts.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     ObjectForm
	 */
	protected ObjectForm $form;

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @phpstan-param 'high'|'core'|'default'|'low' $priority
	 *
	 * @param   list<string> $post_types The post types whose edit screens show the box.
	 * @param   string       $context    Optional. The screen area the box shows in, as add_meta_box() takes it. Default is advanced.
	 * @param   string       $priority   Optional. The box's priority within its context, as add_meta_box() takes it. Default is default.
	 */
	public function __construct(
		protected array $post_types,
		protected string $context = 'advanced',
		protected string $priority = 'default'
	) {}

	// endregion

	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks( ObjectForm $form ): void {
		$this->form = $form;
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ), 10, 2 );
		add_action( 'save_post', array( $this, 'save_meta_box' ), 10, 2 );
		if ( \in_array( 'attachment', $this->post_types, true ) ) {
			add_action( 'edit_attachment', array( $this, 'save_attachment' ) ); // WordPress saves an attachment without firing save_post.
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_object_capability(): string {
		return 'edit_post';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_default_store(): ObjectStoreInterface {
		return new MetadataStore( 'post' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function has_paragraph_rows(): bool {
		return false;
	}

	/**
	 * Prints the form's rows stacked, a group's title as plain text, and needs no hosted form, so another host can print through it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string    $title The form's title, escaped, which the box's own title shows instead.
	 * @param   list<Row> $rows  The rows, one per field.
	 *
	 * @return  void
	 */
	#[\Override]
	public function render_rows( string $title, array $rows ): void {
		foreach ( $rows as $row ) {
			$heading = \is_null( $row['label_for'] ) ? '<span class="post-attributes-label">' . $row['title'] . '</span>' : '<label class="post-attributes-label" for="' . Forms::escape_attribute( $row['label_for'] ) . '">' . $row['title'] . '</label>';
			echo '<div class="form-field"><p class="post-attributes-label-wrapper">' . $heading . '</p>' . $row['control'] . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The form escapes titles and controls.
		}
	}

	// endregion

	// region HOOKS

	/**
	 * Adds the box to the edit screen of a post of the box's types when the form shows for it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $post_type The edited object's post type.
	 * @param   mixed  $post      The edited object, which is a comment on the comment edit screen.
	 *
	 * @return  void
	 */
	public function add_meta_box( string $post_type, mixed $post ): void {
		if ( ! $post instanceof \WP_Post || ! \in_array( $post_type, $this->post_types, true ) || ! $this->form->can_render( $post->ID ) ) {
			return;
		}

		// WordPress prints a box's title as markup and the block editor lists it as text, so the title goes in as the form defines it.
		add_meta_box( $this->form->get_id(), $this->form->get_title( $post->ID ), array( $this, 'render_meta_box' ), $post_type, $this->context, $this->priority );
	}

	/**
	 * Prints the form inside the box.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WP_Post $post The edited post.
	 *
	 * @return  void
	 */
	public function render_meta_box( \WP_Post $post ): void {
		$this->form->render( $post->ID );
	}

	/**
	 * Saves the form for a saved post of the box's types, which leaves out revisions and autosaves, whose post type is revision.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int      $post_id The saved post's id.
	 * @param   \WP_Post $post    The saved post.
	 *
	 * @return  void
	 */
	public function save_meta_box( int $post_id, \WP_Post $post ): void {
		if ( \in_array( $post->post_type, $this->post_types, true ) ) {
			$this->form->save( $post_id );
		}
	}

	/**
	 * Saves the form for a saved attachment, when attachments are among the box's types.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $attachment_id The saved attachment's id.
	 *
	 * @return  void
	 */
	public function save_attachment( int $attachment_id ): void {
		$this->form->save( $attachment_id );
	}

	// endregion
}
