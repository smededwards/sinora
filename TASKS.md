# Sinora tasks

This is the working task ledger. GitHub issues and pull requests should link
back to the relevant milestone and keep the same acceptance criteria.

## v0.1.0 Foundation

- [x] Create standalone Laravel Sinora project.
- [x] Mirror Effemeral CI, skills, PHPStan, Pint, PHPUnit, and Docker conventions.
- [x] Configure `app.sinora.local` HTTPS routing through shared Traefik.
- [x] Add RSS/Atom parser coverage for feeds, entries, and featured media.
- [x] Import the supplied Inoreader OPML while excluding the five failed feeds.
- [x] Add the eight recommended seed feeds.
- [x] Store imported feeds, tags, articles, and feed health.
- [x] Render the first web reading queue.
- [x] Verify the Docker stack and HTTPS URL with the local Docker daemon.

## v0.2.0 Daily reading

- [x] Add closed single-user authentication for web, Android, and extension clients.
- [x] Add scheduled feed refresh.
- [x] Move article ingestion into queued jobs.
- [x] Persist read/unread and saved/unsaved article state.
- [x] Add article detail view using feed-provided content only.
- [x] Extract readable article content from canonical URLs with a feed excerpt fallback.
- [x] Show extraction state and allow an independent article extraction retry.
- [x] Search titles, feeds, authors, and article content.
- [x] Add feed health and failed-refresh controls.

## v0.3.0 Capture

- [x] Add URL capture endpoint with duplicate detection.
- [x] Add Chrome/Chromium Manifest V3 save extension.
- [x] Add Android share-sheet receiver for shared URLs.
- [x] Queue captures while the client is offline.

## v0.4.0 Offline

- [x] Add a local IndexedDB article store for the PWA MVP.
- [ ] Add a native Android SQLite article store when the native shell is introduced.
- [x] Add manual download for an article.
- [x] Add manual download for a feed or tag.
- [x] Store feed content and optional featured image for downloaded articles.
- [x] Add Downloads view and remove-download action.
- [x] Add user-selected automatic offline downloads for feeds and tags.
- [ ] Test airplane-mode reading on the Pixel 6.

## v0.5.0 Sync

- [x] Add pull/push sync endpoints with idempotent mutation IDs.
- [ ] Implement last-write-wins state resolution.
- [ ] Synchronise read, saved, captured, and downloaded state after reconnect.
- [ ] Produce a sideloaded Android APK for daily testing.

## v0.6.0 Reliability

- [ ] Add OPML export.
- [ ] Add retry/backoff and explicit parser error reporting.
- [ ] Add feed refresh history and recovery controls.
- [ ] Add production deployment notes and backup/restore checks.
