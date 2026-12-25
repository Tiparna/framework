<?php declare( strict_types=1 );
/**
 * Plugin Name: Acme End-to-End
 *
 * Shows a dismissible site notice, adds an object form to posts and queues a one-shot notice with a link whenever a post saves other than as an auto-draft, so the end-to-end spec runs the framework's inline scripts in a browser.
 *
 * @package Acme
 */

use Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Tiparna\Framework\Core\AdminNotice\Notice;
use Tiparna\Framework\Core\AdminNotice\NoticeScope;
use Tiparna\Framework\Core\AdminNotice\NoticeType;
use Tiparna\Framework\Core\Infrastructure\Logging\ErrorLogLogger;
use Tiparna\Framework\Core\PluginIdentity;
use Tiparna\Framework\Settings\EditScreen\Hosts\PostMetaBox;
use Tiparna\Framework\Settings\EditScreen\ObjectForm;
use Tiparna\Framework\Settings\EditScreen\ObjectFormDefinitionInterface;

// wp-env maps the repository to wp-content/mu-plugins/framework and this directory into the plugins directory.
require_once WPMU_PLUGIN_DIR . '/framework/vendor/autoload.php';

$acme_identity = new PluginIdentity( __FILE__, 'acme-e2e', 'acme_e2e' );
$acme_notices  = new AdminNotices( $acme_identity, new ErrorLogLogger( $acme_identity ) );

register_activation_hook(
	__FILE__,
	static function () use ( $acme_notices ): void {
		$acme_notices->add( new Notice( 'welcome', 'Welcome to the end-to-end site.', NoticeType::Info, NoticeScope::Site, persistent: true, capability: 'manage_options' ) );
	}
);

register_deactivation_hook(
	__FILE__,
	static function () use ( $acme_notices ): void {
		$acme_notices->remove( 'welcome', NoticeScope::Site );
	}
);

add_action(
	'plugins_loaded',
	static function () use ( $acme_identity, $acme_notices ): void {
		$acme_notices->register_hooks();

		$definition = new class() implements ObjectFormDefinitionInterface {
			#[\Override]
			public function get_object_form( string $form_id, int $object_id ): array {
				return array(
					'title'      => 'Acme details',
					'capability' => 'edit_posts',
					'fields'     => array(
						array(
							'id'    => 'acme_e2e_note',
							'type'  => 'text',
							'title' => 'Note',
						),
					),
				);
			}
		};
		new ObjectForm( $acme_identity, 'acme_e2e_details', $definition, new PostMetaBox( array( 'post' ) ), $acme_notices )->register_hooks();
	}
);

add_action(
	'save_post_post',
	static function ( int $post_id, WP_Post $post ) use ( $acme_notices ): void {
		// Opening a new post saves an auto-draft, whose notice the editor would deliver as it loads.
		if ( 'auto-draft' !== $post->post_status ) {
			$acme_notices->add( new Notice( 'saved', 'Saved &amp; filed. Read <a href="https://example.org/guide">the guide</a>.', NoticeType::Success ) );
		}
	},
	10,
	2
);
