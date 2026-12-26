# Changelog

All notable changes to `tiparna/framework-bootstrap` are documented in this file. Format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), versioning follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Pending entries live in the monorepo's [`changelog/bootstrap/`](https://github.com/tiparna/framework/tree/trunk/changelog/bootstrap) — add via `composer changelog:add bootstrap`. Aggregate them into a release as its [`CONTRIBUTING.md`](https://github.com/tiparna/framework/blob/trunk/CONTRIBUTING.md) describes.

## 2.0.0-rc.2 - 2026-12-26
### Added
- `Updater::register()` takes a token as its second argument, with which it offers the releases of a private repository. The Plugins and Updates screens show an error while GitHub refuses the token.

## 2.0.0-rc.1 - 2026-12-25
### Changed
- Complete rewrite. The package holds the floor gate, the GitHub updater and the status-notice printer, which a plugin loads by path before its autoloader.
