/*
 * SathiConnect service worker — installability + an offline page.
 *
 * Privacy by design: signed-in pages, API responses and uploaded files are
 * NEVER cached (a shared phone must not keep someone's messages). Only the
 * public shell is cached: hashed build assets (immutable), icons and the
 * offline page. Page loads go to the network; if it is unreachable the
 * offline page is shown instead of the browser's error screen.
 */
const VERSION = 'sathi-v2';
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
