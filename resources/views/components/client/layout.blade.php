{{-- Coque de l'espace client (docs/ui/03-navigation.md §5, D109) : en-tête marine-900 et filet
     cuivre 3 px ; visiteur : « Se connecter » et pied de page ; client connecté : avatar aux
     initiales et barre d'onglets (smartphone) ou liens texte (ordinateur).
     tabs : false pour les parcours sans onglets (devis, confirmation).
     back : ['url' => …, 'label' => …] remplace le logo par un lien de retour (« ‹ Recherche »).
     banner (emplacement) : bandeau en tête du contenu, sur toute la largeur de l'écran.
     description, canonical, image, structured : pages du site public (client.meta, lot S6).
     Pages du site, site ouvert (SiteShell, D132) : en-tête à menu, pied de page en colonnes et
     barre de contact sur téléphone, sur toute la largeur ; le contenu garde sa largeur tant que
     wide est faux (pages refaites par les lots R2 à R5). --}}
@props(['title', 'tabs' => true, 'back' => null, 'description' => null, 'canonical' => null, 'image' => null, 'structured' => null, 'wide' => false])
@php
    // Espace client fermé, site public ouvert (D126) : aucun compte affiché, même connecté avant.
    $areaOpen = \App\Http\Client\ClientNavigation::areaIsOpen();
    $account = $areaOpen ? app(\App\Domain\CustomerPortal\CustomerPortal::class)->account() : null;
    $navigation = $account !== null && $tabs ? \App\Http\Client\ClientNavigation::tabs() : [];
    $initials = $account === null ? '' : collect(preg_split('/\s+/u', trim($account->name)) ?: [])
        ->filter()->take(2)->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
    $site = \App\Http\Client\SiteShell::applies();
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __(':title - Aviator Rent Car', ['title' => $title]) }}</title>
    @if (request()->routeIs(\App\Http\Client\SearchIndexing::PAGES))
        <x-client.meta :title="$title" :description="$description" :canonical="$canonical" :image="$image" :structured="$structured" />
    @endif
    @vite(['resources/css/app.css', 'resources/js/client.js'])
    @if ($account !== null)
        {{-- Notifications push du client connecté (L-20, D120) : service worker sans cache. --}}
        <link rel="manifest" href="{{ route('client.manifest') }}">
        <meta name="theme-color" content="{{ \App\Support\Ui\DesignTokens::color('marine-900') }}">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="Aviator">
        <link rel="apple-touch-icon" href="{{ asset('images/pwa/apple-touch-icon.png') }}">
        @if (filled(config('webpush.vapid.public_key')) && config('aviator.push.enabled'))
            <meta name="aviator-push-key" content="{{ config('webpush.vapid.public_key') }}">
        @endif
        <meta name="aviator-sw" content="{{ route('client.service-worker', absolute: false) }}">
        @vite('resources/js/push.js')
    @endif
