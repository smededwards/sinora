const cacheName = 'sinora-shell-v2';

/**
 * Cache the application shell so an installed reader can start offline.
 */
self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(cacheName)
            .then((cache) => cache.add('/'))
            .then(() => self.skipWaiting()),
    );
});

/**
 * Remove old shell versions and activate the current worker immediately.
 */
self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== cacheName).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

/**
 * Serve cached shell assets offline while leaving API requests network-only.
 */
self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin || url.pathname.startsWith('/api/')) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request)
            .then((response) => {
                const copy = response.clone();
                caches.open(cacheName).then((cache) => cache.put(request, copy));

                return response;
            })
            .catch(() => caches.match(request).then((response) => response || caches.match('/'))));

        return;
    }

    if (['script', 'style', 'font'].includes(request.destination)) {
        event.respondWith(caches.match(request).then((cached) => cached || fetch(request).then((response) => {
            const copy = response.clone();
            caches.open(cacheName).then((cache) => cache.put(request, copy));

            return response;
        })));
    }
});
