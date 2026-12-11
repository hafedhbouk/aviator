/*
 * Service worker d'Aviator (J-11, J-12, D85, D86).
 * - Cache : seulement les ressources statiques (build, polices, icônes) et la page
 *   « Hors connexion ». JAMAIS une page de l'application ni une réponse de données :
 *   aucune donnée personnelle n'est conservée sur l'appareil.
 * - Push : affiche la notification reçue (texte générique) ; le toucher ouvre la page
 *   concernée, dans l'application, après connexion.
 */
const VERSION = @js($version);
const CACHE = 'aviator-static-' + VERSION;
const OFFLINE_URL = @js($offlineUrl);
const PRECACHE = {!! json_encode($precache, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!};
const SCOPE = @js($scope);
const STATIC_PREFIXES = ['/build/', '/fonts/', '/images/'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key.startsWith('aviator-') && key !== CACHE).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    // Pages : toujours le réseau ; hors connexion, la page d'information (jamais une copie).
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));

        return;
    }

    // Ressources statiques versionnées : le cache d'abord.
    if (STATIC_PREFIXES.some((prefix) => url.pathname.startsWith(prefix))) {
        event.respondWith(
            caches.match(request).then((cached) => cached || fetch(request).then((response) => {
                if (response.ok && response.type === 'basic') {
                    const copy = response.clone();
                    caches.open(CACHE).then((cache) => cache.put(request, copy));
                }

                return response;
            })),
        );
    }
    // Tout le reste (pages Livewire, fichiers privés, téléchargements) : le réseau, sans cache.
});

self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch (error) {
        data = {};
    }

    const title = data.title || 'Aviator';
    const options = {
        body: data.body || '',
        icon: data.icon || '/images/pwa/icon-192.png',
        badge: '/images/pwa/icon-192.png',
        tag: data.tag || undefined,
        lang: 'fr',
        data: { url: (data.data && data.data.url) || SCOPE },
    };

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    // Seules les adresses de l'application sont ouvertes.
    const target = new URL(event.notification.data && event.notification.data.url ? event.notification.data.url : SCOPE, self.location.origin);
    const url = target.origin === self.location.origin && target.pathname.startsWith(SCOPE) ? target.href : new URL(SCOPE, self.location.origin).href;

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
            for (const client of windows) {
                if (new URL(client.url).origin === self.location.origin && 'focus' in client) {
                    return client.navigate(url)
                        .then((navigated) => (navigated || client).focus())
                        .catch(() => self.clients.openWindow(url));
                }
            }

            return self.clients.openWindow(url);
        }),
    );
});
