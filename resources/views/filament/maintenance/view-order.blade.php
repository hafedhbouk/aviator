{{-- Fiche d'une intervention (BO-Intervention, docs/ui/ecrans/16) : véhicule, intervention (G-02), montant et
     justificatif (RG-17) à gauche ; effet sur les réservations avec la réaffectation proposée (G-03, D69) et suivi
     à droite. Actions dans l'en-tête de page, selon la policy (D70). Points de rupture md et xl seulement (C35). --}}
@php
    /** @var \App\Filament\Resources\MaintenanceOrders\Pages\ViewMaintenanceOrder $this */
    $order = $this->order();
    $vehicle = $order->vehicle;
    $image = $this->vehicleImage();
    $affected = $this->affectedReservations();
    $open = in_array($order->status, [\App\Enums\MaintenanceOrderStatus::Planned, \App\Enums\MaintenanceOrderStatus::InProgress], true);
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
                            · rattaché à {{ $vehicle->agency?->name ?? '—' }}, actuellement à {{ $vehicle->currentAgency?->name ?? '—' }}
                        </span>
                        <span><x-av.badge :status="$vehicle->status" /></span>
                    </div>
                </div>
            </x-av.card>

            <x-av.card title="Intervention (G-02)">
                <dl class="grid gap-4 text-body md:grid-cols-3">
                    @foreach ([
                        'Type' => $order->type->label(),
                        'Fournisseur' => $order->supplier?->name ?? '—',
                        'Début' => \App\Support\Ui\Format::dateTime($order->started_at ?? $order->planned_start_at),
                        'Fin prévue' => \App\Support\Ui\Format::dateTime($order->planned_end_at),
                        'Lié à' => $order->contract !== null ? 'Restitution '.$order->contract->number : ($order->plan !== null ? 'Plan « '.$order->plan->label.' »' : '—'),
                        'Kilométrage' => $order->ended_mileage !== null ? \App\Support\Ui\Format::km($order->ended_mileage).' (fin)' : \App\Support\Ui\Format::km($vehicle->mileage),
                    ] as $label => $value)
                        <div class="flex flex-col gap-1">
                            <dt class="text-label text-ink-700">{{ $label }}</dt>
                            <dd class="font-semibold text-ink tabular">{{ $value }}</dd>
                        </div>
                    @endforeach
                    <div class="flex flex-col gap-1 md:col-span-3">
                        <dt class="text-label text-ink-700">Description</dt>
                        <dd class="whitespace-pre-line text-ink">{{ $order->description }}</dd>
                    </div>
                </dl>
            </x-av.card>

            <x-av.card title="Montant et justificatif">
                <dl class="grid gap-4 text-body md:grid-cols-3">
                    <div class="flex flex-col gap-1">
                        <dt class="text-label text-ink-700">Montant HT</dt>
                        <dd class="font-semibold text-ink tabular">
                            {{ $order->amount_kind?->label() ?? 'Non saisi' }}{{ $order->amount !== null ? ' · '.\App\Support\Ui\Format::money($order->amount) : '' }}
                        </dd>
                    </div>
                    <div class="flex flex-col gap-1">
                        <dt class="text-label text-ink-700">Mois d'imputation (RG-17)</dt>
                        <dd class="font-semibold text-ink">{{ $order->charge_month !== null ? ucfirst($order->charge_month->locale('fr')->translatedFormat('F Y')) : '—' }}</dd>
                        <dd class="text-caption text-muted">La dépense n'est comptée qu'une fois, dans ce mois.</dd>
                    </div>
                    <div class="flex flex-col gap-1">
                        <dt class="text-label text-ink-700">Justificatif</dt>
                        <dd>
                            @if ($url = $this->fileUrl())
                                <a href="{{ $url }}" class="font-semibold text-brand underline" target="_blank" rel="noopener">Ouvrir le justificatif</a>
                            @else
                                <span class="text-muted">Devis ou facture du fournisseur à ajouter (obligatoire pour terminer)</span>
                            @endif
                        </dd>
                    </div>
                </dl>
                @if ($order->expense !== null)
                    <p class="mt-4 text-caption text-ink-700 tabular">
                        Dépense enregistrée : {{ \App\Support\Ui\Format::money($order->expense->amount_excl_tax) }} HT
                        · TVA {{ \App\Support\Ui\Format::money($order->expense->tax_amount) }}
                        · {{ \App\Support\Ui\Format::money($order->expense->amount_incl_tax) }} TTC
                        @if ($order->expense->document_number) · pièce {{ $order->expense->document_number }} @endif
                    </p>
                @endif
            </x-av.card>
        </div>

        <div class="flex flex-col gap-5">
            <x-av.card title="Effet sur les réservations">
                <p class="text-body text-ink-700">Pendant l'intervention, le véhicule est retiré du planning et ne peut pas être réservé (G-03).</p>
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
            </x-av.card>

            <x-av.card title="Suivi">
                <x-av.timeline :items="$this->history()" />
            </x-av.card>
        </div>
    </div>
</x-filament-panels::page>
