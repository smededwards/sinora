# Sinora Android offline contract

The Android client should use a personal access token from `POST /api/login`.
Store the token in Android Keystore-backed preferences and send it as a Bearer
token on every API request.

## MVP download flow

1. `GET /api/articles` retrieves the current queue, including `content`,
   `image_url`, `is_read`, `is_saved`, and `downloaded_at`.
2. `POST /api/articles/{id}/download` marks one article for offline reading and
   returns the article payload with its feed title.
3. The Android client stores the returned article and optional image locally in
   SQLite/Room.
4. `GET /api/downloads` restores the server-side download list after a reinstall
   or device change.
5. `PATCH /api/articles/{id}/state` pushes read and saved changes when online.
6. `DELETE /api/articles/{id}/download` removes the server-side download marker.

The local store should use the article GUID as its stable content key, retain
the source URL for online fallback, and queue state mutations while offline.
The server remains the source of truth for extracted article content; the
feed-provided excerpt remains available when extraction fails. The device is
the source of truth for pending offline mutations until they are acknowledged.

Collection downloads are returned in pages of up to 100 articles. The client
stores each response before requesting its `next_cursor`, so a large feed does
not require one unbounded response or transaction.

## Cold-start airplane-mode check

1. Open Sinora online and download a small feed or tag.
2. Confirm the Downloads view contains the selected articles.
3. Force-stop the Android app.
4. Enable airplane mode.
5. Reopen Sinora and confirm the app shell starts and opens the local Downloads
   view without an API response.
6. Open an article, return to the list, and confirm the stored content remains
   available.

The JavaScript/PWA client uses IndexedDB with a feed-scoped GUID key. The
native Android shell exposes the same adapter through a small JavaScript bridge
backed by platform SQLite, so the article payload and API contract stay the
same across both clients.

The Android Room store is independent of the network route. It continues to
serve downloaded articles when Sinora is reached through USB, ngrok, or no
network at all. The server remains the source of truth for feeds and account
state; only articles explicitly downloaded for offline reading are guaranteed
to be available locally in the MVP.

## Later sync slice

The first sync contract exposes `POST /api/sync/push` and
`GET /api/sync/pull`. Push mutations have an ID that is idempotent per user, so
clients can retry a request safely. Pull accepts the returned cursor to request
state changed since the previous sync.

Conflict timestamps, last-write-wins resolution, and client-side mutation
queues remain follow-up work. Do not infer successful sync from a local
checkbox: remove a pending mutation only after the server returns a successful
response.
