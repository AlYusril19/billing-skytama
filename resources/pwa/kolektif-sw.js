/*
 * Service worker PWA petugas kolektif (Skytama Billing).
 * Disajikan oleh OfflineAppController::serviceWorker() — placeholder __X__ diganti server.
 *
 * - Shell /kolektif/app: network-first (timeout), cadangan dari cache → app tetap terbuka offline.
 *   Bila sesi login habis (server mengalihkan ke login) dan shell sudah pernah di-cache, shell
 *   cache tetap dipakai agar petugas bisa terus bekerja offline; app meminta login saat sinkron.
 * - Aset statis (CSS, font, Dexie, app.js, ikon): cache-first, berversi.
 * - Request data (/api/*) TIDAK di-cache di sini: data kerja disimpan app di IndexedDB.
 */
const VERSION = '__VERSION__';
const SHELL = '__SHELL__';
const ASSETS = __ASSETS__;
const STATIC_CACHE = 'kolektif-static-' + VERSION;
const SHELL_CACHE = 'kolektif-shell';
const NETWORK_TIMEOUT_MS = 5000;

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        const cache = await caches.open(STATIC_CACHE);
        await cache.addAll(ASSETS);
        await refreshShell();
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(keys.filter((k) => k.startsWith('kolektif-static-') && k !== STATIC_CACHE).map((k) => caches.delete(k)));
        await self.clients.claim();
    })());
});

self.addEventListener('message', (event) => {
    const msg = event.data || {};
    if (msg.type === 'clear-shell') {
        event.waitUntil(caches.delete(SHELL_CACHE));
    }
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    if (req.mode === 'navigate' && (url.pathname === SHELL || url.pathname === SHELL + '/')) {
        event.respondWith(shellResponse(req));
        return;
    }
    if (ASSETS.includes(url.pathname + url.search)) {
        event.respondWith(caches.match(req, { cacheName: STATIC_CACHE }).then((hit) => hit || fetch(req)));
    }
});

async function shellResponse(req) {
    const cached = await caches.match(SHELL, { cacheName: SHELL_CACHE });
    try {
        const res = await withTimeout(fetch(req), cached ? NETWORK_TIMEOUT_MS : 30000);
        if (res.ok && !res.redirected && res.type === 'basic') {
            (await caches.open(SHELL_CACHE)).put(SHELL, res.clone());
            return res;
        }
        // Dialihkan ke login (sesi habis) → tetap buka shell cache bila ada.
        if (cached && (res.type === 'opaqueredirect' || res.redirected || res.status === 401 || res.status === 419)) {
            return cached;
        }
        return res;
    } catch (e) {
        if (cached) return cached;
        return new Response(
            '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            + '<title>Kolektif</title><body style="font-family:sans-serif;padding:2rem;text-align:center">'
            + '<h1 style="font-size:1.2rem">App belum siap dipakai offline</h1>'
            + '<p>Buka app ini sekali saat ada internet (login) agar data tugas terunduh.</p>'
            + '<p><a href="' + SHELL + '">Coba lagi</a></p></body>',
            { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
        );
    }
}

async function refreshShell() {
    try {
        const res = await fetch(SHELL, { credentials: 'same-origin', redirect: 'follow' });
        if (res.ok && !res.redirected) {
            await (await caches.open(SHELL_CACHE)).put(SHELL, res);
        }
    } catch (e) { /* offline saat install: shell di-cache saat dibuka berikutnya */ }
}

function withTimeout(promise, ms) {
    return new Promise((resolve, reject) => {
        const t = setTimeout(() => reject(new Error('timeout')), ms);
        promise.then((v) => { clearTimeout(t); resolve(v); }, (e) => { clearTimeout(t); reject(e); });
    });
}
