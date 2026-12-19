/**
 * The service worker, which keeps the app's own files on the phone so the app opens with no
 * signal. PHP serves it at /sw (src/Offline/). Only the built app has one: `npm run dev` does not.
 */
export function registerServiceWorker() {
  if (!import.meta.env.PROD || !('serviceWorker' in navigator)) {
    return;
  }
  window.addEventListener('load', () => {
    navigator.serviceWorker
      .register('/sw', { scope: '/' })
      .then(() => navigator.serviceWorker.ready)
      .then((registration) => {
        // Files this page loaded before the worker was running, such as the fonts it used.
        const files = performance
          .getEntriesByType('resource')
          .map((entry) => entry.name)
          .filter((url) => url.startsWith(`${location.origin}/assets/`));
        registration.active?.postMessage({ type: 'keep', files });
      })
      .catch(() => {
        // No worker: the app still works with a signal, and keeps what it logs on the phone.
      });
  });
}
