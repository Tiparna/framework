# Tests

This document describes the framework's test suites, the fixture plugins and sites they run on, and how CI runs them; [AGENTS.md](../AGENTS.md) lists the environments and the rules a test follows.

- **Unit tests** (`tests/Unit/`) run in plain PHP with no WordPress loaded.
- **Integration tests** (`tests/Integration/`) run inside wp-env's `cli` container against real WordPress, hooks and users, on a single site with WooCommerce, and the `multisite` and `without-woocommerce` groups on a network without it. `test:integration` starts the tests environment before every run, which also applies any change to its config; `test:integration:run` skips that start, as CI does after starting the environment itself.
- **Fixture plugins** (`tests/Fixtures/consumer-a/`, `tests/Fixtures/consumer-b/`): consumer-a is a WooCommerce plugin built on all four packages, and consumer-b one built on every package but woocommerce. Each installs them through its own `composer.json`, scopes them with tiparna/configs and passes PHPStan on its own code, and the Integration tests run its production build through wp-admin requests.
- **Personas** (`tests/Fixtures/personas/`): one per stack, each requiring only the top package of its stack and built like the fixture plugins, so each production build holds exactly its scoped closure and nothing unscoped.
- **Prefer-lowest lane** (`tests/bin/prefer-lowest.sh`): consumer-a runs with its runtime packages locked at the lowest versions its constraints allow, so a minimum too low to work fails before a consumer installs it. The core, settings and woocommerce personas stay out of it until the mirrors carry release tags, since it locks their other framework packages at the lowest allowed tag.
- **CI** runs the Integration tests and the end-to-end spec once for the newest release of every WordPress branch from the floor up, read from WordPress's version API, so a new release joins without a change here, and runs the Unit and Integration tests again on the newest PHP; WordPress trunk and WooCommerce's trunk build run nightly, outside pull requests.
- **Object cache lanes** (`.wp-env.redis.json`, `.wp-env.sqlite.json`): the single-site Integration tests run again behind a Redis and behind a SQLite object cache, so the framework meets persistent object caches' serialization, lifetimes and failures.
- **PHP 7.4 tests** (`tests/Php74/`) run with the host's PHP and drive bootstrap's code on the `.wp-env.php74.json` site.
- **End-to-end tests** (`tests/EndToEnd/`) run in Chromium through Playwright on the tests environment, with the `tests/Fixtures/end-to-end/` plugin active, so each of the framework's inline scripts runs in a browser.
- **Type tests** (`tests/PHPStan/`) are files PHPStan analyzes during `lint:php`: `assertType()` calls pin inferred types, and each expected error carries a `@phpstan-ignore` naming its identifier, so the run fails when the error disappears.

## Mutation testing

Mutation testing changes the framework's code one small step at a time and reports the changes that no test notices. It runs on a developer's computer only: no workflow calls it, and it has no score floor. Each branch triages the mutants its run leaves escaped: a real gap gets a test, and a harmless mutant stays escaped and unlisted.

Both runs need a coverage driver, which the tests environment's `cli` container has once the site starts with Xdebug's coverage mode. The Integration run starts the site that way itself:

```sh
composer test:integration:mutation
```

It runs mutants side by side, each process on its own copy of the site's database, because the tests share site-wide rows. The Unit run needs only PHP with a driver, such as pcov:

```sh
composer test:unit:mutation
```

On a computer without a driver, the Unit run works in the same container:

```sh
npm run wp-env:tests:start -- --xdebug=coverage
node_modules/.bin/wp-env --config .wp-env.tests.json run cli --env-cwd=wp-content/mu-plugins/framework composer test:unit:mutation
```

Four limits apply when reading a report:

- A mutant can escape one suite and be caught by the other, so a gap is a mutant that neither suite catches.
- Infection changes only the lines that PHPUnit's own process runs, so the report is silent on code that the tests reach through an admin request alone.
- The Integration run leaves out the groups `local-environment`, `multisite`, `redis` and `without-woocommerce`, so a mutant that only their tests catch escapes.
- A mutant can look caught because of a neighbor: the processes share the plugins folder, and a mutant that runs into the time limit leaves its test's rows in its database.

Before writing a test for a gap, make the change by hand and run the tests.
