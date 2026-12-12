const CACHE_NAME = 'bilgetercih-v33';
const STATIC_ASSETS = [
  './offline.html',
  './assets/panel/css/panel.css',
  './assets/panel/css/theme.css',
  './assets/panel/js/panel.js',
  './assets/panel/js/pwa-install.js',
  './assets/icons/icon-192.png?v=2',
];

// Install: pre-cache core offline & static assets
self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) =>
      Promise.all(
        STATIC_ASSETS.map((asset) => cache.add(asset).catch(() => null))
      )
    )
  );
  self.skipWaiting();
});

// Activate: delete old caches
self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(
        keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k))
      )
    )
  );
  self.clients.claim();
});

// Fetch: network-first with offline fallback for navigation, stale-while-revalidate for assets/
self.addEventListener('fetch', (event) => {
  const { request } = event;
  if (request.method !== 'GET') return;

  const url = new URL(request.url);

  // Only handle same-origin requests
  if (url.origin !== location.origin) return;

  // Navigation requests: network-first, offline.html on network failure
  if (request.mode === 'navigate') {
    event.respondWith(
      fetch(request).catch(async () => {
        const cache = await caches.open(CACHE_NAME);
        return (
          (await cache.match('./offline.html')) ||
          (await cache.match('/offline.html')) ||
          new Response('İnternet bağlantısı yok.', {
            status: 503,
            headers: { 'Content-Type': 'text/plain; charset=utf-8' },
          })
        );
      })
    );
    return;
  }

  const scopePath = new URL(self.registration.scope).pathname;
  const assetsPrefix = (scopePath.endsWith('/') ? scopePath : `${scopePath}/`) + 'assets/';

  // Static assets under assets/: stale-while-revalidate
  if (
    url.pathname.startsWith(assetsPrefix) &&
    /\.(css|js|png|jpe?g|svg|webp|ico|woff2?)$/i.test(url.pathname)
  ) {
    event.respondWith(
      caches.open(CACHE_NAME).then(async (cache) => {
        const cached = await cache.match(request);
        const networkFetch = fetch(request)
          .then((response) => {
            if (response && response.ok && response.type === 'basic') {
              cache.put(request, response.clone());
            }
            return response;
          })
          .catch(() => null);

        if (cached) {
          event.waitUntil(networkFetch);
          return cached;
        }

        const fresh = await networkFetch;
        return fresh || Response.error();
      })
    );
  }
});

// Push notifications
self.addEventListener('push', (event) => {
  if (!event.data) return;
  let data = {};
  try { data = event.data.json(); } catch { data = { title: event.data.text() }; }

  const title   = data.title   || 'Bilge Tercih';
  const options = {
    body:    data.body    || '',
    icon:    data.icon    || './assets/icons/icon-192.png?v=2',
    badge:   './assets/icons/icon-192.png?v=2',
    tag:     data.tag     || 'bilgetercih',
    data:    { url: data.url || '/panel' },
    vibrate: [200, 100, 200],
  };
  event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const target = event.notification.data?.url || '/panel';
  event.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
      for (const client of list) {
        if (client.url.includes(location.origin) && 'focus' in client) {
          if ('navigate' in client) client.navigate(target);
          return client.focus();
        }
      }
      return clients.openWindow(target);
    })
  );
});
