# framework

A modular framework for WordPress plugins that read as hand-written WordPress code: five packages, each building only on the one below it, with each plugin shipping its own scoped copy.

## Architecture

Monorepo publishing five Composer packages:

| Package | Purpose |
| --- | --- |
| `tiparna/framework-bootstrap` | The code a WordPress plugin runs before its autoloader. It parses on PHP 7.4, so a site below the plugin's floors gets a notice instead of a fatal error and still receives the release that fixes it. |
| `tiparna/framework-shared` | The WordPress-free building blocks every framework package shares, kept portable enough to work unchanged in any PHP project. |
| `tiparna/framework-core` | The plugin kernel. A plugin is composed of small components that load only where they apply, on WordPress's own APIs, with the infrastructure WordPress leaves every plugin to rebuild. |
| `tiparna/framework-settings` | Settings screens and edit-screen fields declared as data, so WordPress's own APIs render, validate and save them and a plugin never hand-writes form handling. |
| `tiparna/framework-woocommerce` | The framework's settings, edit-screen and logging helpers carried onto WooCommerce's own screens and APIs, for plugins that extend WooCommerce. |

The packages form a stack: core builds on bootstrap and shared, settings on core, and woocommerce on settings, and shared also installs alone. Each package's README covers installing, prefixing and using it.

## Requirements

- **PHP**: the floor `composer.json` declares under `require.php`; each package's `composer.json` declares its own, the bootstrap package's lower
- **WordPress**: the highest floor the package manifests declare under `extra.requires-wp`
- **Node.js and npm**: the versions `package.json` declares under `engines`
- **Docker**: for the wp-env environments

## Development

Install the PHP and Node dependencies and start the development site on <http://localhost:8800>:

```sh
npm run setup
```

wp-env publishes the development site on every network interface, with fixed development credentials, so other devices on the local network can reach it.

Run the manifest and changelog checks, PHPCS, PHPStan, and the Unit and Integration suites, starting the tests environment as needed:

```sh
composer quality-check
```

Install the browser the end-to-end suite runs in, initially and after a Playwright update that needs a new browser revision:

```sh
npx playwright install chromium
```

Run the end-to-end suite:

```sh
npm run test:e2e
```

[CONTRIBUTING.md](CONTRIBUTING.md) gives the checks to run before a pull request, and [the tests guide](tests/README.md) describes the suites and how CI runs them.
