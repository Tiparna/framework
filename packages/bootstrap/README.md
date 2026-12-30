# framework-bootstrap

The code a WordPress plugin runs before its autoloader. It parses on PHP 7.4, so a site below the plugin's floors gets a notice instead of a fatal error and still receives the release that fixes it.

## Requirements

It requires no other framework package. Its `composer.json` holds its PHP floor under `require.php` and its WordPress floor, which its updater needs, under `extra.requires-wp`; a plugin's `Requires PHP` and `Requires at least` headers meet them. A plugin's own floors are usually higher, and the floor gate runs below them, which is its purpose.

## Installation

The packages are not on Packagist, and Composer reads repositories only from the plugin's own `composer.json`, so a plugin lists the package's `vcs` repository. It requires the package for development only, because it ships a prefixed copy instead:

```json
{
	"require-dev": {
		"tiparna/framework-bootstrap": "^2.0"
	},
	"repositories": [
		{ "type": "vcs", "url": "https://github.com/tiparna/framework-bootstrap" }
	],
	"minimum-stability": "dev",
	"prefer-stable": true
}
```

`prefer-stable` installs the newest release that satisfies `^2.0`, and `minimum-stability` lets Composer take the development branch where no release does.

## Prefixing

WordPress loads every plugin into one PHP process, so each plugin ships the package prefixed under its own namespace. Two plugins that ship it unprefixed fatal with "Cannot redeclare class …" once both load it. WordPress symbols stay global.

