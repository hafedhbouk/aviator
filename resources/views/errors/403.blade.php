{{-- État « Accès non autorisé » (docs/ui/02-composants.md §2, x-av.state forbidden ; 03-navigation §1).
     Décision C14 : la tentative n'est pas encore journalisée, le texte ne l'annonce donc pas. --}}
@php
    $home = auth()->check() ? (\Filament\Facades\Filament::getPanel('admin')->getUrl() ?? url('/admin')) : url('/admin/login');
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Accès non autorisé - Aviator</title>
    @vite('resources/css/app.css')
</head>
<body class="min-h-dvh bg-bg font-sans text-body text-ink">
    <header class="flex h-16 items-center border-b border-nav-divider bg-marine-900 px-4">
        <img src="{{ asset('images/aviator/logo-transparent.svg') }}" alt="Aviator Rent Car" class="h-14 w-36 object-cover">
    </header>
    <main class="mx-auto flex max-w-xl flex-col px-4 py-16">
        <h1 class="sr-only">Accès non autorisé</h1>
        <x-av.state kind="forbidden" title="Accès non autorisé">
            Cette page ou cette action n'est pas ouverte à votre profil. Si vous pensez en avoir besoin, adressez-vous au super admin.
            <x-slot:action>
                <x-av.button variant="secondary" :href="$home">Retour au tableau de bord</x-av.button>
            </x-slot:action>
        </x-av.state>
    </main>
</body>
</html>
