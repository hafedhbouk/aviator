<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hors connexion · Aviator</title>
    {{-- Page autonome, mise en cache par le service worker (D85) : tokens en ligne, aucune donnée. --}}
    <style>
        {!! $tokens !!}
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: var(--color-marine-900); color: var(--color-on-marine-strong); font-family: var(--font-sans); font-size: var(--text-body); }
        main { max-width: 22rem; padding: 1.5rem; text-align: center; }
        h1 { font-family: var(--font-display); font-size: var(--text-title-2); margin: 0 0 .75rem; }
        p { margin: 0 0 1rem; color: var(--color-on-marine); line-height: 1.5; }
        button { min-height: 48px; padding: 0 1.25rem; border: 0; border-radius: var(--radius-md); background: var(--color-lagon); color: var(--color-on-marine-strong); font: inherit; font-weight: 600; }
    </style>
</head>
<body>
    <main>
        <img src="/images/pwa/icon-192.png" alt="" width="64" height="64">
        <h1>Hors connexion</h1>
        <p>L'application a besoin du réseau. Aucune donnée n'est conservée sur cet appareil : reconnectez-vous puis réessayez.</p>
        <button type="button" onclick="location.reload()">Réessayer</button>
    </main>
</body>
</html>
