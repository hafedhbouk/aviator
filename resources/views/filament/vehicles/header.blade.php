{{-- Bandeau de la fiche véhicule (BO-Vehicule-Fiche, zone 1) : image 4:3, modèle, statut, immatriculation,
     catégorie, année, carburant, boîte, couleur, agence, kilométrage, actions de la page.
     « + Photos » et la galerie attendent les photos du véhicule (décision C9). --}}
@php
    /** @var \App\Models\Vehicle $vehicle */
    $image = \App\Support\Ui\VehicleIllustration::for($vehicle);
    $details = collect([$vehicle->category?->name, $vehicle->year, $vehicle->fuel->label(), $vehicle->transmission->label(), $vehicle->color])->filter()->implode(' · ');
@endphp
<header class="fi-header av-vehicle-header flex flex-col gap-5 rounded-lg border border-line bg-surface p-5 md:flex-row md:items-start">
    <x-av.vehicle-image :kind="$image['kind']" :color="$image['color']" :alt="$image['alt']" format="main" class="w-full shrink-0 md:w-80" />
    <div class="flex min-w-0 flex-1 flex-col gap-1">
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="fi-header-heading">{{ trim($vehicle->brand.' '.$vehicle->model) }}</h1>
            <x-av.badge :status="$vehicle->status" />
        </div>
        <p class="text-title-3 font-semibold text-ink tabular">{{ $vehicle->plate_number }}</p>
        @if ($details !== '')
            <p class="text-body text-ink-700">{{ $details }}</p>
        @endif
        <p class="flex flex-wrap gap-x-4 text-body text-ink-700">
            <span>Agence de {{ $vehicle->agency->name ?? '—' }}@if ($vehicle->current_agency_id !== $vehicle->agency_id && $vehicle->currentAgency !== null) · actuellement à {{ $vehicle->currentAgency->name }}@endif</span>
            <span class="tabular">{{ \App\Support\Ui\Format::km($vehicle->mileage) }}</span>
        </p>
        @if ($vehicle->status === \App\Enums\VehicleStatus::Retired)
            <x-av.alert tone="neutral" glyph="×" title="Sorti du parc" class="mt-2">Les actions de modification sont masquées.</x-av.alert>
        @endif
    </div>
    @if ($actions !== [])
        <div class="flex shrink-0 flex-wrap gap-2 md:justify-end">
            <x-filament::actions :actions="$actions" />
        </div>
    @endif
</header>
