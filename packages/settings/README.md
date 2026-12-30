# framework-settings

Settings screens and edit-screen fields declared as data, so WordPress's own APIs render, validate and save them and a plugin never hand-writes form handling.

## Requirements

It builds on framework-core, which brings framework-bootstrap. Its `composer.json` holds its PHP floor under `require.php` and its WordPress floor under `extra.requires-wp`, which a plugin's `Requires PHP` and `Requires at least` headers meet.

## Installation

The packages are not on Packagist, and Composer reads repositories only from the plugin's own `composer.json`, so a plugin lists one `vcs` repository for each package of the stack. It requires the package for development only, because it ships a prefixed copy instead:

```json
{
	"require-dev": {
		"tiparna/framework-settings": "^2.0"
	},
	"repositories": [
		{ "type": "vcs", "url": "https://github.com/tiparna/framework-bootstrap" },
		{ "type": "vcs", "url": "https://github.com/tiparna/framework-core" },
		{ "type": "vcs", "url": "https://github.com/tiparna/framework-settings" }
	],
	"minimum-stability": "dev",
	"prefer-stable": true
}
```

`prefer-stable` installs the newest release that satisfies `^2.0`, and `minimum-stability` lets Composer take the development branch where no release does.

## Prefixing

WordPress loads every plugin into one PHP process, so each plugin ships the framework prefixed under its own namespace. Two plugins that ship the packages unprefixed fatal with "Cannot redeclare class …" once both load bootstrap's files, and their autoloaded classes resolve to one plugin's copy, chosen by the order the plugins load in, so the other plugin silently runs it. WordPress, WooCommerce (`WC_*`, `wc_*`, `WC()`, `Automattic\WooCommerce\*`) and Action Scheduler (`as_*`, `ActionScheduler*`) symbols stay global, and `Psr\*` is prefixed with the framework, so the plugin's container and logger implement the same prefixed interfaces.

