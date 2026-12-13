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

// Choix qui recharge la page (agence de départ de l'accueil) : envoi du formulaire au
// changement ; sans JavaScript, le bouton « Afficher » de <noscript> fait de même.
document.addEventListener('change', (event) => {
    const input = event.target.closest('[data-autosubmit]');
    if (input && input.form) {
        input.form.requestSubmit();
    }
});
