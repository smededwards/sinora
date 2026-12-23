const cacheName = 'sinora-shell-v5';

/**
 * Fetch same-origin content without the ngrok browser warning interstitial.
 *
 * @param {Request|string} request The application resource to fetch.
 * @returns {Promise<Response>} The network response.
 */
const fetchResource = (request) => fetch(request, {
    headers: { 'ngrok-skip-browser-warning': 'true' },
});

/**
 * Cache the document and its built assets so the reader can start without a network connection.
 *
 * @returns {Promise<void>}
 */
const cacheApplicationShell = async () => {
    const cache = await caches.open(cacheName);
    const response = await fetchResource('/');
    const document = await response.clone().text();
    const assetPaths = [...document.matchAll(/(?:src|href)="([^"]+)"/g)]
        .map((match) => match[1])
        .filter((path) => path.startsWith('/') && !path.startsWith('/api/'));

    await cache.put('/', response);
    await Promise.all(assetPaths.map(async (path) => {
        const asset = await fetchResource(path);

        if (asset.ok) {
            await cache.put(path, asset);
        }
    }));
};

/**
 * Cache the application shell so an installed reader can start offline.
 */
self.addEventListener('install', (event) => {
    event.waitUntil(
        cacheApplicationShell()
            .then(() => self.skipWaiting()),
    );
});

/**
 * Remove old shell versions and activate the current worker immediately.
 */
self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then(async (keys) => {
                const currentCache = await caches.open(cacheName);

                await Promise.all(keys
                    .filter((key) => key !== cacheName)
                    .flatMap((key) => caches.open(key).then(async (legacyCache) => {
                        const entries = await legacyCache.keys();

                        return Promise.all(entries.map(async (request) => {
                            if (!await currentCache.match(request)) {
                                const response = await legacyCache.match(request);

                                if (response) {
                                    await currentCache.put(request, response);
                                }
                            }
                        }));
                    })));
            })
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
        event.respondWith(fetchResource(request)
            .then((response) => {
                const copy = response.clone();
                caches.open(cacheName).then((cache) => cache.put(request, copy));

                return response;
            })
            .catch(() => caches.match(request).then((response) => response || caches.match('/'))));

        return;
    }

    if (['script', 'style', 'font', 'image'].includes(request.destination)) {
        event.respondWith(caches.match(request).then((cached) => cached || fetchResource(request)
            .then((response) => {
                const copy = response.clone();
                caches.open(cacheName).then((cache) => cache.put(request, copy));

                return response;
            })));
    }
});
