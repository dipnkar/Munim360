const cacheName = 'munim360-public-v1';
const offline = '/offline.html';
const manifest = '/manifest.webmanifest';
const icons = ['/icons/app-192.png', '/icons/app-512.png', '/icons/maskable-512.png'];
const publicFiles = [offline, manifest, ...icons];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(cacheName).then((cache) => cache.addAll(publicFiles)));
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(keys.filter((key) => key.startsWith('munim360-public-') && key !== cacheName).map((key) => caches.delete(key)));
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin) return;

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(offline)));
        return;
    }

    if (!publicFiles.includes(url.pathname) && !url.pathname.startsWith('/build/assets/')) return;
    event.respondWith((async () => {
        const cache = await caches.open(cacheName);
        const saved = await cache.match(request);
        if (saved) return saved;
        const response = await fetch(request);
        if (response.ok && !response.redirected) {
            await cache.put(request, response.clone());
        }
        return response;
    })());
});
