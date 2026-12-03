/*
 * SathiConnect service worker — installability + an offline page.
 *
 * Privacy by design: signed-in pages, API responses and uploaded files are
 * NEVER cached (a shared phone must not keep someone's messages). Only the
 * public shell is cached: hashed build assets (immutable), icons and the
 * offline page. Page loads go to the network; if it is unreachable the
 * offline page is shown instead of the browser's error screen.
 */
const VERSION = 'sathi-v3';
const SHELL = ['/offline.html', '/app-icons/icon-192.png', '/manifest.webmanifest'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(VERSION).then((cache) => cache.addAll(SHELL)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== VERSION).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    // Page navigations: always fresh from the network; offline page as the fallback.
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match('/offline.html')));
        return;
    }

    // Content-hashed build files and icons never change: cache-first.
    if (url.pathname.startsWith('/build/assets/') || url.pathname.startsWith('/app-icons/')) {
        event.respondWith(
            caches.match(request).then((hit) => hit || fetch(request).then((response) => {
                if (response.ok) {
                    const copy = response.clone();
                    caches.open(VERSION).then((cache) => cache.put(request, copy));
                }
                return response;
            })),
        );
    }
    // Everything else (API, storage, broadcasting) goes straight to the network.
});

/*
 * Browser push: the payload is a short title, one line and a portal link
 * (see app/Services/Push/PushNotificationService.php) — never message text.
 * The same tag replaces an earlier notice for the same chat or plan.
 */
self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch {
        data = {};
    }
    const url = typeof data.url === 'string' && data.url.startsWith('/') ? data.url : '/app/notifications';
    event.waitUntil(self.registration.showNotification(data.title || 'SathiConnect', {
        body: data.body || 'You have a new notification.',
        icon: '/app-icons/icon-192.png',
        badge: '/app-icons/icon-192.png',
        tag: data.tag || undefined,
        renotify: Boolean(data.tag),
        data: { url },
    }));
});

// Tapping a notification focuses an open SathiConnect tab (and navigates it) or opens a new one.
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = new URL(event.notification.data?.url || '/app/notifications', self.location.origin).href;
    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const existing = windows.find((client) => new URL(client.url).origin === self.location.origin);
        if (existing) {
            await existing.focus();
            if ('navigate' in existing) return existing.navigate(target);
            return undefined;
        }
        return self.clients.openWindow(target);
    })());
});
