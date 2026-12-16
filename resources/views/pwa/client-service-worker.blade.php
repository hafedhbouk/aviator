/*
 * Service worker de l'espace client (L-20, D120) : notifications push seulement.
 * - Aucun cache : ni page, ni ressource, ni donnée ; rien de l'espace client n'est gardé
 *   sur l'appareil.
 * - Push : affiche la notification reçue (texte générique) ; le toucher ouvre la page de
 *   l'espace client concernée, après connexion. Seules les adresses de l'espace client
 *   (portée du worker) sont ouvertes.
 */
self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch (error) {
        data = {};
    }

    event.waitUntil(self.registration.showNotification(data.title || 'Aviator Rent Car', {
        body: data.body || '',
        icon: data.icon || '/images/pwa/icon-192.png',
        badge: '/images/pwa/icon-192.png',
        tag: data.tag || undefined,
        lang: 'fr',
        data: { url: (data.data && data.data.url) || self.registration.scope },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const scope = new URL(self.registration.scope);
    const target = new URL((event.notification.data && event.notification.data.url) || scope.href, scope.origin);
    const url = target.origin === scope.origin && target.href.startsWith(scope.href.replace(/\/$/, '')) ? target.href : scope.href;

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
            for (const client of windows) {
                if (new URL(client.url).origin === scope.origin && 'focus' in client) {
                    return client.navigate(url)
                        .then((navigated) => (navigated || client).focus())
                        .catch(() => self.clients.openWindow(url));
                }
            }

            return self.clients.openWindow(url);
        }),
    );
});
