// Service Worker mínimo: cache de assets estáticos (Fase 3).
// Las páginas HTML van siempre a red; solo se cachean GET same-origin
// de archivos estáticos (iconos, manifest, sw). Al actualizar, bump CACHE.

const CACHE = 'dentalfs-v2';
const ASSETS = [
    '/manifest.json',
    '/favicon.svg',
    '/apple-touch-icon.png',
    '/icon-192.png',
    '/icon-512.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE).then((cache) => cache.addAll(ASSETS)).then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) =>
            Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))
        ).then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') {
        return;
    }
    const url = new URL(req.url);
    if (url.origin !== self.location.origin) {
        return;
    }
    // Solo cachear archivos estáticos explícitos (iconos, manifest y /vendor/).
    // Rutas dinámicas (HTML, HTMX, JSON) van siempre a red.
    const isStaticAsset = ASSETS.includes(url.pathname) || url.pathname.startsWith('/vendor/');
    if (!isStaticAsset) {
        return;
    }

    event.respondWith(
        caches.match(req).then((cached) => {
            if (cached) {
                return cached;
            }
            return fetch(req).then((response) => {
                if (response.ok && response.type === 'basic') {
                    const copy = response.clone();
                    caches.open(CACHE).then((cache) => cache.put(req, copy));
                }
                return response;
            });
        })
    );
});
