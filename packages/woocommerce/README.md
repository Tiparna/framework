# framework-woocommerce

The framework's settings, edit-screen and logging helpers carried onto WooCommerce's own screens and APIs, for plugins that extend WooCommerce.

## Requirements

It builds on framework-settings, which brings framework-core and framework-bootstrap. Its `composer.json` holds its PHP floor under `require.php`, its WordPress floor under `extra.requires-wp`, its WooCommerce floor under `extra.requires-wc` and WooCommerce under `extra.requires-plugins`, which a plugin's `Requires PHP`, `Requires at least`, `WC requires at least` and `Requires Plugins` headers meet. `WooCommerceRequirement` checks the plugin's own `WC requires at least` header at runtime.

## Installation

The packages are not on Packagist, and Composer reads repositories only from the plugin's own `composer.json`, so a plugin lists one `vcs` repository for each package of the stack. It requires the package for development only, because it ships a prefixed copy instead:

```json
{
	"require-dev": {
		"tiparna/framework-woocommerce": "^2.0"
	},
	"repositories": [
		{ "type": "vcs", "url": "https://github.com/tiparna/framework-bootstrap" },
		{ "type": "vcs", "url": "https://github.com/tiparna/framework-core" },
		{ "type": "vcs", "url": "https://github.com/tiparna/framework-settings" },
		{ "type": "vcs", "url": "https://github.com/tiparna/framework-woocommerce" }
	],
	"minimum-stability": "dev",
	"prefer-stable": true
}
```

`prefer-stable` installs the newest release that satisfies `^2.0`, and `minimum-stability` lets Composer take the development branch where no release does.

## Prefixing

WordPress loads every plugin into one PHP process, so each plugin ships the framework prefixed under its own namespace. Two plugins that ship the packages unprefixed fatal with "Cannot redeclare class …" once both load bootstrap's files, and their autoloaded classes resolve to one plugin's copy, chosen by the order the plugins load in, so the other plugin silently runs it. WordPress, WooCommerce (`WC_*`, `wc_*`, `WC()`, `Automattic\WooCommerce\*`) and Action Scheduler (`as_*`, `ActionScheduler*`) symbols stay global, and `Psr\*` is prefixed with the framework, so the plugin's container and logger implement the same prefixed interfaces.

