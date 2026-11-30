# Sinora

Sinora is a private, single-user RSS and Atom reader for web and Android.

The primary workflow is:

- Import and organise feeds with OPML folders represented as tags.
- Read the latest articles in a calm, chronological interface.
- Save articles and capture pages from the browser or Android share sheet.
- Download selected articles or tags for offline reading on the Pixel 6.
- Synchronise read, saved, captured, and downloaded state when online.

## Local development

Sinora runs in Docker with MySQL, Redis, a queue worker, and the shared Traefik proxy.

The local URL is `https://app.sinora.local`.

Start the shared proxy, then Sinora:

```sh
cd /Users/smededwards/Developer/effemeral
docker compose -f .docker/traefik/compose.yaml up -d

cd /Users/smededwards/Developer/sinora
docker compose up -d
```

Add `127.0.0.1 app.sinora.local` to `/etc/hosts` and do not commit `.env` or local certificates.

## Project workflow

- Read `MILESTONES.md` and `TASKS.md` before starting work.
- Work from the latest `dev` branch using a feature branch.
- Open pull requests into `dev`; do not merge without review.
- Use Conventional Commits.
- Every task must include observable acceptance criteria and a test plan.
- Update `TASKS.md` and `CHANGELOG.md` when a task changes project status or user-facing behaviour.
- Run `composer run lint:check`, `composer run analyse`, `php artisan test`, and `npm run build` before handoff.
- Before opening a pull request, review the complete modified code for maintainability, sustainability, performance, accessibility, docblocks and comments, PHP coding standards, and DRY/KISS/YAGNI developer practices.
- Run the full Ponytail review before opening the pull request, fix actionable findings, and record the result in the PR handoff. Do not open a PR while any required review or verification is incomplete unless the skipped check and risk are stated explicitly.
- Keep each PR focused on one related group of changes and include regression tests with the change they protect. The user reviews and merges each PR before the next group begins.

## Code documentation

- All new or modified custom code must use multiline docblocks where documentation is needed.
- Public PHP classes and methods, non-obvious private methods, complex array shapes, JavaScript functions with non-obvious contracts, and meaningful extension points require useful docblocks with `@param`, `@return`, `@throws`, or shape annotations where applicable.
- Single-line comments must use `//` on their own line directly above the code they explain.
- Do not use trailing comments, single-line block comments, or comments that merely restate the code.

## Current priorities

The foundation slice is in place. The next work is authentication, real feed refresh scheduling, read/save state, browser capture, Android share handling, offline downloads, and cross-client synchronisation.
