# Changelog

All notable changes to `tiparna/framework-settings` are documented in this file. Format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), versioning follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Pending entries live in the monorepo's [`changelog/settings/`](https://github.com/tiparna/framework/tree/trunk/changelog/settings) — add via `composer changelog:add settings`. Aggregate them into a release as its [`CONTRIBUTING.md`](https://github.com/tiparna/framework/blob/trunk/CONTRIBUTING.md) describes.

## 2.0.0-rc.1 - 2026-12-25
### Changed
- Complete rewrite. Options pages and edit-screen forms are declared as data, which WordPress's own APIs render, validate and save.
