const CACHE_VERSION = 'v6.0';
const STATIC_CACHE = `static-${CACHE_VERSION}`;
const API_CACHE = `api-${CACHE_VERSION}`;
const RUNTIME_CACHE = `runtime-${CACHE_VERSION}`;

const APP_BASE = self.registration.scope.endsWith('/')
    ? self.registration.scope.slice(0, -1)
    : self.registration.scope;

const STATIC_FILES = [
    '/index.html',
    '/style.css',
    '/js/app.js',
    '/js/core/EventBus.js',
    '/js/core/ApiClient.js',
    '/js/media/MediaViewer.js',
    '/js/ui/Modals.js',
    '/js/ui/RoomSelector.js',
    '/favicon.ico'
].map(path => `${APP_BASE}${path}`);

const API_ENDPOINTS = [
    '/api/rooms.php',
    '/api/upload.php',
    '/gallery.php',
    '/api/last-image.php',
    '/api/send-link.php'
].map(path => `${APP_BASE}${path}`);

self.addEventListener('install', event => {
    event.waitUntil(
        Promise.all([
            caches.open(STATIC_CACHE).then(cache => cache.addAll(STATIC_FILES)),
            caches.open(API_CACHE),
            caches.open(RUNTIME_CACHE)
        ]).then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', event => {
    const validCaches = new Set([STATIC_CACHE, API_CACHE, RUNTIME_CACHE]);
    event.waitUntil(
        caches.keys().then(names => Promise.all(
            names.map(name => (validCaches.has(name) ? Promise.resolve() : caches.delete(name)))
        )).then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', event => {
    const request = event.request;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    event.respondWith(handleRequest(request, url.pathname));
});

async function handleRequest(request, pathname) {
    // SSE stream — asla cache'leme
    if (pathname.includes('stream.php')) {
        return fetch(request);
    }

    if (pathname.startsWith(`${APP_BASE}/uploads/`)) {
        return fetch(request);
    }

    if (isStaticPath(pathname)) {
        return cacheFirst(request, STATIC_CACHE);
    }

    if (isApiPath(pathname)) {
        return networkFirst(request, API_CACHE, 5 * 60 * 1000);
    }

    return networkFirst(request, RUNTIME_CACHE);
}

function isStaticPath(pathname) {
    const staticExtensions = ['.css', '.js', '.png', '.jpg', '.jpeg', '.gif', '.webp', '.svg', '.ico', '.woff', '.woff2'];
    return staticExtensions.some(ext => pathname.endsWith(ext)) || STATIC_FILES.some(path => pathname === path);
}

function isApiPath(pathname) {
    return API_ENDPOINTS.some(path => pathname === path);
}

async function cacheFirst(request, cacheName) {
    const cached = await caches.match(request);
    if (cached) return cached;

    const response = await fetch(request);
    if (response.ok) {
        const cache = await caches.open(cacheName);
        await cache.put(request, response.clone());
    }
    return response;
}

async function networkFirst(request, cacheName, ttlMs = null) {
    try {
        const response = await fetch(request);
        if (response.ok) {
            const cache = await caches.open(cacheName);
            if (ttlMs) {
                const headers = new Headers(response.headers);
                headers.set('sw-cached-at', Date.now().toString());
                const body = await response.clone().blob();
                await cache.put(request, new Response(body, {
                    status: response.status,
                    statusText: response.statusText,
                    headers
                }));
            } else {
                await cache.put(request, response.clone());
            }
        }
        return response;
    } catch (error) {
        const cached = await caches.match(request);
        if (!cached) throw error;

        if (ttlMs) {
            const cachedAt = Number(cached.headers.get('sw-cached-at') || 0);
            if (!cachedAt || (Date.now() - cachedAt) > ttlMs) {
                const cache = await caches.open(cacheName);
                await cache.delete(request);
                throw error;
            }
        }

        return cached;
    }
}
