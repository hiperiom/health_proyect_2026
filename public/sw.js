const SW_VERSION = 'medicalapp-pwa-v1';

self.addEventListener('install', (event) => {
    event.waitUntil(self.skipWaiting());
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    const requestUrl = new URL(request.url);

    if (
        requestUrl.origin !== self.location.origin ||
        requestUrl.pathname.startsWith('/api/')
    ) {
        return;
    }

    event.respondWith(
        fetch(request).catch(() => caches.match(request)),
    );
});
