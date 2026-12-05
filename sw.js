'use strict';

// Keep this cache namespace private to the invoice application. Never delete
// Cache Storage entries owned by other applications on the same origin.
const APP_VERSION = new URL(self.location.href).searchParams.get('v') || '0.0.0';
const CACHE_NAME = `invoice-static-${APP_VERSION}`;
const STATIC_ASSETS = [
  './offline.html',
  `./assets/app.css?v=${APP_VERSION}`,
  `./assets/doc.css?v=${APP_VERSION}`,
  `./assets/js/autocomplete.js?v=${APP_VERSION}`,
  `./assets/js/money-words.js?v=${APP_VERSION}`,
  `./assets/js/keyboard.js?v=${APP_VERSION}`,
  `./assets/js/pwa.js?v=${APP_VERSION}`,
  `./assets/js/ui.js?v=${APP_VERSION}`,
  `./assets/js/invoice-form.js?v=${APP_VERSION}`,
  './assets/fonts/Vazirmatn-var.woff2',
  './assets/pwa/icon-192.png',
  './assets/pwa/icon-512.png',
  './assets/pwa/icon-maskable-512.png'
];

const STATIC_PATHS = new Set(STATIC_ASSETS.map((asset) => new URL(asset, self.registration.scope).pathname));

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then((cache) => cache.addAll(STATIC_ASSETS))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(
        keys.filter((key) => key.startsWith('invoice-static-') && key !== CACHE_NAME)
          .map((key) => caches.delete(key))
      ))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const request = event.request;
  const url = new URL(request.url);
  if (url.origin !== self.location.origin || request.method !== 'GET') return;

  // Authenticated pages, PHP endpoints, API responses and financial/customer
  // data are network-only. Offline fallback contains no private information.
  if (request.mode === 'navigate' || url.pathname.endsWith('.php') || url.searchParams.has('r')) {
    event.respondWith(fetch(request).catch(() => caches.open(CACHE_NAME).then((cache) => cache.match('./offline.html'))));
    return;
  }

  // Cache only explicitly listed application assets. Do not cache arbitrary
  // same-origin images/uploads, which may contain private company information.
  if (!STATIC_PATHS.has(url.pathname)) return;

  event.respondWith(
    caches.open(CACHE_NAME).then((cache) =>
      cache.match(request).then((cached) => {
        if (cached) return cached;
        return fetch(request).then((response) => {
          if (response.ok && response.type === 'basic') {
            cache.put(request, response.clone());
          }
          return response;
        });
      })
    )
  );
});
