// hop service worker: caches the app shell only. Short codes and the API always go to the network.
const CACHE = 'hop-v4';
// paths relative to the worker, so the app works under any prefix
const SHELL = ['./', 'app.css', 'app.js', 'qrcode.min.js', 'manifest.webmanifest', 'icons/icon.svg',
  'fonts/big-shoulders.woff2', 'fonts/atkinson-400.woff2', 'fonts/atkinson-700.woff2']
  .map((p) => new URL(p, self.registration.scope).pathname);

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(SHELL)).then(() => self.skipWaiting()));
});
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys()
    .then((ks) => Promise.all(ks.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
    .then(() => self.clients.claim()));
});
self.addEventListener('fetch', (e) => {
  const u = new URL(e.request.url);
  if (e.request.method !== 'GET' || u.origin !== location.origin || !SHELL.includes(u.pathname)) return;
  // network first, so updates land; cache when offline
  e.respondWith(fetch(e.request)
    .then((r) => { const copy = r.clone(); caches.open(CACHE).then((c) => c.put(e.request, copy)); return r; })
    .catch(() => caches.match(e.request)));
});
