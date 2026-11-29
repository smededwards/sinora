/**
 * Activate the Sinora PWA service worker for share-target installation.
 */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));
