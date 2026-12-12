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
