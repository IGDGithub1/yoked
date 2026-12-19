// Yoked's service worker. PHP serves it at /sw, never cached, and fills in VERSION and FILES
// from the built app's index.html (src/Offline/ServiceWorker.php).
//
// It keeps the app's own files on the phone, so the app opens with no signal:
//   - the page is fetched fresh when there is a connection, and comes from the phone when there
//     is not, or when the connection is too slow to wait for;
//   - the built files under /assets/ have content-hashed names, so a kept copy is always right.
// The API is never handled here: the app keeps its own copies of what it fetched (storage.ts).
//
// A new version installs alongside the old one and takes over when the app is next opened
// with no tab of it still open, never in the middle of a workout.

const VERSION = __VERSION__;
const FILES = __FILES__;
const CACHE = `yoked-${VERSION}`;
const PAGE = '/';
/** How long the page waits for the server before using the copy on the phone. */
const PATIENCE_MS = 4000;

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE).then((cache) => cache.addAll(FILES.map((file) => new Request(file, { cache: 'reload' })))),
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches
      .keys()
      .then((names) => Promise.all(names.filter((name) => name.startsWith('yoked-') && name !== CACHE).map((name) => caches.delete(name))))
      .then(() => self.clients.claim()),
  );
});

self.addEventListener('fetch', (event) => {
  const request = event.request;
  const url = new URL(request.url);
  if (request.method !== 'GET' || url.origin !== self.location.origin || url.pathname.startsWith('/api/') || url.pathname === '/sw') {
    return;
  }
  event.respondWith(request.mode === 'navigate' ? page(request) : file(request));
});

// The page asks for the files it loaded before this worker was running (fonts, say).
self.addEventListener('message', (event) => {
  if (event.data && event.data.type === 'keep' && Array.isArray(event.data.files)) {
    event.waitUntil(keep(event.data.files));
  }
});

async function page(request) {
  const cache = await caches.open(CACHE);
  const kept = await cache.match(PAGE);
  const fresh = fetch(request).then(async (response) => {
    if (response.ok) {
      await cache.put(PAGE, response.clone());
    }
    return response;
  });
  if (!kept) {
    return fresh;
  }
  const slow = new Promise((resolve) => setTimeout(() => resolve(kept), PATIENCE_MS));
  return Promise.race([fresh.catch(() => kept), slow]);
}

async function file(request) {
  const cache = await caches.open(CACHE);
  const kept = await cache.match(request);
  if (kept) {
    return kept;
  }
  const response = await fetch(request);
  if (response.ok && keepable(new URL(request.url).pathname)) {
    await cache.put(request, response.clone());
  }
  return response;
}

function keepable(path) {
  return path.startsWith('/assets/') || FILES.includes(path);
}

async function keep(files) {
  const cache = await caches.open(CACHE);
  for (const file of files) {
    const url = new URL(file, self.location.origin);
    if (url.origin !== self.location.origin || !keepable(url.pathname) || (await cache.match(url.pathname))) {
      continue;
    }
    try {
      const response = await fetch(url.pathname);
      if (response.ok) {
        await cache.put(url.pathname, response);
      }
    } catch {
      // Kept another time, when the page asks again.
    }
  }
}
