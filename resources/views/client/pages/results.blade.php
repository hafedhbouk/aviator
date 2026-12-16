{{-- C-Resultats (docs/ui/ecrans/18-espace-client.md) : catégories disponibles pour l'agence et la
     période (L-07), du total HT le plus bas au plus haut. Disponibilité et prix : OnlineBooking.
     TODO(C-Resultats) : tri « Populaires » et étiquette « La plus demandée » absents, faute de
     règle de popularité (docs/espace_client/contenus_et_ecarts.md §2). --}}
@php
    $search = $criteria->query();
    $period = $criteria->period;
    $f = \App\Support\Ui\Format::class;
    $count = count($results);
@endphp
<x-client.layout :title="__('Véhicules disponibles')" :back="['url' => route('client.home', $search), 'label' => __('Recherche')]">
    <div class="flex flex-col gap-4 px-4 py-4">
        <a href="{{ route('client.home', $search) }}" class="flex items-center justify-between gap-3 rounded-xl border border-line bg-surface p-3.5">
            <span class="flex flex-col">
                <strong class="text-body font-bold text-ink">{{ $criteria->agency->city }} → {{ $criteria->agency->city }}</strong>
                <span class="text-label text-muted tabular-nums">{{ $f::shortDay($period->startsAt) }} {{ $f::time($period->startsAt) }} → {{ $f::shortDay($period->endsAt) }} {{ $f::time($period->endsAt) }} · {{ \App\Domain\CustomerPortal\Booking\OnlineBooking::daysLabel($criteria->billableDays) }}</span>
            </span>
            <span class="shrink-0 text-body font-bold text-lagon-700">{{ __('Modifier') }}</span>
        </a>

        @if (session('status'))
            <x-av.alert tone="warning">{{ session('status') }}</x-av.alert>
        @endif

        @if ($count === 0)
            <x-av.state kind="no-result" :title="__('Aucun véhicule disponible à ces dates à :city', ['city' => $criteria->agency->city])">
                {{ __('Essayez d\'autres dates') }}@if ($others !== []) {{ __('ou une autre agence') }}@endif.
                <x-slot:action>
                    <div class="flex flex-col items-center gap-3">
                        <a href="{{ route('client.home', $search) }}" class="flex h-12 items-center rounded-lg bg-lagon px-5 text-body font-semibold text-white hover:bg-lagon-700">{{ __('Modifier la recherche') }}</a>
                        @if ($others !== [])
                            <p class="text-label text-muted">{{ __('Disponible aux mêmes dates :') }}
                                @foreach ($others as $other)
                                    <a href="{{ route('client.results', ['agence' => $other->code] + $search) }}" class="font-semibold text-lagon-700 underline underline-offset-2">{{ $other->city }}</a>@if (! $loop->last), @endif
                                @endforeach
                            </p>
                        @endif
                    </div>
                </x-slot:action>
            </x-av.state>
        @else
            <h1 class="font-display text-title-2 font-bold text-marine">{{ $count > 1 ? __(':count catégories disponibles', ['count' => $count]) : __(':count catégorie disponible', ['count' => $count]) }}</h1>
            <div class="flex flex-col gap-3 md:grid md:grid-cols-2">
                @foreach ($results as $result)
                    <x-client.result-card :result="$result" :url="route('client.quote', $search + ['categorie' => $result->category->code])" />
                @endforeach
            </div>
            <p class="text-caption text-muted">{{ __('Le véhicule exact est attribué par l\'agence dans la catégorie choisie. Les catégories indisponibles à ces dates ne sont pas affichées.') }}</p>
        @endif
    </div>
</x-client.layout>
