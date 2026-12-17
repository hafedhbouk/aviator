{{-- Contact (L-23, lot L16) : mot d'accueil saisi par le super admin, coordonnées de la fiche
     société (A-01) et de chaque agence active. Un client connecté écrit depuis « Messages » ;
     un visiteur, par le formulaire du site public s'il est ouvert (D128, lot S5). --}}
<x-client.layout :title="__('Contact')" :description="__('Joindre une agence Aviator Rent Car : téléphones, adresses et e-mails.')">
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
        @if ($formOpen && $agencies !== [])
            <x-client.visitor-form :agencies="$agencies" :months="$retentionMonths" />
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
</x-client.layout>
