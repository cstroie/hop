// hop service worker: caches the app shell only. Short codes and the API always go to the network.
// Served by index.php, which fills in VERSION from the shell files, so any change to the app
// changes this script and the browser sees an update.
const VERSION = '__VERSION__';
const CACHE = 'hop-' + VERSION;
// paths relative to the worker, so the app works under any prefix
const SHELL = ['./', 'app.css', 'app.js', 'qrcode.min.js', 'manifest.webmanifest', 'icons/icon.svg',
  'fonts/big-shoulders.woff2', 'fonts/atkinson-400.woff2', 'fonts/atkinson-700.woff2']
  .map((p) => new URL(p, self.registration.scope).pathname);

self.addEventListener('install', (e) => {
  // fetch fresh copies (bypass the HTTP cache) into this version's cache
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(SHELL.map((p) => new Request(p, { cache: 'reload' })))));
  // no skipWaiting here: an open page decides when to switch (the "new version" bar)
});
self.addEventListener('message', (e) => {
  if (e.data === 'skipWaiting') self.skipWaiting();
});
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys()
    .then((ks) => Promise.all(ks.filter((k) => k.startsWith('hop-') && k !== CACHE).map((k) => caches.delete(k))))
    .then(() => self.clients.claim()));
});
self.addEventListener('fetch', (e) => {
  const u = new URL(e.request.url);
  if (e.request.method !== 'GET' || u.origin !== location.origin || !SHELL.includes(u.pathname)) return;
  // network first so a reload always shows the current app; the cache covers offline starts
  e.respondWith(fetch(e.request)
    .then((r) => { if (r.ok) { const copy = r.clone(); caches.open(CACHE).then((c) => c.put(e.request, copy)); } return r; })
    .catch(() => caches.open(CACHE).then((c) => c.match(e.request))));
});
