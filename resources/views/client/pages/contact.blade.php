{{-- Contact (L-23, lot L16) : mot d'accueil saisi par le super admin, coordonnées de la fiche
     société (A-01) et de chaque agence active. Un client connecté écrit depuis « Messages » ;
     un visiteur, par le formulaire du site public s'il est ouvert (D128, lot S5), avec un sujet
     (lot R5). Site ouvert : pleine largeur, formulaire à côté des agences sur ordinateur. --}}
<x-client.layout :title="__('Contact')" :wide="$siteOpen" :description="__('Joindre une agence Aviator Rent Car : téléphones, adresses et e-mails.')">
    @if ($siteOpen)
        <x-slot:banner>
            <section class="border-b border-line bg-surface">
                <div class="mx-auto flex max-w-7xl flex-col gap-3 px-4 py-6 xl:px-10 xl:py-10">
                    <nav aria-label="{{ __('Fil d\'Ariane') }}" class="flex items-center gap-2 text-label text-muted">
                        <a href="{{ route('client.home') }}" class="inline-flex min-h-11 items-center text-lagon-700">{{ __('Accueil') }}</a>
                        <span aria-hidden="true">›</span>
                        <span aria-current="page">{{ __('Contact') }}</span>
                    </nav>
                    <h1 class="font-display text-title-1 font-extrabold text-marine xl:text-kpi">{{ __('Contact') }}</h1>
                    <p class="max-w-3xl text-body text-ink-700">{{ __('Une question, une demande de devis ? Écrivez à l\'agence de votre choix ou appelez-la directement.') }}</p>
                </div>
            </section>
        </x-slot:banner>
        {{-- Formulaire ouvert ou client connecté : coordonnées à côté ; sinon, sur toute la largeur. --}}
        @php($aside = $signedIn || ($formOpen && $agencies !== []))
        <div @class(['mx-auto grid w-full max-w-7xl items-start gap-8 px-4 py-8 xl:gap-10 xl:px-10 xl:py-12', 'xl:grid-cols-[minmax(0,1fr)_24rem]' => $aside])>
            <div class="flex min-w-0 flex-col gap-4">
                @if (session('status'))
                    <x-av.alert tone="success">{{ session('status') }}</x-av.alert>
                @endif
                @if ($text !== null)
                    <x-client.public-text :text="$text" />
                @endif
                @if ($signedIn)
                    <x-av.alert tone="info" :title="__('Une question sur une réservation ?')">
                        {{ __('Écrivez à l\'agence depuis votre espace : elle vous répond dans « Messages ».') }}
                        <a href="{{ route('client.messages') }}" class="inline-flex min-h-11 items-center font-semibold text-lagon-700 underline underline-offset-2">{{ __('Écrire un message') }}</a>
                    </x-av.alert>
                @endif
                @if ($formOpen && $agencies !== [])
                    <x-client.visitor-form :agencies="$agencies" :months="$retentionMonths" />
                @elseif (! $signedIn)
                    <p class="rounded-xl border border-line bg-surface p-5 text-body text-ink-700">{{ __('Pour un devis ou une question, appelez l\'agence de votre choix : ses coordonnées sont à côté.') }}</p>
                @endif
            </div>
            <aside aria-labelledby="coordonnees" @class(['flex min-w-0 flex-col gap-3', 'md:grid md:grid-cols-2 md:items-start xl:grid-cols-3' => ! $aside])>
                <h2 id="coordonnees" class="font-display text-title-2 font-bold text-marine md:col-span-full">{{ __('Nos coordonnées') }}</h2>
                @if ($company !== null && ($company['phone'] || $company['email']))
                    <article class="flex flex-col gap-1 rounded-xl border border-line bg-surface p-3.5">
                        <h3 class="font-display text-title-2 font-bold text-marine">{{ $company['name'] }}</h3>
                        @if ($company['address'])
                            <span class="text-label text-ink-700">{{ $company['address'] }}</span>
                        @endif
                        @if ($company['phone_href'])
                            <a href="{{ $company['phone_href'] }}" class="inline-flex min-h-11 items-center text-body font-semibold text-lagon-700 underline underline-offset-2 tabular-nums">{{ $company['phone'] }}</a>
                        @endif
                        @if ($company['email'])
                            <a href="mailto:{{ $company['email'] }}" class="inline-flex min-h-11 items-center text-label text-lagon-700 underline underline-offset-2">{{ $company['email'] }}</a>
                        @endif
                    </article>
                @endif
                @foreach ($agencies as $agency)
                    <x-client.agency-card :agency="$agency" :detailed="false" :nested="true" :url="route('client.agency', ['code' => $agency->code])" />
                @endforeach
                <a href="{{ route('client.agencies') }}" class="inline-flex min-h-11 items-center self-start font-semibold text-lagon-700 underline underline-offset-2 md:col-span-full md:justify-self-start">{{ __('Voir les horaires des agences') }}</a>
            </aside>
        </div>
    @else
        <section class="flex flex-col gap-3.5 px-4 py-4">
            <h1 class="font-display text-title-1 font-extrabold text-marine">{{ __('Contact') }}</h1>
            @if (session('status'))
                <x-av.alert tone="success">{{ session('status') }}</x-av.alert>
            @endif
            @if ($text !== null)
                <x-client.public-text :text="$text" />
            @endif
            @if ($signedIn)
                <x-av.alert tone="info" :title="__('Une question sur une réservation ?')">
                    {{ __('Écrivez à l\'agence depuis votre espace : elle vous répond dans « Messages ».') }}
                    <a href="{{ route('client.messages') }}" class="inline-flex min-h-11 items-center font-semibold text-lagon-700 underline underline-offset-2">{{ __('Écrire un message') }}</a>
                </x-av.alert>
            @endif
            @if ($company !== null && ($company['phone'] || $company['email']))
                <article class="flex flex-col gap-1 rounded-xl border border-line bg-surface p-3.5">
                    <h2 class="font-display text-title-2 font-bold text-marine">{{ $company['name'] }}</h2>
                    @if ($company['address'])
                        <span class="text-label text-ink-700">{{ $company['address'] }}</span>
                    @endif
                    @if ($company['phone_href'])
                        <a href="{{ $company['phone_href'] }}" class="inline-flex min-h-11 items-center text-body font-semibold text-lagon-700 underline underline-offset-2 tabular-nums">{{ $company['phone'] }}</a>
                    @endif
                    @if ($company['email'])
                        <a href="mailto:{{ $company['email'] }}" class="inline-flex min-h-11 items-center text-label text-lagon-700 underline underline-offset-2">{{ $company['email'] }}</a>
                    @endif
                </article>
            @endif
            @foreach ($agencies as $agency)
                <x-client.agency-card :agency="$agency" :detailed="false" />
            @endforeach
            <a href="{{ route('client.agencies') }}" class="inline-flex min-h-11 items-center self-start font-semibold text-lagon-700 underline underline-offset-2">{{ __('Voir les horaires des agences') }}</a>
        </section>
    @endif
</x-client.layout>