[tiparna/configs](https://github.com/tiparna/configs) prefixes the packages with php-scoper into `vendor-prefixed/` after every development install, and a later `composer install --no-dev` keeps that output, so a build runs both, in that order. It also replaces the framework's text domain with the plugin's `extra.text-domain`, failing the build if any of the framework's survives. WooCommerce's stubs tell it which symbols WooCommerce defines. The plugin adds to its `composer.json`:

```json
{
	"require-dev": {
		"humbug/php-scoper": "^0.18",
		"php-stubs/woocommerce-stubs": "^11.3",
		"tiparna/configs": "^2.0"
	},
	"autoload": {
		"psr-4": { "Acme\\PersonaWooCommerce\\": "src/" },
		"files": [ "vendor-prefixed/scoper-autoload.php" ]
	},
	"scripts": {
		"post-autoload-dump": [ "Tiparna\\Config\\Composer\\ScopePhpDependencies::postAutoloadDump" ]
	},
	"extra": {
		"scoping-prefix": "Acme\\PersonaWooCommerce\\Scoped",
		"text-domain": "acme-persona-woocommerce"
	}
}
```

Its `scoper.inc.php` names the packages to prefix:

```php
return ( require __DIR__ . '/vendor/tiparna/configs/php/php-scoper/scoper-base.inc.php' )( __DIR__, 'tiparna/framework-*' );
```

## Usage

`Logging/` extends core's logging and `EditScreen/` settings' object forms, while `ProductData/` and `Setting/` are WooCommerce screens built on settings' `Forms`. A component constructs each helper in its `register_hooks()` and calls the helper's own: a `SettingsTab` adds a WooCommerce settings tab, and a `SettingsSection` adds a section to any tab that returns no fields for a section it does not define, as WooCommerce's own tabs and a `SettingsTab` do. An `OrderMetaBox` hosts an object form on the order edit screens and stores through `OrderMetaStore`, and `ProductMeta::get_value()` reads a product field's stored value, or a fallback only where the meta is absent.

The plugin's main file defines its file constant and loads bootstrap's prefixed copy as bootstrap's README shows, then requires its autoloader once the floor check passes and boots the plugin from a static closure on `plugins_loaded` at priority 15:

```php
require_once __DIR__ . '/vendor/autoload.php';

add_action(
	'plugins_loaded',
	static function (): void {
		( new Acme\PersonaWooCommerce\Plugin() )->boot();
	},
	15
);
```

The helpers need no kernel. The plugin's `boot()`, which runs after WooCommerce has loaded, builds its `PluginIdentity`, checks WooCommerce against the floor its entry file declares, and registers a product data tab, a settings tab and a box on the order edit screen, whose rejections core's `AdminNotices` reports:

```php
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\Settings\EditScreen\ObjectForm;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\WooCommerce\EditScreen\Hosts\OrderMetaBox;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\WooCommerce\EditScreen\Stores\OrderMetaStore;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\WooCommerce\Logging\WooCommerceLogger;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\WooCommerce\ProductData\ProductDataTab;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\WooCommerce\Setting\SettingsTab;
use Acme\PersonaWooCommerce\Scoped\Tiparna\Framework\WooCommerce\WooCommerceRequirement;

// ...

final class Plugin {
	// ...

	public function boot(): void {
		$identity = new PluginIdentity( ACME_PW_FILE, Packing::SLUG, Packing::PREFIX );
		if ( ! WooCommerceRequirement::check( $identity ) ) {
			return;
		}

		$notices = new AdminNotices( $identity, new WooCommerceLogger( $identity ) );
		$notices->register_hooks();

		new ProductDataTab( $identity, Packing::PREFIX, new Packing() )->register_hooks();
		new SettingsTab( Packing::PREFIX, new Packing() )->register_hooks();
		new ObjectForm( $identity, Packing::PREFIX, new Packing(), new OrderMetaBox(), $notices, new OrderMetaStore() )->register_hooks();
		add_action(
			'woocommerce_update_options_' . Packing::PREFIX,
			static function () use ( $identity ): void {
				new WooCommerceLogger( $identity, 'info' )->info( 'The packing settings were saved.' );
			}
		);
	}

	// ...
}
```

A definition object declares each screen's fields as data, which the helpers render, validate and save through WooCommerce's own screens. `ProductDataTab` adds its fields to a product as a whole and none to a variation, and leaves out a field without an id and reports it through `_doing_it_wrong()`:

```php
final class Packing implements ObjectFormDefinitionInterface, ProductDataTabDefinitionInterface, SettingsTabDefinitionInterface {
	// ...

	#[\Override]
	public function get_settings_tab( string $tab_id ): array {
		return array(
			'label'    => __( 'Packing', 'acme-persona-woocommerce' ),
			'sections' => array( '' => __( 'General', 'acme-persona-woocommerce' ) ),
		);
	}

	// ...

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

	// ...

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

	// ...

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

	// ...
}
```

The plugin's `uninstall.php` runs core's `Uninstaller` as core's README shows, and passes `MetaTypes::DEFINITIONS`, which name WooCommerce's order and order item meta tables, so the footprint's `order` and `order_item` kinds are deleted even while WooCommerce is inactive:

```php
try {
	Uninstaller::run(
		$acme_pw_identity,
		$acme_pw_footprint,
		array(
			'consent'    => array( 'option' => $acme_pw_consent ),
			'meta_types' => $acme_pw_meta_types,
		)
	);
} catch ( RuntimeException $exception ) {
	if ( defined( 'WP_CLI' ) && true === WP_CLI ) {
		throw $exception;
	}

	// wp_die() ends the request before WordPress deletes the files, so the next uninstall retries, and shows the reason where a throw shows only the critical-error page.
	wp_die( esc_html( $exception->getMessage() ), '', array( 'response' => 500 ) );
}
```

## Limitations

A plugin built on the package meets these limitations:

1. Over WC REST, `validate` receives WooCommerce's normalized value: unknown multiselect choices are already dropped and text already sanitized. A rejected value is not stored, but the response echoes it. Field ids are flat, because over WC REST the value of a grouped `option[key]` id never reaches `validate`. WC REST lists only WooCommerce's own field types, so custom-type and `checkboxes` fields are not reachable there. WooCommerce's `rest-api-v4` routes, a feature it ships off, store the fields on its own tabs through `update_option()`, so no `validate` or number bound runs there.
2. A product field's `validate` runs only on the classic product edit form; WC REST `meta_data`, CSV import and CRUD writes store what they are given.
3. WC-rendered controls carry WooCommerce's markup, and the row printed around a custom-type or `checkboxes` field on a WooCommerce settings screen or the product data panel, or around a `radio` field in that panel, imitates it. In the product data panel the row of a single control is a paragraph, which a help text holding a block element ends early. On a WooCommerce settings screen a field's `render` callable needs a type WooCommerce does not draw: on one of its own types WooCommerce draws its control and the callable never runs.
4. `ProductDataTab` reports a rejected field in the page's notices, not beside the field, which after the redirect shows its stored value rather than the rejected input.
5. Before WooCommerce 11.5, which removes it, with WooCommerce's beta `settings-ui` feature on, framework tabs and sections stay classic, except a section on the Products tab, which renders in its Settings UI through WooCommerce's adapter for that tab and saves through the same form post. A field the Settings UI's schema refuses, such as a `checkboxes` or custom-type field holding an array or a radio listing disabled choices, renders that section classic, with a `_doing_it_wrong` notice under `WP_DEBUG`; a field it has no control for, such as one of those types holding no array or WooCommerce's `color`, makes the page fail to render and offer WooCommerce's "Use classic settings" link, under which every field saves.
6. On a WooCommerce settings screen a cleared checkbox or multiselect posts nothing, so one the section does not render at save is stored cleared.

## Contract and versioning

Each framework package has a version of its own and is released without the others; this one's [changelog](CHANGELOG.md) records its releases. A package's `composer.json` names the lowest version it needs of the package below it, so a plugin may update one and keep another.

The 2.x contract is every public class, interface, enum, method, property and constant, the protected members of non-final classes, and the hook and priority each public callback method is registered on, unless tagged `@internal`. A `protected(set)` property is contract for reading, by its name and declared type. `@internal`, `private` and protected-on-final members are not contract, and an `@internal` symbol serves only its own package, because a caret edge installs a package beside an older or newer release of another. Hook names and their arguments and the path of bootstrap's `load.php` are contract too, and so are the array shapes that a public method takes or returns, with the names of their PHPStan types, each error code that a public method's docblock names, and each option key, meta key and REST route that a package's README names.

Releases follow SemVer on this contract from the first tag: a break of it ships as the next major, and internals change in any release. Plugins on different majors run side by side, because each ships its own prefixed copy.

This package is developed in the [framework](https://github.com/tiparna/framework) monorepo, which holds its issues and pull requests.
