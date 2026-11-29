# Changelog

## [0.2.1](https://github.com/smededwards/sinora/compare/v0.2.0...v0.2.1) (2026-11-29)


### Features

* **app:** build Sinora reading MVP ([677b88d](https://github.com/smededwards/sinora/commit/677b88d03a5a299bc13437fd17b804940e4c50a3))


### Bug Fixes

* **local:** isolate Sinora Docker volumes ([e822d11](https://github.com/smededwards/sinora/commit/e822d1119e7c08f0ef04e3ac005ab462c883b5e0))

## [0.1.0] - Unreleased

### Added

- Create the standalone Laravel Sinora application.
- Mirror Effemeral’s CI, Docker, PHPStan, Pint, PHPUnit, and project-skill conventions.
- Add shared Traefik HTTPS routing for `app.sinora.local`.
- Add OPML import with folder-to-tag preservation and feed health tracking.
- Add RSS/Atom parsing with feed-provided article content and featured media.
- Add the initial Vue web Sinora shell.
- Add the eight recommended feeds to the seed list.

### Known limitations

- Authentication, Android packaging, browser capture, offline downloads, and cross-client sync remain planned work.
- Docker URL verification is pending because the local Docker daemon was unavailable during setup.
