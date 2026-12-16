// Minimal service worker so the archive can be installed as an app.
// It never caches: every request goes to the network, so data is always current.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));
self.addEventListener('fetch', () => {});
