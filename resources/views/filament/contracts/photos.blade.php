{{-- Photos départ / retour côte à côte (avenant « Évolutions du parc », lot E4). Données :
     ComparePhotos::rows(), lues dans App\Domain\Rental\PhotoComparison ; aucun calcul ici. --}}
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

        @if ($rows === [])
            <x-av.card>
                <p class="text-body text-muted">Aucune photo d'état des lieux pour ce contrat.</p>
            </x-av.card>
        @endif

        @foreach ($rows as $row)
            <x-av.card :title="$row['angle']">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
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
