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
- [x] Add a native Android SQLite article store when the native shell is introduced.
- [x] Add manual download for an article.
- [x] Add manual download for a feed or tag.
- [x] Store feed content and optional featured image for downloaded articles.
- [x] Add Downloads view and remove-download action.
- [x] Add user-selected automatic offline downloads for feeds and tags.
- [x] Test airplane-mode reading on the Pixel 6.

## v0.5.0 Sync

- [x] Add pull/push sync endpoints with idempotent mutation IDs.
- [x] Implement last-write-wins state resolution.
- [x] Synchronise read, saved, captured, and downloaded state after reconnect.
- [x] Produce a sideloaded Android APK for daily testing.

## v0.6.0 Reliability

- [x] Add OPML export.
- [x] Add retry/backoff and explicit parser error reporting.
- [x] Add feed refresh history and recovery controls.
- [x] Add production deployment notes and backup/restore checks.

## v0.7.0 Feed management

- [x] Add an RSS or Atom feed by URL, attach an existing or new tag, and queue its initial refresh.
- [x] Rename and delete tags without deleting associated feeds.
- [x] Unsubscribe feeds without deleting their articles or offline copies.

## v0.8.0 Reader workflow

- [x] Mark all articles from active feeds as read in one action.
- [x] Add a repeatable backfill command for pending article extraction.

## v0.9.0 Reader refinement

- [x] Add feed and tag navigation with unread counts.
- [x] Add compact article cards with featured images and clearer metadata.
- [x] Add a dedicated full-article reading surface with previous/next navigation.
- [x] Add bulk article actions for read, save, download, and remove download.
- [x] Improve offline controls with scope counts, sync time, storage details, and clearing controls.
- [x] Add desktop keyboard shortcuts for article triage.
- [x] Add optional comfortable and compact queue layouts.
- [ ] Keep discovery, rules, and automation out of the MVP until the core reading workflow is proven.

## Post-audit quality sequence

The repository audit identified 13 findings. Work stays grouped by related
behaviour, with one focused PR reviewed and merged before the next group starts.
Regression tests belong in the PR that fixes the behaviour they protect.

### Group 1: Security boundaries

- [x] Protect feed, capture, and article extraction requests from SSRF, with outbound URL limits and tests. (Audit 1)
- [x] Rate-limit login attempts and define token lifecycle expectations, with tests. (Audit 4)

### Group 2: Synchronisation correctness and retention

- [x] Replace the sync cursor race with a stable watermark and regression test. (Audit 2)
- [x] Add safe retention and cleanup for the sync mutation ledger. (Audit 9)

### Group 3: Feed queue reliability

- [x] Prevent duplicate feed refresh work and avoid repeated article extraction jobs. (Audit 5)
- [x] Retry transient feed failures only; fail permanent errors directly. (Audit 6)
- [x] Keep malformed item dates from rejecting an otherwise valid feed. (Audit 7)

### Group 4: Offline loading and bounded downloads

- [x] Cache the PWA application shell for cold offline startup and test the Pixel 6 airplane-mode flow. (Audit 3, 13)
- [x] Bound and batch server and IndexedDB download reads. (Audit 8)

### Group 5: Query performance

- [x] Improve article search and article-state filter indexes when the measured query path needs it. (Audit 10)

### Group 6: Lean maintenance

- [x] Remove unused direct JavaScript dependencies after confirming no dynamic consumers. (Audit 11)
- [x] Resolve Android build warnings without changing supported behaviour. (Audit 12)

### Cross-cutting verification

- [x] Add deterministic end-to-end smoke coverage for sync, capture, offline storage, duplicate jobs, and bounded downloads. (Audit 13)

## v1.0.0 Remote phone access

- [x] Build the Pixel app against the HTTPS ngrok endpoint and verify the latest-first feed loads.
- [ ] Review and merge PR #67, which includes root-relative assets, reliable feed refresh, shared feed management, and the headerless API 401 fix.
- [x] Verify the Pixel can fetch articles after the USB cable is physically disconnected while the Mac, Docker, and ngrok remain online.
- [ ] Host the Laravel API, database, Redis, queue worker, and scheduler so the phone can sync while the Mac is off. The separate Google Cloud project `sinora-reader-mse` exists but has no active billing account; resume after billing and expected costs are agreed.