[tiparna/configs](https://github.com/tiparna/configs) prefixes the packages with php-scoper into `vendor-prefixed/` after every development install, and a later `composer install --no-dev` keeps that output, so a build runs both, in that order. It also replaces the framework's text domain with the plugin's `extra.text-domain`, failing the build if any of the framework's survives. The plugin adds to its `composer.json`:

```json
{
	"require-dev": {
		"humbug/php-scoper": "^0.18",
		"tiparna/configs": "^2.0"
	},
	"autoload": {
		"psr-4": { "Acme\\PersonaSettings\\": "src/" },
		"files": [ "vendor-prefixed/scoper-autoload.php" ]
	},
	"scripts": {
		"post-autoload-dump": [ "Tiparna\\Config\\Composer\\ScopePhpDependencies::postAutoloadDump" ]
	},
	"extra": {
		"scoping-prefix": "Acme\\PersonaSettings\\Scoped",
		"text-domain": "acme-persona-settings"
	}
}
```

Its `scoper.inc.php` names the packages to prefix:

```php
return ( require __DIR__ . '/vendor/tiparna/configs/php/php-scoper/scoper-base.inc.php' )( __DIR__, 'tiparna/framework-*' );
```

## Usage

An `OptionsPage` stores each field in its own option through the Settings API, and an `ObjectForm` stores each field on the edited object through a store. Both draw and sanitize their fields through `Forms`, which the woocommerce package's helpers also use. A field of a type `Forms` does not draw brings its own `render` and `validate`. The plugin's main file defines its file constant and loads bootstrap's prefixed copy as bootstrap's README shows, then requires its autoloader once the floor check passes and boots the plugin from a static closure on `plugins_loaded` at priority 15:

```php
require_once __DIR__ . '/vendor/autoload.php';

add_action(
	'plugins_loaded',
	static function (): void {
		( new Acme\PersonaSettings\Plugin() )->boot();
	},
	15
);
```

The helpers need no kernel. The plugin's `boot()` builds its `PluginIdentity` from the entry file, its slug and its prefix, and registers its settings page and a form on the post edit screen whose rejections core's `AdminNotices` reports, each taking the identity, whose slug roots their filters:

```php
use Acme\PersonaSettings\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Acme\PersonaSettings\Scoped\Tiparna\Framework\Core\Infrastructure\Logging\ErrorLogLogger;
use Acme\PersonaSettings\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Acme\PersonaSettings\Scoped\Tiparna\Framework\Settings\EditScreen\Hosts\PostMetaBox;
use Acme\PersonaSettings\Scoped\Tiparna\Framework\Settings\EditScreen\ObjectForm;
use Acme\PersonaSettings\Scoped\Tiparna\Framework\Settings\Option\OptionsPage;

// ...

final class Plugin {
	// ...

	public function boot(): void {
		$identity = new PluginIdentity( ACME_PS_FILE, Settings::SLUG, Settings::PREFIX );
		$notices  = new AdminNotices( $identity, new ErrorLogLogger( $identity ) );
		$notices->register_hooks();

		new OptionsPage( $identity, Settings::PREFIX, new Settings() )->register_hooks();
		new ObjectForm( $identity, Settings::PREFIX . '_details', new Details(), new PostMetaBox( array( 'post' ) ), $notices )->register_hooks();
	}

	// ...
}
```

A definition object declares the page and, apart, each tab's fields as data, so the page asks only for the fields of the tab it shows or saves. Each field is stored in the option its id names, which must start with the plugin's prefix and an underscore, since the page's capability writes it; the page leaves out any other field and reports it through `_doing_it_wrong()`. A number field is held to the `min`, `max` and `step` in its `custom_attributes`, and one with a `step` states its `min` too, from which both the browser and the save count the steps. A field's `validate` callback returns the value to store, or a `WP_Error` whose message the page shows while the stored value stays. Another plugin adds tabs through the `{root}/options_page/tabs` filter and their fields, or fields of an existing tab, through `{root}/options_page/fields`:

```php
final class Settings implements OptionsPageDefinitionInterface {
	// ...

	#[\Override]
	public function get_options_page( string $page_id ): array {
		return array(
			'parent_slug' => 'options-general.php',
			'capability'  => 'manage_options',
			'page_title'  => __( 'Acme Persona Settings', 'acme-persona-settings' ),
			'menu_title'  => __( 'Acme Persona Settings', 'acme-persona-settings' ),
			'tabs'        => array(
				array(
					'slug'  => 'general',
					'title' => __( 'General', 'acme-persona-settings' ),
				),
			),
		);
	}

	// ...

	#[\Override]
	public function get_tab_fields( string $page_id, string $tab_slug ): array {
		return match ( $tab_slug ) {
			'general' => array(
				array(
					'type'              => 'number',
					'id'                => 'acme_ps_limit',
					'title'             => __( 'Limit', 'acme-persona-settings' ),
					'default'           => '10',
					'custom_attributes' => array(
						'min'  => '1',
						'step' => '1',
					),
				),
			),
			default   => array(),
		};
	}

	// ...
}
```

A form's definition object declares its fields the same way, and the form leaves out a field without an id and reports it through `_doing_it_wrong()`. `PostMetaBox` shows the form on the edit screens of the post types it names, `UserProfile` on the profile screens and `TermForm` on the term edit screens of the taxonomies it names. Each host stores a field under its id as the object's meta through `MetadataStore`, unless the form takes another store, whose `update_values()` returns a `WP_Error` where a value was not stored; the form shows its message to the user who saved:

```php
final class Details implements ObjectFormDefinitionInterface {
	// ...

	#[\Override]
	public function get_object_form( string $form_id, int $object_id ): array {
		return array(
			'title'      => __( 'Details', 'acme-persona-settings' ),
			'capability' => 'edit_posts',
			'fields'     => array(
				array(
					'type'  => 'text',
					'id'    => '_acme_ps_subtitle',
					'title' => __( 'Subtitle', 'acme-persona-settings' ),
				),
			),
		);
	}

	// ...
}
```

## Limitations

A plugin built on the package meets these limitations:

1. The framework guarantees markup only for `Forms::render_control()`. Where a host's `has_paragraph_rows()` returns true, a help text holding a block element still ends the row's paragraph early, as in WooCommerce's own fields.
2. A number field with a `step` and no parseable `min` counts its steps from zero on save, while the browser counts them from the value the control renders with, so a rendered value off the grid from zero is rejected at each save, and where the browser validates the form, the field saves no other number. On the profile and in the block editor, which never validate the form, a number the browser cannot parse posts as empty and clears the stored value.
3. An object form field's `validate` runs only on its form; REST, imports, meta and order CRUD writes store what they are given, and so does a Custom Fields box for a key without a leading underscore: core's on a post type that supports `custom-fields`, orders in the posts table included, and WooCommerce's on the order tables' edit screen.
4. `OptionsPage` reports a rejected field in the page's notices, not beside the field, which after the redirect shows its stored value rather than the rejected input. `ObjectForm` reports it as a one-shot user notice through the plugin's `AdminNotices`, shown in the post editor after the save, or else on the user's next admin screen of the site it was saved on, the network and user admin counting as the main site's; a newer rejection of the same field, on any object, replaces it, and a rejection whose notice fails to save goes unreported. The error a store returns shows the same way. A post editor left open past its form's nonce life of 12 to 24 hours, while the heartbeat keeps WordPress's own nonces fresh, saves the post without the form's fields and reports nothing, as ACF's and Meta Box's forms do.

## Contract and versioning

Each framework package has a version of its own and is released without the others; this one's [changelog](CHANGELOG.md) records its releases. A package's `composer.json` names the lowest version it needs of the package below it, so a plugin may update one and keep another.

The 2.x contract is every public class, interface, enum, method, property and constant, the protected members of non-final classes, and the hook and priority each public callback method is registered on, unless tagged `@internal`. A `protected(set)` property is contract for reading, by its name and declared type. `@internal`, `private` and protected-on-final members are not contract, and an `@internal` symbol serves only its own package, because a caret edge installs a package beside an older or newer release of another. Hook names and their arguments and the path of bootstrap's `load.php` are contract too, and so are the array shapes that a public method takes or returns, with the names of their PHPStan types, each error code that a public method's docblock names, and each option key, meta key and REST route that a package's README names.

Releases follow SemVer on this contract from the first tag: a break of it ships as the next major, and internals change in any release. Plugins on different majors run side by side, because each ships its own prefixed copy.

This package is developed in the [framework](https://github.com/tiparna/framework) monorepo, which holds its issues and pull requests.
