{{-- Page d'erreur : même habillage pour toutes (docs/ui/02-composants.md §2, x-av.state).
     link : { url, label } ou null ; jamais calculé ici, car les pages 500 et 503 s'affichent
     aussi quand la base de données ne répond plus. --}}
@props(['title', 'kind' => 'error', 'link' => null])
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} - Aviator</title>
    @vite('resources/css/app.css')
</head>
<body class="min-h-dvh bg-bg font-sans text-body text-ink">
    <header class="flex h-16 items-center border-b border-nav-divider bg-marine-900 px-4">
        <img src="{{ asset('images/aviator/logo-transparent.svg') }}" alt="Aviator Rent Car" class="h-14 w-36 object-cover">
    </header>
    <main class="mx-auto flex max-w-xl flex-col px-4 py-16">
        <x-av.state :kind="$kind" :title="$title" page>
            {{ $slot }}
            @if ($link !== null)
                <x-slot:action>
                    <x-av.button variant="secondary" :href="$link['url']">{{ $link['label'] }}</x-av.button>
                </x-slot:action>
            @endif
        </x-av.state>
    </main>
</body>
</html>
