'use strict';
// Service worker de l'app Winterfell (site installé sur l'écran d'accueil).
// Les pages ne sont jamais gardées : elles viennent toujours du Pi, sinon la page « hors ligne » s'affiche.
// Seuls les fichiers de /assets/ sont gardés, pour que l'app s'ouvre vite.
// Changer VERSION quand la page hors ligne ou les icônes changent.
const VERSION = 'winterfell-1';
const OFFLINE = '/hors-ligne.html';
const PRECACHE = [OFFLINE, '/assets/loup.png'];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(VERSION).then((c) => c.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys()
    .then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k))))
    .then(() => self.clients.claim()));
});

self.addEventListener('fetch', (e) => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== location.origin) return; // polices, vidéos sur R2 : le navigateur s'en charge

  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).catch(() => caches.match(OFFLINE)));
    return;
  }
  // /api/, /media/ (fichiers privés, vidéos lues par morceaux) : jamais gardés.
  if (!url.pathname.startsWith('/assets/') || req.headers.has('range')) return;

  // Fichier versionné (?v=…) : il ne change jamais, on le garde. Sinon : réseau d'abord, copie gardée en secours.
  const versioned = url.searchParams.has('v');
  e.respondWith(caches.open(VERSION).then(async (cache) => {
    if (versioned) {
      const hit = await cache.match(req);
      if (hit) return hit;
    }
    try {
      const res = await fetch(req);
      if (res.status === 200) {
        if (versioned) { // retire les anciennes versions du même fichier
          for (const old of await cache.keys()) {
            const o = new URL(old.url);
            if (o.pathname === url.pathname && o.search !== url.search) cache.delete(old);
          }
        }
        cache.put(req, res.clone());
      }
      return res;
    } catch (err) {
      const hit = await cache.match(req, { ignoreSearch: !versioned });
      if (hit) return hit;
      throw err;
    }
  }));
});
