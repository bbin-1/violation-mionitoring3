/* Service worker: makes the app installable and shows a friendly page when offline.
   Only fixed files (styles, scripts, icons) are cached. Pages with reports, names or photos are never stored. */
const VERSION = 'vm-v1';
const STATIC = ['style.css', 'app.js', 'campus_map.js', 'qrcode.js', 'olfu%20logo.png', 'icon-192.png', 'icon-512.png', 'offline.html'];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(VERSION).then((c) => c.addAll(STATIC)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});

self.addEventListener('fetch', (e) => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== location.origin) return;
  const file = url.pathname.split('/').pop();

  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).catch(() => caches.match('offline.html')));
    return;
  }
  if (STATIC.includes(decodeURIComponent(file)) || STATIC.includes(file)) {
    // Fresh copy when online, cached copy when not.
    e.respondWith(fetch(req).then((res) => {
      const copy = res.clone();
      caches.open(VERSION).then((c) => c.put(req, copy));
      return res;
    }).catch(() => caches.match(req)));
  }
});