[tiparna/configs](https://github.com/tiparna/configs) prefixes the package with php-scoper into `vendor-prefixed/` after every development install, and a later `composer install --no-dev` keeps that output, so a build runs both, in that order. The package loads by path, never through an autoloader, so the plugin adds to its `composer.json`:

```json
{
	"require-dev": {
		"humbug/php-scoper": "^0.18",
		"tiparna/configs": "^2.0"
	},
	"scripts": {
		"post-autoload-dump": [ "Tiparna\\Config\\Composer\\ScopePhpDependencies::postAutoloadDump" ]
	},
	"extra": {
		"scoping-prefix": "Acme\\PersonaBootstrap\\Scoped"
	}
}
```

Its `scoper.inc.php` names the package to prefix:

```php
return ( require __DIR__ . '/vendor/tiparna/configs/php/php-scoper/scoper-base.inc.php' )( __DIR__, 'tiparna/framework-*' );
```

## Usage

The plugin's main file requires `load.php` from the prefixed copy, registers the updater and returns on a site below the plugin's floors, where WordPress core's own requirements message shows to users who can activate plugins:

```php
defined( 'ABSPATH' ) || exit;

$acme_pb_bootstrap = __DIR__ . '/vendor-prefixed/tiparna/framework-bootstrap/load.php';
if ( ! is_readable( $acme_pb_bootstrap ) ) { // The floor gate lives in the bootstrap package, so nothing built may load without it.
	add_action(
		'all_admin_notices',
		static function (): void {
			if ( current_user_can( 'activate_plugins' ) ) {
				printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html__( 'Acme Persona Bootstrap is missing some of its files, so its features stay off until the plugin is reinstalled.', 'acme-persona-bootstrap' ) );
			}
		}
	);
	return;
}

require_once $acme_pb_bootstrap;
Acme\PersonaBootstrap\Scoped\Tiparna\Framework\Bootstrap\Updater::register( __FILE__ ); // Before the floor gate, so a release that lowers the floors still reaches a site below them.
if ( ! Acme\PersonaBootstrap\Scoped\Tiparna\Framework\Bootstrap\Requirements::check_floors( __FILE__ ) ) {
	return;
}
```

The updater offers the plugin's GitHub releases through WordPress's own update screens while the plugin's `Update URI` header points at its github.com repository. It installs the release asset named after the plugin's text domain, such as `acme-persona-bootstrap.zip`. The `{text_domain}/github_updater/config` filter, named after the text domain with underscores for its dashes, such as `acme_persona_bootstrap/github_updater/config`, adjusts the updater's configuration, which its docblock in `src/Updater.php` describes. It offers only tags such as `v2.1.0` or `v2.1.0-rc.1`, whose optional suffix is `-dev`, `-alpha`, `-beta` or `-rc` in lowercase, optionally numbered, because PHP's `version_compare()` misorders other suffixes, such as `-pre`, `-patch` or `-Beta`.

A private repository needs a token, which the plugin passes as the second argument, from a constant that each site defines in its `wp-config.php`: `defined( 'ACME_GITHUB_TOKEN' ) && is_string( ACME_GITHUB_TOKEN ) ? ACME_GITHUB_TOKEN : ''`.

A fine-grained personal access token with read access to the repository's contents is enough. Give it no more: every site that holds the token can use it, and one that may write could publish a release to all of them. The updater sends the token to GitHub's API alone and stores it nowhere. While GitHub refuses the token, as it does once the token expires, or while the site defines none, the Plugins and Updates screens show an error with GitHub's answer to users who can activate plugins. Without a second argument the repository counts as public, and no error shows.

A plugin that wordpress.org updates ships without the updater, because the directory's rules forbid a plugin an updater of its own. Its main file leaves out the `Updater::register()` line, and its `scoper.inc.php` calls `notPath( 'src/Updater.php' )` on each finder under the `finders` key of the config before it returns the config. `load.php` then loads the other classes alone.

`AdminNotice::print()` prints a notice to users who can activate plugins, as `wp_admin_notice()` prints it, so a plugin can report a problem before it boots:

```php
add_action(
	'all_admin_notices',
	static function (): void {
		Acme\PersonaBootstrap\Scoped\Tiparna\Framework\Bootstrap\AdminNotice::print( esc_html__( 'Acme Persona Bootstrap is running.', 'acme-persona-bootstrap' ), array( 'type' => 'info' ) );
	}
);
```

## Limitations

A plugin built on the package meets these limitations:

1. If `load.php` exists but `src/AdminNotice.php` or `src/Requirements.php` is missing, an entry that requires it outside a `try`, as the one above does, fatals at include, while one that requires it inside a `try` can catch the failure and show a notice instead. An `uninstall.php` that requires it inside a `try` can likewise keep the plugin's data on a web request and rethrow under WP-CLI, which then keeps the files. On PHP 7.4 a failed `require` is fatal at include either way. A missing `src/Updater.php` fails only where the entry calls `Updater::register()`, since `load.php` skips it. Without `vendor-prefixed/` the updater never registers, so such an install gets no update offers.
2. Core prints its boot, requirement and migration notices, and woocommerce its notice of an unmet WooCommerce requirement, through `AdminNotice`, so a plugin that uses either without requiring `load.php` fatals when one of those notices renders.
3. Update offers come only from WordPress's own plugin update check. The updater caches each channel's release for an hour, or for five minutes when it found none, so a new release reaches the update check, Check again included, only once that cache expires. While its wordpress.org request fails, the check offers no Update URI release, so a new release waits for a later check that succeeds. A plugin active only on sites other than the main one is never offered a release, because WordPress checks only on the main site and in the network admin.

## Contract and versioning

Each framework package has a version of its own and is released without the others; this one's [changelog](CHANGELOG.md) records its releases. A package's `composer.json` names the lowest version it needs of the package below it, so a plugin may update one and keep another.

The 2.x contract is every public class, interface, enum, method, property and constant, the protected members of non-final classes, and the hook and priority each public callback method is registered on, unless tagged `@internal`. A `protected(set)` property is contract for reading, by its name and declared type. `@internal`, `private` and protected-on-final members are not contract, and an `@internal` symbol serves only its own package, because a caret edge installs a package beside an older or newer release of another. Hook names and their arguments and the path of bootstrap's `load.php` are contract too, and so are the array shapes that a public method takes or returns, with the names of their PHPStan types, each error code that a public method's docblock names, and each option key, meta key and REST route that a package's README names.

Releases follow SemVer on this contract from the first tag: a break of it ships as the next major, and internals change in any release. Plugins on different majors run side by side, because each ships its own prefixed copy.

This package is developed in the [framework](https://github.com/tiparna/framework) monorepo, which holds its issues and pull requests.
