// Espace client (phase 11) : petits comportements sans dépendance.

// « Afficher » / « Masquer » le mot de passe (maquette C-Connexion).
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-toggle-password]');
    if (!button) {
        return;
    }
    const input = document.getElementById(button.dataset.togglePassword);
    if (!input) {
        return;
    }
    const shown = input.type === 'text';
    input.type = shown ? 'password' : 'text';
    button.textContent = shown ? 'Afficher' : 'Masquer';
    button.setAttribute('aria-pressed', shown ? 'false' : 'true');
});

// Choix qui recharge la page (agence de départ de l'accueil, options du devis) : la page
// indiquée par data-autosubmit (ou l'action du formulaire) est rechargée avec les champs du
// formulaire. Sans JavaScript, un bouton de <noscript> fait de même.
document.addEventListener('change', (event) => {
    const input = event.target.closest('[data-autosubmit]');
    if (!input || !input.form) {
        return;
    }
    const url = new URL(input.dataset.autosubmit || input.form.action, window.location.href);
    url.search = new URLSearchParams(new FormData(input.form)).toString();
    window.location.assign(url.toString());
});

// « Ce téléphone » dans « Notifications et préférences » (C-Compte, L-20) : état de l'appareil
// et bouton « Activer » / « Désactiver », par window.AviatorPush (resources/js/push.js).
const PUSH_STATES = {
    unsupported: 'Ce navigateur ne reçoit pas les notifications.',
    disabled: 'Notifications indisponibles pour le moment.',
    'ios-install': 'Sur iPhone : ajoutez d’abord l’espace client à l’écran d’accueil (Partager › Sur l’écran d’accueil).',
    denied: 'Notifications bloquées dans les réglages du navigateur.',
    subscribed: 'Notifications activées sur ce téléphone.',
    unsubscribed: 'Notifications désactivées sur ce téléphone.',
};

async function refreshPushDevice(row) {
    const status = row.querySelector('[data-push-status]');
    const toggle = row.querySelector('[data-push-toggle]');
    const state = window.AviatorPush ? await window.AviatorPush.state() : 'unsupported';

    status.textContent = PUSH_STATES[state] ?? PUSH_STATES.unsupported;
    toggle.hidden = state !== 'subscribed' && state !== 'unsubscribed';
    toggle.textContent = state === 'subscribed' ? 'Désactiver' : 'Activer';
    toggle.dataset.state = state;
}

window.addEventListener('load', () => {
    const row = document.querySelector('[data-push-device]');
    if (!row) {
        return;
    }
    const toggle = row.querySelector('[data-push-toggle]');
    const urls = { subscribe: row.dataset.subscribeUrl, unsubscribe: row.dataset.unsubscribeUrl };

    toggle.addEventListener('click', async () => {
        toggle.disabled = true;
        const result = toggle.dataset.state === 'subscribed'
            ? await window.AviatorPush.unsubscribe(urls)
            : await window.AviatorPush.subscribe(urls);
        await refreshPushDevice(row);
        if (!result.ok && result.message) {
            row.querySelector('[data-push-status]').textContent = result.message;
        }
        toggle.disabled = false;
    });

    refreshPushDevice(row);
});

// Parrainage (L-22) : partage natif du téléphone, sinon copie du lien dans le presse-papiers.
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-select-on-focus]').forEach((input) => {
        input.addEventListener('focus', () => input.select());
    });

    document.querySelectorAll('[data-share-url]').forEach((button) => {
        button.addEventListener('click', async () => {
            const url = button.dataset.shareUrl;
            try {
                if (navigator.share) {
                    await navigator.share({ title: button.dataset.shareTitle, url });
                    return;
                }
                await navigator.clipboard.writeText(url);
                const label = button.textContent;
                button.textContent = button.dataset.copied;
                setTimeout(() => { button.textContent = label; }, 2000);
            } catch {
                // Partage annulé ou presse-papiers refusé : le lien reste affiché, à copier à la main.
            }
        });
    });
});
