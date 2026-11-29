{{-- Ligne de « Aujourd'hui » : heure, vignette, client, véhicule, statut, action de la ligne.
     compact : liste unique de la tablette et du smartphone (sens DÉPART / RETOUR, bouton 48 px, 170 px minimum). --}}
@php
    /** @var \App\Filament\Pages\Today\TodayMovement $row */
    $image = $row->vehicle !== null ? \App\Support\Ui\VehicleIllustration::for($row->vehicle) : ['kind' => 'citadine', 'color' => \App\Support\Ui\VehicleIllustration::DEFAULT_COLOR, 'alt' => $row->vehicleLabel];
@endphp
<div @class([
    'flex flex-col gap-3 border-b border-line-soft px-5 py-4 last:border-0',
    'bg-row-late' => $row->late,
])>
    <div class="flex items-center gap-4">
        <div class="flex w-14 shrink-0 flex-col">
            <span class="text-title-3 font-semibold text-ink tabular">{{ $row->time }}</span>
            @if ($compact)
                <span @class([
                    'text-caption font-semibold uppercase',
                    'text-lagon-700' => $row->kind === \App\Filament\Pages\Today\TodayMovement::DEPARTURE,
                    'text-muted' => $row->kind === \App\Filament\Pages\Today\TodayMovement::RETURN,
                ])>{{ $row->kind === \App\Filament\Pages\Today\TodayMovement::DEPARTURE ? 'Départ' : 'Retour' }}</span>
            @endif
        </div>
        <x-av.vehicle-image :kind="$image['kind']" :color="$image['color']" :alt="$image['alt']" format="thumb" @class(['md:max-xl:h-14 md:max-xl:w-22' => $compact]) />
        <div class="min-w-0 flex-1">
            <p class="truncate text-body font-semibold text-ink">
                <a href="{{ $row->url }}" class="hover:underline">{{ $row->customer }}</a>
                <span class="text-caption font-normal text-muted tabular">· {{ $row->number }}</span>
            </p>
            <p class="truncate text-caption text-muted tabular">{{ $row->vehicleLabel }}</p>
            <div class="mt-1 flex flex-wrap gap-1 empty:hidden">
                {{-- Smartphone : le statut passe sous le texte pour laisser la place au nom. --}}
                <x-av.badge :status="$row->status" class="md:hidden" />
                @foreach ($row->notes as $note)
                    <x-av.badge :status="$note" />
                @endforeach
            </div>
        </div>
        <x-av.badge :status="$row->status" class="shrink-0 max-md:hidden" />
        @if ($compact)
            <div class="hidden shrink-0 md:block">
                <x-av.button :href="$row->actionUrl" :variant="$row->primary ? 'primary' : 'secondary'" size="lg" class="min-w-42">{{ $row->actionLabel }}</x-av.button>
            </div>
        @endif
    </div>
    <div @class(['md:hidden' => $compact])>
        <x-av.button :href="$row->actionUrl" :variant="$row->primary ? 'primary' : 'secondary'" :size="$compact ? 'lg' : 'sm'" :block="$compact">{{ $row->actionLabel }}</x-av.button>
    </div>
</div>
