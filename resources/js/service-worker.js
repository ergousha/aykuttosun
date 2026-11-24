/* global SW_CONFIG */
// Service worker kaynağı (TG-APP-23). /sw.js adresinden, başına SW_CONFIG eklenerek sunulur
// (App\Support\Site\ServiceWorker): { version, shell, assets, bypass, offline }.
//
// Strateji
// - Uygulama kabuğu (ana sayfa, çevrimdışı sayfası, manifest, simgeler, logo) kurulumda önbelleğe alınır.
//   Önbellek adı sürümlüdür; her derlemede değişir, eski kabuk önbellekleri silinir.
// - Derlenmiş dosyalar (/build/…) ve görseller/yazı tipleri: önce önbellek (dosya adları içerik özetlidir).
// - Sayfalar: önce ağ, olmazsa önbellek, o da yoksa çevrimdışı sayfası. Ziyaret edilen sayfalar sürümden bağımsız
//   bir önbellekte tutulur (yeni sürüm yayınlansa da çevrimdışı okunabilir), en fazla PAGE_LIMIT sayfa.
// - Panel, Livewire, test uç noktaları, önizleme ve sayaç istekleri, GET olmayan istekler (form gönderimi),
//   Range istekleri (ses) ve "Cache-Control: no-store" yanıtlar hiçbir zaman önbelleğe alınmaz.
const SHELL_CACHE = 'td-shell-' + SW_CONFIG.version;
const ASSET_CACHE = 'td-assets';
const PAGE_CACHE = 'td-pages';
const PAGE_LIMIT = 80;
const ASSET_LIMIT = 120;
const STATIC_FILE = /\.(?:png|jpe?g|webp|avif|gif|ico|svg|woff2?)$/i;

self.addEventListener('install', (event) => {
    event.waitUntil(
        (async () => {
            const shell = await caches.open(SHELL_CACHE);
            const assets = await caches.open(ASSET_CACHE);
            const fetchInto = async (cache, url) => {
                try {
                    const response = await fetch(url, { cache: 'no-cache', credentials: 'same-origin' });
                    if (isStorable(response)) await cache.put(url, response);
                } catch {
                    // Kabuğun bir parçası alınamazsa kurulum yine tamamlanır (eski sitedeki gibi).
                }
            };
            await Promise.all([
                ...SW_CONFIG.shell.map((url) => fetchInto(shell, url)),
                ...SW_CONFIG.assets.map((url) => fetchInto(assets, url)),
            ]);
            await self.skipWaiting();
        })(),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        (async () => {
            const keys = await caches.keys();
            await Promise.all(
                keys
                    .filter((key) => key.startsWith('td-') && ![SHELL_CACHE, ASSET_CACHE, PAGE_CACHE].includes(key))
                    .map((key) => caches.delete(key)),
            );
            await self.clients.claim();
        })(),
    );
});

function isStorable(response) {
    if (!response || !response.ok || response.type !== 'basic' || response.redirected) return false;
    const cacheControl = response.headers.get('Cache-Control') || '';
    return !/no-store/i.test(cacheControl);
}

function isBypassed(url, request) {
    if (url.origin !== self.location.origin) return true;
    if (request.headers.has('range')) return true;
    return SW_CONFIG.bypass.some((prefix) => url.pathname === prefix || url.pathname.startsWith(prefix));
}

async function trim(cacheName, limit) {
    const cache = await caches.open(cacheName);
    const keys = await cache.keys();
    await Promise.all(keys.slice(0, Math.max(0, keys.length - limit)).map((key) => cache.delete(key)));
}

async function networkFirstPage(request) {
    try {
        const response = await fetch(request);
        if (isStorable(response)) {
            const copy = response.clone();
            caches
                .open(PAGE_CACHE)
                .then((cache) => cache.put(request, copy))
                .then(() => trim(PAGE_CACHE, PAGE_LIMIT));
        }
        return response;
    } catch {
        const cached = (await caches.match(request, { cacheName: PAGE_CACHE })) || (await caches.match(request));
        return cached || (await caches.match(SW_CONFIG.offline)) || Response.error();
    }
}

async function cacheFirst(request) {
    const cached = await caches.match(request);
    if (cached) return cached;
    const response = await fetch(request);
    if (isStorable(response)) {
        const copy = response.clone();
        caches
            .open(ASSET_CACHE)
            .then((cache) => cache.put(request, copy))
            .then(() => trim(ASSET_CACHE, ASSET_LIMIT));
    }
    return response;
}

async function networkFirst(request) {
    try {
        return await fetch(request);
    } catch {
        return (await caches.match(request)) || Response.error();
    }
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);
    if (isBypassed(url, request)) return;

    if (request.mode === 'navigate') {
        event.respondWith(networkFirstPage(request));
        return;
    }
    if (url.pathname.startsWith('/build/') || STATIC_FILE.test(url.pathname)) {
        event.respondWith(cacheFirst(request));
        return;
    }
    event.respondWith(networkFirst(request));
});
