# Contributing

Each package keeps to the dependency edges that [AGENTS.md](AGENTS.md) maps, because a plugin ships only the closure of the packages it requires. A pull request that adds an edge explains why the package needs it.

## Before opening a pull request

Install the dependencies on the PHP, Node and npm versions the README lists, then run the local equivalents of the CI checks. The lowest-versions run rewrites the `composer.json` and `composer.lock` of consumer-a and of three personas, which the `git checkout` restores, so commit any change to them first.

```sh
npm run packages-install:all
npx playwright install chromium
npm run quality-check:all
composer test:integration:multisite
composer test:integration:php74
composer test:integration:redis
composer test:integration:sqlite
composer test:integration:lowest
git checkout 'tests/Fixtures/*/composer.json' 'tests/Fixtures/*/composer.lock'
npm run audit
actionlint
zizmor .github/
```

## Changelog entries

Each user-visible change adds one fragment to every package it changes, so pull requests never conflict on a `CHANGELOG.md`:

```sh
composer changelog:add <package>
```

The command asks for the change's significance, its type and its entry, and writes the fragment to `changelog/<package>/<branch-name>`, which the pull request commits. CI validates the fragments with `composer changelog:validate`.

## Releases

Each package has a version of its own and is released without the others. A release writes the package's fragments into a new version block of its `CHANGELOG.md`, whose version the fragments' significance sets:

```sh
composer changelog:write <package>
```

A prerelease names its version instead: `composer changelog:write <package> -- --use-version=<version>`.

A change that needs something newer from the package below raises that package's constraint in the same commit, so no plugin installs the two in versions that do not fit. Release the lower package first, since the constraint resolves to a release only once its tag exists.

Land the release commit on trunk and wait for its Quality and Tests runs to pass. Then sign a tag on the commit and push it, which splits it to the package's mirror as `v<version>`, where consumers' `vcs` repositories find the release:

```sh
git tag -s <package>/v<version> -m <package>/v<version>
git push origin <package>/v<version>
```

## Floors

A floor raise, of `require.php`, `extra.requires-wp` or `extra.requires-wc`, lands in one commit with every constraint, header, README block, test and lock that names the version. A WooCommerce floor raise also moves `ActionSchedulerBackend::MINIMUM_VERSION` to the Action Scheduler version WooCommerce bundles.

## npm overrides

Dependabot does not maintain the npm `overrides` in `package.json`. Each lifts a package past a parent whose range keeps out a security fix, and `NpmOverridesTest` fails naming one that is no longer needed.

## Filing changes

- Keep one concern per pull request.
- Follow the code, documentation and commit conventions in [AGENTS.md](AGENTS.md).
