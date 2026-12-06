{{-- Réservations touchées par une intervention, un sinistre ou une mise à l'écart (D69) : réaffectation proposée
     par le service de disponibilité, exécutée par AssignVehicle (méthode reassign de la page). Rien n'est déplacé
     automatiquement. Variables : $open (cause encore active), $affected (AffectedReservations). --}}
@if ($open && $affected !== [])
    <x-av.alert tone="warning" class="mt-4" :title="count($affected).' réservation'.(count($affected) > 1 ? 's' : '').' à réaffecter'">
        <ul class="flex flex-col gap-3">
            @foreach ($affected as $item)
                @php($reservation = $item['reservation'])
                <li class="flex flex-col gap-2">
                    <span class="tabular">
                        {{ $reservation->number }} · {{ \App\Support\Ui\Format::dateTime($reservation->starts_at) }} → {{ \App\Support\Ui\Format::dateTime($reservation->ends_at) }}
                    </span>
                    @forelse (array_slice($item['candidates'], 0, 2) as $candidate)
                        <x-av.button variant="secondary" size="sm"
                            wire:click="reassign({{ $reservation->id }}, {{ $candidate['vehicle_id'] }})"
                            wire:confirm="Réaffecter {{ $reservation->number }} au {{ $candidate['label'] }} ?">
                            Réaffecter au {{ $candidate['label'] }}
                        </x-av.button>
                    @empty
                        <span class="text-caption">Aucun véhicule de la catégorie libre sur la période : à traiter avec le client.</span>
                    @endforelse
                </li>
            @endforeach
        </ul>
    </x-av.alert>
@elseif ($open)
    <p class="mt-4 text-caption text-muted">Aucune réservation touchée.</p>
@endif
