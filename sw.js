// Offline support: pages are network-first (fresh content), static assets are stale-while-revalidate.
// Bump VERSION together with VERSION in scripts/build.mjs on every release.
const VERSION = "2027.2";
const CACHE = `aurora-${VERSION}`;
const CORE = [
  "./",
  "./css/styles.css?v=" + VERSION,
  "./js/config.js?v=" + VERSION,
  "./js/places.js?v=" + VERSION,
  "./js/i18n.js?v=" + VERSION,
  "./js/map.js?v=" + VERSION,
  "./js/main.js?v=" + VERSION,
  "./assets/icon.svg",
];

self.addEventListener("install", (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(CORE)).then(() => self.skipWaiting()));
});

self.addEventListener("activate", (e) => {
  e.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k.startsWith("aurora-") && k !== CACHE).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener("fetch", (e) => {
  const req = e.request;
  const url = new URL(req.url);
  if (req.method !== "GET" || url.origin !== self.location.origin) return;
  // Never cache the dashboard or its API: prices, coupons and texts must always be fresh.
  if (/\/(api|admin)\//.test(url.pathname)) return;

  if (req.mode === "navigate") {
    e.respondWith(
      fetch(req)
        .then((res) => {
          if (res.ok) { const copy = res.clone(); caches.open(CACHE).then((c) => c.put(req, copy)); }
          return res;
        })
        .catch(() => caches.match(req).then((hit) => hit || caches.match("./")))
    );
    return;
  }

  e.respondWith(
    caches.match(req).then((hit) => {
      const network = fetch(req)
        .then((res) => {
          if (res.ok && res.type === "basic") { const copy = res.clone(); caches.open(CACHE).then((c) => c.put(req, copy)); }
          return res;
        })
        .catch(() => hit);
      return hit || network;
    })
  );
});