</head>
<body class="flex min-h-dvh flex-col bg-bg-client font-sans text-body text-ink">
    <a href="#contenu" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded-md focus:bg-surface focus:px-3 focus:py-2">{{ __('Aller au contenu') }}</a>

    @if ($site)
        <x-client.site-header :account="$account" :initials="$initials" :area-open="$areaOpen" />
    @else
    <header class="border-b-3 border-cuivre bg-marine-900">
        <div class="mx-auto flex max-w-3xl items-center justify-between gap-4 px-2 py-1.5">
            @if ($back !== null)
                <a href="{{ $back['url'] }}" class="flex min-h-11 items-center gap-2 px-2 text-title-3 font-bold text-white">
                    <span aria-hidden="true">‹</span>{{ $back['label'] }}
                </a>
            @else
                <a href="{{ route('client.home') }}" class="shrink-0">
                    <img src="{{ asset('images/aviator/logo-transparent.svg') }}" alt="{{ __('Aviator Rent Car') }}" class="h-13 w-32 object-cover">
                </a>
            @endif

            @if ($navigation !== [])
                <nav aria-label="{{ __('Mon espace') }}" class="hidden flex-1 items-center justify-end gap-5 md:flex">
                    @foreach ($navigation as $item)
                        <a href="{{ $item['url'] }}"
                           @if ($item['active']) aria-current="page" @endif
                           @class(['flex items-center gap-1.5 text-body font-semibold', 'text-white underline underline-offset-4' => $item['active'], 'text-on-marine hover:text-white' => ! $item['active']])>{{ $item['label'] }}@if ($item['badge'] > 0)<span class="flex h-4 min-w-4 items-center justify-center rounded-pill bg-danger px-1 text-caption leading-none font-bold text-white tabular-nums"><span class="sr-only">, </span>{{ $item['badge'] }}<span class="sr-only"> {{ $item['badge'] > 1 ? __('non lus') : __('non lu') }}</span></span>@endif</a>
                    @endforeach
                </nav>
            @endif

            @if ($account !== null)
                <a href="{{ route('client.account') }}"
                   class="mr-1 flex size-11 shrink-0 items-center justify-center rounded-pill bg-cuivre text-body font-bold text-marine-900"><span aria-hidden="true">{{ $initials }}</span><span class="sr-only">{{ __('Mon compte, :name', ['name' => $account->name]) }}</span></a>
            @elseif (! $areaOpen)
                <a href="{{ route('client.contact') }}"
                   class="flex min-h-11 items-center rounded-md border border-on-marine/40 px-3 text-body font-semibold text-white hover:bg-marine">{{ __('Nous contacter') }}</a>
            @else
                <a href="{{ route('client.login') }}"
                   class="flex min-h-11 items-center rounded-md border border-on-marine/40 px-3 text-body font-semibold text-white hover:bg-marine">{{ __('Se connecter') }}</a>
            @endif
        </div>
    </header>
    @endif

    <main id="contenu" @class(['flex w-full flex-1 flex-col', 'pb-20 md:pb-0' => $navigation !== []])>
        {{ $banner ?? '' }}
        <div @class(['mx-auto flex w-full flex-1 flex-col', 'max-w-3xl' => ! ($site && $wide)])>
            {{ $slot }}
        </div>
    </main>

    @if ($site)
        <div @class(['pb-18 xl:pb-0' => $navigation === [], 'pb-20 md:pb-0' => $navigation !== []])>
            <x-client.site-footer />
        </div>
        @if ($navigation === [])
            <x-client.site-contact-bar />
        @endif
    @elseif ($account === null)
        @php($footerLinks = \App\Http\Client\ClientNavigation::footerLinks())
        @php($siteLinks = \App\Http\Client\ClientNavigation::siteLinks())
        <footer class="bg-marine-900 text-label text-on-marine">
            <div class="mx-auto flex max-w-3xl flex-col gap-2.5 px-4 pt-5 pb-6">
                @if ($siteLinks !== [])
                    <nav aria-label="{{ __('Découvrir Aviator') }}" class="flex flex-wrap gap-x-4 gap-y-1.5">
                        @foreach ($siteLinks as $link)
                            <a href="{{ $link['url'] }}" class="inline-flex min-h-11 items-center text-white underline underline-offset-2">{{ $link['label'] }}</a>
                        @endforeach
                    </nav>
                @endif
                @if ($footerLinks !== [])
                    <nav aria-label="{{ __('Informations') }}" class="flex flex-wrap gap-x-4 gap-y-1.5">
                        @foreach ($footerLinks as $link)
                            <a href="{{ $link['url'] }}" class="inline-flex min-h-11 items-center text-white underline underline-offset-2">{{ $link['label'] }}</a>
                        @endforeach
                    </nav>
                @endif
                <span>{{ __('Aviator Rent Car') }}{{ ($cities = \App\Http\Client\ClientNavigation::agencyCities()) === [] ? '' : ' · '.implode(', ', $cities) }}</span>
            </div>
        </footer>
    @endif

    @if ($navigation !== [])
        <nav aria-label="{{ __('Mon espace') }}" class="fixed inset-x-0 bottom-0 z-30 grid border-t border-line bg-surface pb-2 md:hidden" style="grid-template-columns: repeat({{ count($navigation) }}, minmax(0, 1fr))">
            @foreach ($navigation as $item)
                <a href="{{ $item['url'] }}"
                   @if ($item['active']) aria-current="page" @endif
                   @class([
                       'relative flex min-h-11 flex-col items-center justify-center gap-0.5 py-2 text-caption',
                       'font-bold text-lagon-700' => $item['active'],
                       'text-muted' => ! $item['active'],
                   ])>
                    <x-filament::icon :icon="$item['icon']" class="size-5.5" />
                    <span>{{ $item['label'] }}</span>
                    @if ($item['badge'] > 0)
                        <span class="absolute top-1 left-1/2 ml-0.5 flex h-4 min-w-4 items-center justify-center rounded-pill bg-danger px-1 text-caption leading-none font-bold text-white tabular-nums">
                            <span class="sr-only">, </span>{{ $item['badge'] }}<span class="sr-only"> {{ $item['badge'] > 1 ? __('non lus') : __('non lu') }}</span>
                        </span>
                    @endif
                </a>
            @endforeach
        </nav>
    @endif
</body>
</html>
