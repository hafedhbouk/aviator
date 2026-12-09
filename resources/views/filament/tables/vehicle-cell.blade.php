{{-- Cellule « Véhicule » : vignette, modèle, immatriculation (04-tableaux-graphiques §1).
     `mobileStatus` (liste des véhicules) : statut sous l'immatriculation au smartphone, où la
     colonne « Statut » est masquée (J-09). --}}
@php
    /** @var \App\Models\Vehicle|null $vehicle */
    $vehicle = $getState();
@endphp
@if ($vehicle instanceof \App\Models\Vehicle)
    @php $image = \App\Support\Ui\VehicleIllustration::for($vehicle); @endphp
    <div class="flex items-center gap-3 px-3 py-2">
        <x-av.vehicle-image :kind="$image['kind']" :color="$image['color']" :alt="$image['alt']" format="thumb" />
        <div @class(['min-w-0', 'max-w-44 md:max-w-none' => $mobileStatus ?? false])>
            <p class="truncate text-body font-semibold text-ink">{{ trim($vehicle->brand.' '.$vehicle->model) }}</p>
            <p class="text-caption text-muted tabular">{{ $vehicle->plate_number }}</p>
            @if ($mobileStatus ?? false)
                <x-av.badge :status="$vehicle->status" class="mt-1 md:hidden" />
            @endif
        </div>
    </div>
@else
    {{-- Pas de véhicule : texte de remplacement (« Citadine · véhicule à affecter »). --}}
    <span class="block px-3 py-2 text-body text-muted">{{ is_string($vehicle) ? $vehicle : '—' }}</span>
@endif
