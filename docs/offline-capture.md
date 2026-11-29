# Offline capture queue

Sinora keeps capture requests that fail because the browser is offline in local
browser storage. The PWA retries them in order when the reader loads with a
valid session or when the browser reports that it is online again. The browser
extension retries its local queue the next time its popup opens online.

The queue stores only the capture URL and optional title. It does not store
passwords or access tokens. The existing authenticated capture endpoint remains
the source of truth, and its duplicate URL handling makes retries safe.
