const SW_VERSION = 'medicaraguaney-pwa-v3';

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
        fetch(request).catch(async () => {
            const cached = await caches.match(request);

            if (cached) {
                return cached;
            }

            if (request.mode === 'navigate') {
                return new Response(
                    '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sin conexión · MedicAraguaney</title></head><body style="font-family:system-ui,sans-serif;padding:2rem;text-align:center"><h1>Sin conexión</h1><p>Verifica tu conexión a internet e intenta nuevamente.</p></body></html>',
                    {
                        status: 503,
                        headers: { 'Content-Type': 'text/html; charset=utf-8' },
                    },
                );
            }

            return Response.error();
        }),
    );
});

self.addEventListener('push', (event) => {
    let payload = {
        title: 'MedicAraguaney',
        body: 'Tienes una actualización en tus citas médicas.',
        icon: '/brand/medicaraguaney-logo-color.png',
        badge: '/apple-touch-icon.png',
        tag: 'medicaraguaney-appointment',
        url: '/patient-dashboard',
        data: { url: '/patient-dashboard' },
    };

    if (event.data) {
        try {
            const parsed = event.data.json();

            if (parsed && typeof parsed === 'object') {
                payload = {
                    ...payload,
                    ...parsed,
                    data: {
                        ...(payload.data || {}),
                        ...(parsed.data && typeof parsed.data === 'object' ? parsed.data : {}),
                    },
                };
            }
        } catch {
            const text = event.data.text();

            if (text) {
                payload.body = text;
            }
        }
    }

    const targetUrl =
        typeof payload.url === 'string' && payload.url.length > 0
            ? payload.url
            : typeof payload.data?.url === 'string' && payload.data.url.length > 0
              ? payload.data.url
              : '/patient-dashboard';

    event.waitUntil(
        self.registration.showNotification(payload.title || 'MedicAraguaney', {
            body: payload.body || '',
            icon: payload.icon || '/brand/medicaraguaney-logo-color.png',
            badge: payload.badge || '/apple-touch-icon.png',
            tag: payload.tag || 'medicaraguaney-appointment',
            data: {
                ...(payload.data || {}),
                url: targetUrl,
            },
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const rawUrl =
        typeof event.notification.data?.url === 'string' &&
        event.notification.data.url.length > 0
            ? event.notification.data.url
            : '/patient-dashboard';

    let safeUrl = '/patient-dashboard';

    try {
        const resolved = new URL(rawUrl, self.location.origin);

        if (resolved.origin === self.location.origin) {
            safeUrl = resolved.pathname + resolved.search + resolved.hash;
        }
    } catch {
        safeUrl = '/patient-dashboard';
    }

    event.waitUntil(
        self.clients
            .matchAll({ type: 'window', includeUncontrolled: true })
            .then((clientsList) => {
                for (const client of clientsList) {
                    if (
                        typeof client.url === 'string' &&
                        client.url.startsWith(self.location.origin) &&
                        'focus' in client
                    ) {
                        if ('navigate' in client) {
                            return client
                                .navigate(safeUrl)
                                .then(() => client.focus())
                                .catch(() => client.focus());
                        }

                        return client.focus();
                    }
                }

                if (self.clients.openWindow) {
                    return self.clients.openWindow(safeUrl);
                }

                return undefined;
            }),
    );
});
