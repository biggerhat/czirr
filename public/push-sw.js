// Imported by the generated Workbox service worker (see vite.config.ts).
self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch (e) {
        data = { title: 'Czirr Family', body: event.data && event.data.text() };
    }

    event.waitUntil(
        self.registration.showNotification(data.title || 'Czirr Family', {
            body: data.body,
            icon: data.icon || '/pwa-192x192.png',
            badge: '/pwa-64x64.png',
            tag: data.tag,
            data: {
                url: (data.data && data.data.url) || '/dashboard',
                actions: (data.data && data.data.actions) || {},
            },
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = (event.notification.data && event.notification.data.url) || '/dashboard';

    // A button on the notification ("Mark given"): post its signed URL, then say how it went.
    const actionUrl =
        event.action && event.notification.data && event.notification.data.actions
            ? event.notification.data.actions[event.action]
            : null;
    if (actionUrl) {
        event.waitUntil(
            fetch(actionUrl, { method: 'POST', headers: { Accept: 'application/json' } })
                .then((r) => (r.ok ? 'Done' : "Couldn't save that. Open the app to check."))
                .catch(() => "Couldn't save that. Open the app to check.")
                .then((body) =>
                    self.registration.showNotification(event.notification.title, {
                        body,
                        icon: '/pwa-192x192.png',
                        tag: event.notification.tag,
                    }),
                ),
        );

        return;
    }

    event.waitUntil(
        self.clients
            .matchAll({ type: 'window', includeUncontrolled: true })
            .then((clients) => {
                for (const client of clients) {
                    if ('focus' in client) {
                        client.navigate(url);
                        return client.focus();
                    }
                }
                return self.clients.openWindow(url);
            }),
    );
});

// ── Share target ──────────────────────────────────────────────────────────────
// The installed app appears in the phone's Share sheet (see `share_target` in the
// manifest). The shared files arrive as a POST; we stash them in a cache, send the
// browser on to the gallery, and the page picks them up and uploads them.
self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);
    if (event.request.method !== 'POST' || url.pathname !== '/share-target') {
        return;
    }

    event.respondWith(
        (async () => {
            try {
                const form = await event.request.formData();
                const files = form.getAll('media').filter((f) => f instanceof File);
                const cache = await caches.open('share-target');
                for (const key of await cache.keys()) {
                    await cache.delete(key);
                }
                await Promise.all(
                    files.map((file, i) =>
                        cache.put(
                            `/share-target/file/${i}`,
                            new Response(file, {
                                headers: {
                                    'Content-Type': file.type || 'application/octet-stream',
                                    'X-Filename': encodeURIComponent(file.name),
                                },
                            }),
                        ),
                    ),
                );

                return Response.redirect(`/gallery?shared=${files.length}`, 303);
            } catch (e) {
                return Response.redirect('/gallery', 303);
            }
        })(),
    );
});

// Show the offline page when a page navigation fails (no network); everything else
// goes straight to the network. Pages themselves are never cached (they're per-user).
self.addEventListener('fetch', (event) => {
    if (event.request.mode !== 'navigate' || event.request.method !== 'GET') {
        return;
    }
    event.respondWith(
        fetch(event.request).catch(() =>
            caches.match('/offline').then((r) => r || Response.error()),
        ),
    );
});
