{{-- Photos départ / retour côte à côte (avenant « Évolutions du parc », lot E4). Données :
     ComparePhotos::rows(), lues dans App\Domain\Rental\PhotoComparison ; aucun calcul ici.
     Complément, lot C2 : bandeau départ contre retour (C2c, ComparePhotos::banner()) ; pour un angle photographié
     au départ et au retour, vue « Superposées » avec un curseur (C2b) : départ à gauche du curseur, retour à droite. --}}
@php
    /** @var \App\Filament\Resources\Contracts\Pages\ComparePhotos $this */
    $rows = $this->rows();
    $contract = $this->contract();
@endphp

<x-filament-panels::page>
    <div class="flex flex-col gap-4">
        <p class="text-body text-ink-700">
            {{ $contract->vehicle?->label() }} · départ le {{ \App\Support\Ui\Format::dateTime($contract->departed_at ?? $contract->starts_at) }}
            @if ($contract->returned_at)
                · retour le {{ \App\Support\Ui\Format::dateTime($contract->returned_at) }}
            @endif
        </p>

        <section aria-label="Départ contre retour" class="grid grid-cols-1 gap-3 md:grid-cols-3">
            @foreach ($this->banner() as $tile)
                <x-av.kpi-tile :label="$tile['label']" :value="$tile['value']" :variation="$tile['variation']" />
            @endforeach
        </section>

        @if ($rows === [])
            <x-av.card>
                <p class="text-body text-muted">Aucune photo d'état des lieux pour ce contrat.</p>
            </x-av.card>
        @endif

        @foreach ($rows as $row)
            @php($overlay = $row['departure'] !== [] && $row['return'] !== [])
            <x-av.card :title="$row['angle']" x-data="{ mode: 'side', split: 50 }">
                @if ($overlay)
                    <div role="radiogroup" aria-label="Affichage · {{ $row['angle'] }}" class="mb-3 flex flex-wrap gap-1.5">
                        @foreach (['side' => 'Côte à côte', 'overlay' => 'Superposées'] as $mode => $modeLabel)
                            <button type="button" role="radio" x-on:click="mode = @js($mode)" x-bind:aria-checked="mode === @js($mode) ? 'true' : 'false'"
                                class="min-h-10 rounded-md border px-4 text-label font-semibold transition duration-150"
                                x-bind:class="mode === @js($mode) ? 'border-lagon bg-lagon text-white' : 'border-line-strong bg-surface text-ink hover:bg-bg'">{{ $modeLabel }}</button>
                        @endforeach
                    </div>
                    <div x-show="mode === 'overlay'" x-cloak class="flex flex-col gap-2">
                        <div class="relative aspect-[4/3] w-full max-w-3xl overflow-hidden rounded-md border border-line">
                            <img src="{{ $this->photoUrl($row['departure'][0]) }}" alt="Départ · {{ $row['angle'] }}" loading="lazy" class="absolute inset-0 size-full object-cover">
                            <img src="{{ $this->photoUrl($row['return'][0]) }}" alt="Retour · {{ $row['angle'] }}" loading="lazy" class="absolute inset-0 size-full object-cover"
                                x-bind:style="'clip-path: inset(0 0 0 ' + split + '%)'">
                            <div aria-hidden="true" class="pointer-events-none absolute inset-y-0 w-0.5 bg-surface shadow-md" x-bind:style="'left: calc(' + split + '% - 1px)'"></div>
                            <span class="absolute top-2 left-2 rounded-sm bg-ink px-2 py-0.5 text-caption font-semibold text-surface">Départ</span>
                            <span class="absolute top-2 right-2 rounded-sm bg-ink px-2 py-0.5 text-caption font-semibold text-surface">Retour</span>
                        </div>
                        <label class="flex max-w-3xl items-center gap-3 text-label font-semibold text-ink-700">
                            <span class="shrink-0">Départ</span>
                            <input type="range" min="0" max="100" step="1" x-model.number="split" class="w-full accent-lagon"
                                aria-label="Curseur départ / retour · {{ $row['angle'] }}" x-bind:aria-valuetext="split + ' % départ'">
                            <span class="shrink-0">Retour</span>
                        </label>
                    </div>
                @endif
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2" @if ($overlay) x-show="mode === 'side'" @endif>
                    @foreach (['departure' => 'Départ', 'return' => 'Retour'] as $side => $label)
                        <section aria-label="{{ $row['angle'] }} · {{ $label }}" class="flex flex-col gap-2">
                            <h3 class="text-label font-semibold text-ink-700">{{ $label }}</h3>
                            @forelse ($row[$side] as $photo)
                                <a href="{{ $this->photoUrl($photo) }}" target="_blank" class="block">
                                    <img src="{{ $this->photoUrl($photo) }}" alt="{{ $label }} · {{ $row['angle'] }}" loading="lazy"
                                         class="aspect-[4/3] w-full rounded-md border border-line object-cover">
                                </a>
                            @empty
                                <div class="flex aspect-[4/3] w-full items-center justify-center rounded-md border border-dashed border-line-strong bg-bg text-caption text-muted">
                                    Pas de photo
                                </div>
                            @endforelse
                        </section>
                    @endforeach
                </div>
            </x-av.card>
        @endforeach
    </div>
</x-filament-panels::page>
