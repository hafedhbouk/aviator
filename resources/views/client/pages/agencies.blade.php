{{-- Agences et horaires (L-23, lot L16) : agences actives du paramétrage (A-02), lieux de départ
     et de retour, horaires. Aucune carte ni service étranger intégré (D123).
     Site ouvert (lot R5) : pleine largeur, deux agences par ligne sur ordinateur, lien vers la
     page de chaque agence ; site fermé, la page de l'espace client reste sur une colonne. --}}
<x-client.layout :title="__('Agences et horaires')" :wide="$siteOpen" :description="__('Adresses, téléphones et horaires des agences Aviator Rent Car.')">
    @if ($siteOpen)
        <x-slot:banner>
            <section class="border-b border-line bg-surface">
                <div class="mx-auto flex max-w-7xl flex-col gap-3 px-4 py-6 xl:px-10 xl:py-10">
                    <nav aria-label="{{ __('Fil d\'Ariane') }}" class="flex items-center gap-2 text-label text-muted">
                        <a href="{{ route('client.home') }}" class="inline-flex min-h-11 items-center text-lagon-700">{{ __('Accueil') }}</a>
                        <span aria-hidden="true">›</span>
                        <span aria-current="page">{{ __('Nos agences') }}</span>
                    </nav>
                    <h1 class="font-display text-title-1 font-extrabold text-marine xl:text-kpi">{{ __('Agences et horaires') }}</h1>
                    <p class="max-w-3xl text-body text-ink-700">{{ __('Adresses, téléphones, lieux de départ et de retour, et horaires de chaque agence.') }}</p>
                </div>
            </section>
        </x-slot:banner>
        <div class="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-8 xl:px-10 xl:py-12">
            @if ($agencies === [])
                <x-av.state kind="empty" :title="__('Aucune agence pour le moment')" class="rounded-xl border border-line bg-surface" />
            @else
                <div class="grid items-start gap-4 md:grid-cols-2 xl:gap-5">
                    @foreach ($agencies as $agency)
                        <x-client.agency-card :agency="$agency" :url="route('client.agency', ['code' => $agency->code])" class="p-5" />
                    @endforeach
                </div>
            @endif
            <a href="{{ route('client.contact') }}" class="flex min-h-11 w-fit items-center gap-2 text-body font-semibold text-lagon-700">{{ __('Nous écrire') }}<x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedArrowRight" class="size-4" /></a>
        </div>
    @else
        <section class="flex flex-col gap-3.5 px-4 py-4">
            <h1 class="font-display text-title-1 font-extrabold text-marine">{{ __('Agences et horaires') }}</h1>
            @forelse ($agencies as $agency)
                <x-client.agency-card :agency="$agency" />
            @empty
                <x-av.state kind="empty" :title="__('Aucune agence pour le moment')" class="rounded-xl border border-line bg-surface" />
            @endforelse
        </section>
    @endif
</x-client.layout>
