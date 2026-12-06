{{-- Fiche d'un sinistre (G-06, docs/ui/ecrans/16) : véhicule, sinistre, assurance et montants à gauche ; effet sur
     les réservations (D69) et suivi à droite. Actions dans l'en-tête de page, selon la policy (D70). Aucune
     facturation ici (D76). Points de rupture md et xl seulement (C35). --}}
@php
    /** @var \App\Filament\Resources\Incidents\Pages\ViewIncident $this */
    $incident = $this->incident();
    $vehicle = $incident->vehicle;
    $image = $this->vehicleImage();
    $affected = $this->affectedReservations();
    $uncovered = $this->uncovered();
@endphp

<x-filament-panels::page>
    <div class="grid items-start gap-5 xl:grid-cols-3">
        <div class="flex flex-col gap-5 xl:col-span-2">
            <x-av.card>
                <div class="flex flex-wrap items-center gap-5">
                    <x-av.vehicle-image :kind="$image['kind']" :color="$image['color']" :alt="$image['alt']" format="planning" class="bg-bg" />
                    <div class="flex flex-col gap-1">
                        <span class="text-title-3 font-semibold text-ink">{{ $vehicle->label() }}</span>
                        <span class="text-caption text-ink-700 tabular">
                            {{ $vehicle->category?->name ?? '—' }} · {{ \App\Support\Ui\Format::km($vehicle->mileage) }}
                            @if ($incident->contract !== null) · contrat {{ $incident->contract->number }} @endif
                        </span>
                        <span><x-av.badge :status="$vehicle->status" /></span>
                    </div>
                </div>
            </x-av.card>

            <x-av.card title="Véhicule et circonstances (G-06)">
                <dl class="grid gap-4 text-body md:grid-cols-3">
                    @foreach ([
                        'Date et heure' => \App\Support\Ui\Format::dateTime($incident->occurred_at),
                        'Lieu' => $incident->location ?? '—',
                        'Contrat' => $incident->contract?->number ?? '—',
                    ] as $label => $value)
                        <div class="flex flex-col gap-1">
                            <dt class="text-label text-ink-700">{{ $label }}</dt>
                            <dd class="font-semibold text-ink tabular">{{ $value }}</dd>
                        </div>
                    @endforeach
                    <div class="flex flex-col gap-1 md:col-span-3">
                        <dt class="text-label text-ink-700">Circonstances</dt>
                        <dd class="whitespace-pre-line text-ink">{{ $incident->description }}</dd>
                    </div>
                    <div class="flex flex-col gap-1 md:col-span-2">
                        <dt class="text-label text-ink-700">Tiers impliqué</dt>
                        <dd class="whitespace-pre-line text-ink">{{ $incident->third_party ?? 'Aucun' }}</dd>
                    </div>
                    <div class="flex flex-col gap-1">
                        <dt class="text-label text-ink-700">Constat</dt>
                        <dd>
                            @if ($url = $this->reportUrl())
                                <a href="{{ $url }}" class="font-semibold text-brand underline" target="_blank" rel="noopener">Ouvrir le constat</a>
                            @else
                                <span class="text-muted">Non joint</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </x-av.card>

            <x-av.card title="Assurance et montants">
                <dl class="grid gap-4 text-body md:grid-cols-3">
                    @foreach ([
                        'Assureur d’Aviator' => $incident->insurer?->name ?? '—',
                        'N° de déclaration' => $incident->report_reference ?? 'À recevoir',
                        'Montant estimé' => \App\Support\Ui\Format::money($incident->estimated_amount),
                        'Montant indemnisé' => \App\Support\Ui\Format::money($incident->indemnified_amount),
                        'Part non couverte (I-21)' => \App\Support\Ui\Format::money($uncovered),
                    ] as $label => $value)
                        <div class="flex flex-col gap-1">
                            <dt class="text-label text-ink-700">{{ $label }}</dt>
                            <dd class="font-semibold text-ink tabular">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
                <p class="mt-4 text-caption text-ink-700">
                    La franchise ou les dégâts facturés au client passent par la facturation ; le coût non couvert est saisi en
                    dépense « Sinistre non couvert » (D76).
                </p>
            </x-av.card>
        </div>

        <div class="flex flex-col gap-5">
            <x-av.card title="Effet sur les réservations">
                <p class="text-body text-ink-700">
                    @if ($incident->status === \App\Enums\IncidentStatus::Open && $vehicle->status === \App\Enums\VehicleStatus::Rented)
                        Véhicule en location : il passera « Indisponible » à son retour, jusqu'à l'expertise (D69).
                    @else
                        Jusqu'à l'expertise, le véhicule est « Indisponible » et ne peut pas être réservé (5.1).
                    @endif
                </p>
                @include('filament.maintenance.partials.affected-reservations', ['open' => $this->immobilises(), 'affected' => $affected])
            </x-av.card>

            <x-av.card title="Suivi">
                <x-av.timeline :items="$this->history()" />
            </x-av.card>
        </div>
    </div>
</x-filament-panels::page>
