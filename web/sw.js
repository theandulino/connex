/* CONNEX service worker — makes the site installable and lets it open offline. */
const VERSION = 'connex-v1.15.8';
const STATIC_CACHE = `${VERSION}-static`;
const PAGE_CACHE = `${VERSION}-pages`;

const PRECACHE = [
  '/offline.html',
  '/assets/css/home.css?v=1.9.8',
  '/assets/js/app.js?v=1.9.8',
  '/assets/icons/icon.svg',
  '/assets/icons/icon-192.png',
  '/manifest.webmanifest',
];

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(STATIC_CACHE).then((c) => c.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => !k.startsWith(VERSION)).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  const url = new URL(req.url);

  // Only handle same-origin GET requests. Never cache the API, downloads or account actions.
  if (req.method !== 'GET' || url.origin !== location.origin) return;
  if (url.pathname.startsWith('/api/') || url.pathname.startsWith('/account/')) return;

  // Static assets: cache first, update in background.
  if (url.pathname.startsWith('/assets/') || url.pathname === '/manifest.webmanifest') {
    event.respondWith(
      caches.open(STATIC_CACHE).then(async (cache) => {
        const cached = await cache.match(req);
        const network = fetch(req).then((res) => {
          if (res.ok) cache.put(req, res.clone());
          return res;
        }).catch(() => cached);
        return cached || network;
      })
    );
    return;
  }

  // Pages: network first (always fresh data), fall back to the last copy, then to the offline page.
  if (req.mode === 'navigate') {
    event.respondWith(
      fetch(req)
        .then((res) => {
          // Keep a copy of successful app pages so they open offline.
          if (res.ok && res.type === 'basic' && !res.redirected) {
            const copy = res.clone();
            caches.open(PAGE_CACHE).then((c) => c.put(req, copy));
          }
          return res;
        })
        .catch(async () => (await caches.match(req)) || caches.match('/offline.html'))
    );
  }
});

/* ---------- Windows widget (manifest "widgets", shown in the Windows widget board) ---------- */
async function renderWidget(widget) {
  const def = widget.definition;
  const [template, data] = await Promise.all([
    fetch(def.msAcTemplate, { cache: 'no-store' }).then((r) => r.text()),
    fetch(def.data, { cache: 'no-store' }).then((r) => r.text()),
  ]);
  await self.widgets.updateByTag(def.tag, { template, data });
}

async function refreshAllWidgets() {
  if (!self.widgets) return;
  const instances = await self.widgets.matchAll({ installable: true }).catch(() => []);
  await Promise.all(instances.map((w) => renderWidget(w).catch(() => {})));
}

self.addEventListener('widgetinstall', (event) => event.waitUntil(renderWidget(event.widget)));
self.addEventListener('widgetresume', (event) => event.waitUntil(renderWidget(event.widget)));
self.addEventListener('widgetclick', (event) => {
  if (event.action === 'refresh') event.waitUntil(renderWidget(event.widget));
});
self.addEventListener('periodicsync', (event) => {
  if (event.tag === 'connex-widget') event.waitUntil(refreshAllWidgets());
});

/* ---------- Push notifications (see includes/push.php) ---------- */
self.addEventListener('push', (event) => {
  let d = {};
  try { d = event.data ? event.data.json() : {}; } catch { d = { title: 'CONNEX', body: event.data ? event.data.text() : '' }; }
  event.waitUntil((async () => {
    if (typeof d.badge === 'number' && self.navigator.setAppBadge) {
      self.navigator.setAppBadge(d.badge).catch(() => {});
    }
    // Only skip the system notification when that exact page is open in front (e.g. the chat
    // with this person) — it already updates live there.
    const path = (u) => { try { const x = new URL(u, self.location.origin); return x.pathname + x.search; } catch { return ''; } };
    const wins = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    const front = wins.find((w) => w.visibilityState === 'visible');
    if (front && d.url && path(front.url) === path(d.url)) {
      front.postMessage({ type: 'push', data: d });
      return;
    }
    await self.registration.showNotification(d.title || 'CONNEX', {
      body: d.body || '',
      icon: '/assets/icons/icon-192.png',
      badge: '/assets/icons/badge-96.png',
      tag: d.tag || undefined,
      renotify: !!d.tag && d.type !== 'likes',
      lang: 'de',
      timestamp: Date.now(),
      data: { url: d.url || '/home/' },
    });
  })());
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const url = new URL(event.notification.data?.url || '/home/', self.location.origin).href;
  event.waitUntil((async () => {
    const wins = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    const win = wins.find((w) => new URL(w.url).origin === self.location.origin);
    if (win) {
      await win.focus();
      if ('navigate' in win) {
        try { await win.navigate(url); return; } catch { /* not controlled yet */ }
      }
    }
    await self.clients.openWindow(url);
  })());
});
