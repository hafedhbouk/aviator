{{-- Fiche d'un transfert entre agences (avenant « Évolutions du parc », lot E7, scénario 5) : trajet et départ / arrivée
     à gauche, photos dessous ; accord, écart de kilométrage et réservations à réaffecter à droite. Actions dans
     l'en-tête de page, selon TransferPolicy. Aucun calcul ici : écart et listes préparés par la page. --}}
@php
    /** @var \App\Filament\Resources\Transfers\Pages\ViewTransfer $this */
    $transfer = $this->transfer();
    $gap = $this->gap();
    $photos = $this->photos();
    $affected = $this->affectedReservations();
@endphp

<x-filament-panels::page>
    {{-- Lot C1 : frise d'étapes préparée par le domaine (page::progress). --}}
    <x-av.card>
        <x-av.steps :progress="$this->progress()" label="Étapes du transfert" />
    </x-av.card>

    <div class="grid items-start gap-5 xl:grid-cols-3">
        <div class="flex flex-col gap-5 xl:col-span-2">
            <x-av.card title="Trajet">
                <dl class="grid gap-4 text-body md:grid-cols-3">
                    @foreach ([
                        'Véhicule' => $transfer->vehicle->label(),
                        'De l’agence' => $transfer->fromAgency->name ?? '—',
                        'Vers l’agence' => $transfer->toAgency->name ?? '—',
                        'Souhaité pour le' => \App\Support\Ui\Format::date($transfer->needed_on),
                        'Distance prévue' => \App\Support\Ui\Format::km($transfer->distance_km),
                        'Demandé par' => $transfer->requester->name ?? '—',
                    ] as $label => $value)
                        <div class="flex flex-col gap-1">
                            <dt class="text-label text-ink-700">{{ $label }}</dt>
                            <dd class="font-semibold text-ink tabular">{{ $value }}</dd>
                        </div>
                    @endforeach
                    <div class="flex flex-col gap-1 md:col-span-3">
                        <dt class="text-label text-ink-700">Motif</dt>
                        <dd class="whitespace-pre-line text-ink">{{ $transfer->reason }}</dd>
                    </div>
                </dl>
            </x-av.card>

            <x-av.card title="Départ et arrivée">
                <dl class="grid gap-4 text-body md:grid-cols-2">
                    <div class="flex flex-col gap-2">
                        <dt class="text-label text-ink-700">Départ</dt>
                        <dd class="flex flex-col gap-1 text-ink tabular">
                            @if ($transfer->departed_at !== null)
                                <span class="font-semibold">{{ \App\Support\Ui\Format::dateTime($transfer->departed_at) }}</span>
                                <span>{{ \App\Support\Ui\Format::km($transfer->departure_mileage) }} · carburant {{ $this->fuel($transfer->departure_fuel_eighths) }}</span>
                                <span>{{ $transfer->driver_kind?->label() }} : {{ $transfer->driver_name }}</span>
                                <span class="text-caption text-ink-700">Arrivée prévue {{ \App\Support\Ui\Format::dateTime($transfer->planned_arrival_at) }}</span>
                                @if ($transfer->departure_document_warning !== null)
                                    <x-av.alert tone="warning">{{ $transfer->departure_document_warning }}.</x-av.alert>
                                @endif
                            @else
                                <span class="text-muted">Pas encore parti</span>
                            @endif
                        </dd>
                    </div>
                    <div class="flex flex-col gap-2">
                        <dt class="text-label text-ink-700">Arrivée</dt>
                        <dd class="flex flex-col gap-1 text-ink tabular">
                            @if ($transfer->arrived_at !== null)
                                <span class="font-semibold">{{ \App\Support\Ui\Format::dateTime($transfer->arrived_at) }}</span>
                                <span>{{ \App\Support\Ui\Format::km($transfer->arrival_mileage) }} · carburant {{ $this->fuel($transfer->arrival_fuel_eighths) }}</span>
                            @else
                                <span class="text-muted">Pas encore reçu</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </x-av.card>

            <x-av.card title="Photos">
                <div class="grid gap-4 md:grid-cols-2">
                    @foreach (['departure' => 'Départ', 'arrival' => 'Arrivée'] as $stage => $title)
                        <div class="flex flex-col gap-2">
                            <span class="text-label text-ink-700">{{ $title }}</span>
                            @if ($photos[$stage] === [])
                                <span class="text-caption text-muted">Pas de photo</span>
                            @else
                                <div class="grid grid-cols-3 gap-2">
                                    @foreach ($photos[$stage] as $index => $photo)
                                        <a href="{{ $photo['url'] }}" target="_blank" rel="noopener">
                                            <img src="{{ $photo['url'] }}" alt="Photo {{ $index + 1 }} — {{ strtolower($title) }}" class="aspect-[4/3] w-full rounded-md border border-line object-cover" loading="lazy">
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </x-av.card>
        </div>

        <div class="flex flex-col gap-5">
            <x-av.card title="Accord">
                <p class="text-body text-ink-700">
                    @switch($transfer->status)
                        @case(\App\Enums\TransferStatus::Requested) Demande en attente de l’accord du super admin. @break
                        @case(\App\Enums\TransferStatus::Refused) Demande refusée par le super admin. @break
                        @case(\App\Enums\TransferStatus::Cancelled) Transfert annulé : {{ $transfer->cancellation_reason }} @break
                        @default Transfert accordé par le super admin.
                    @endswitch
                </p>
                @if ($url = $this->approvalUrl())
                    <a href="{{ $url }}" class="mt-3 inline-block text-caption font-semibold text-brand underline">Voir la demande d’approbation</a>
                @endif
            </x-av.card>

            @if ($gap !== null)
                <x-av.card title="Kilométrage">
                    <x-av.alert :tone="$gap['flagged'] ? 'warning' : 'success'">{{ $gap['flagged'] ? 'Écart à vérifier : ' : '' }}{{ $gap['text'] }}</x-av.alert>
                </x-av.card>
            @endif

            @if ($affected !== [])
                <x-av.card title="Réservations à réaffecter">
                    <p class="mb-3 text-caption text-ink-700">Le véhicule quitte {{ $transfer->fromAgency->name ?? 'l’agence' }} : ces réservations confirmées doivent recevoir un autre véhicule.</p>
                    <ul class="flex flex-col gap-2">
                        @foreach ($affected as $reservation)
                            <li class="flex items-center justify-between gap-3 text-body tabular">
                                <span class="font-semibold text-ink">{{ $reservation->number }}</span>
                                <span class="text-caption text-ink-700">{{ \App\Support\Ui\Format::dateTime($reservation->starts_at) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </x-av.card>
            @endif
        </div>
    </div>
</x-filament-panels::page>
