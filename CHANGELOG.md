# Changelog

## Unreleased

- Add a queued backfill command for pending article extraction.

- Add a mark-all-as-read action for active feeds.

- Add reader-journey and native offline-store smoke coverage.

- Add tested FIFO offline share capture queueing with duplicate URL suppression.
- Add regression coverage for offline article-state recovery after reconnecting.
- Add feeds from the reader with optional existing or new tag assignment and queued initial refresh.
- Add reversible feed unsubscribe that preserves articles, history, and offline content.
- Add inline tag rename and safe tag deletion without deleting associated feeds.
- Validate captured URLs, including offline sync mutations, against the outbound request safety policy.
- Refresh the reader visual system with Tailwind colour tokens, a consistent light reading canvas, warm yellow highlights, clearer active navigation, and stronger keyboard focus states.
- Add user-selected automatic offline downloads for feeds and tags.
- Resolve offline article state mutations with client-timestamp last-write-wins handling.
- Synchronise queued article state and pulled server state after reconnecting.
- Add an HTTPS-only Android WebView shell and debug APK build instructions.
- Add authenticated OPML export with feed tags and source URLs.
- Add bounded feed refresh retries and clearer XML/parser error messages.
- Add production deployment, backup, restore, and recovery guidance.

## [0.1.0] - Unreleased

### Added

- Create the standalone Laravel Sinora application.
- Mirror Effemeral’s CI, Docker, PHPStan, Pint, PHPUnit, and project-skill conventions.
- Add shared Traefik HTTPS routing for `app.sinora.local`.
- Add OPML import with folder-to-tag preservation and feed health tracking.
- Add RSS/Atom parsing with feed-provided article content and featured media.
- Add the initial Vue web Sinora shell with sign-in, feed refresh, capture, read/save state, and downloads.
- Queue feed ingestion through the Redis worker and report refreshes as queued work.
- Add feed health details and targeted retry controls for failed feeds.
- Add a Manifest V3 browser extension for saving the active page to Sinora.
- Add an installable PWA share target for saving URLs from Android browsers.
- Queue capture requests locally while the client is offline and sync them on reconnect.
- Store downloaded article content and featured images locally for offline reading.
- Add manual feed and tag downloads for offline reading.
- Add removal controls for downloaded articles.
- Add queued canonical article extraction with feed excerpt fallback.
- Add extraction status and manual retry controls for article pages.
- Add article search across feed metadata and readable content.
- Scroll the reader to the article heading when opening an article.
- Add authenticated pull/push sync endpoints with idempotent mutation IDs.
- Add the eight recommended feeds to the seed list.
- Add the Android offline API contract and local Docker volume isolation.
- Add native SQLite storage for downloaded articles in the Android shell.

### Known limitations

- Native Android packaging, browser extension capture, and full cross-client sync remain planned work.
