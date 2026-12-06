/*
 * Application installable et notifications push (J-11, J-12, J-13, D85 à D87).
 * Enregistre le service worker et expose window.AviatorPush aux blocs « Mes notifications ».
 * Aucune donnée de l'application n'est conservée sur l'appareil.
 */

const swMeta = document.querySelector('meta[name="aviator-sw"]');
const keyMeta = document.querySelector('meta[name="aviator-push-key"]');
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

const isIos = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
const isStandalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;

let registration = null;

if ('serviceWorker' in navigator && swMeta) {
    registration = navigator.serviceWorker
        .register(swMeta.content, { scope: swMeta.dataset.scope })
        .catch(() => null);
}

function keyToBytes(base64url) {
    const padding = '='.repeat((4 - (base64url.length % 4)) % 4);
    const raw = atob((base64url + padding).replace(/-/g, '+').replace(/_/g, '/'));

    return Uint8Array.from(raw, (char) => char.charCodeAt(0));
}

async function call(method, url, body) {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
        body: body ? JSON.stringify(body) : undefined,
    });
    const data = await response.json().catch(() => ({}));

    return { ok: response.ok, message: data.message ?? '' };
}

async function currentSubscription() {
    const reg = registration ? await registration : null;

    return reg ? reg.pushManager.getSubscription() : null;
}

window.AviatorPush = {
    /**
     * État de cet appareil : unsupported, disabled (pas de clés côté serveur),
     * ios-install (iPhone : ajouter d'abord à l'écran d'accueil), denied, subscribed, unsubscribed.
     */
    async state() {
        if (isIos && !isStandalone) {
            return 'ios-install';
        }
        if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
            return 'unsupported';
        }
        if (!keyMeta) {
            return 'disabled';
        }
        if (Notification.permission === 'denied') {
            return 'denied';
        }

        return (await currentSubscription()) ? 'subscribed' : 'unsubscribed';
    },

    async subscribe(urls) {
        const permission = await Notification.requestPermission();
        if (permission !== 'granted') {
            return { ok: false, message: 'Notifications refusées dans le navigateur.' };
        }

        const reg = await navigator.serviceWorker.ready;
        const subscription = (await reg.pushManager.getSubscription())
            ?? (await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyToBytes(keyMeta.content) }));
        const json = subscription.toJSON();
        const encoding = (PushManager.supportedContentEncodings ?? ['aesgcm']).includes('aes128gcm') ? 'aes128gcm' : 'aesgcm';

        return call('POST', urls.subscribe, { endpoint: json.endpoint, keys: json.keys, contentEncoding: encoding });
    },

    async unsubscribe(urls) {
        const subscription = await currentSubscription();
        if (!subscription) {
            return { ok: true, message: '' };
        }
        const result = await call('DELETE', urls.unsubscribe, { endpoint: subscription.endpoint });
        await subscription.unsubscribe();

        return result;
    },

    test(urls) {
        return call('POST', urls.test);
    },
};
