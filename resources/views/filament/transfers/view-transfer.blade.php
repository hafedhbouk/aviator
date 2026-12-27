{{-- Fiche d'un transfert entre agences (avenant « Évolutions du parc », lot E7, scénario 5) : trajet et départ / arrivée
     à gauche, photos dessous ; accord, écart de kilométrage et réservations à réaffecter à droite. Actions dans
     l'en-tête de page, selon TransferPolicy. Aucun calcul ici : écart et listes préparés par la page. --}}
@php
    /** @var \App\Filament\Resources\Transfers\Pages\ViewTransfer $this */
    $transfer = $this->transfer();
    $gap = $this->gap();
    $photos = $this->photos();
    $affected = $this->affectedReservations();
    $route = $this->routeDiagram();
    $costs = $this->costs();
    $signatures = $this->signatureSlots();
    $damages = $this->damages();
    $field = 'min-h-12 w-full rounded-md border border-line-strong bg-surface px-3 text-input text-ink placeholder:text-subtle focus-within:border-lagon focus-within:outline-2 focus-within:outline-solid focus-within:outline-lagon';
@endphp

<x-filament-panels::page>
    @vite('resources/js/inspection.js')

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

                {{-- Lot C5b : schéma du trajet, sans fond de carte ni service extérieur. Places préparées
                     par TransferRouteDiagram (TODO(Q159)) ; le dessin est doublé d'une phrase lisible. --}}
                <section class="mt-5 flex flex-col gap-3 border-t border-line-soft pt-4" aria-labelledby="transfer-route">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h3 id="transfer-route" class="text-label font-semibold text-ink">Schéma du trajet</h3>
                        <span class="text-caption text-ink-700 tabular">{{ $route['summary'] }}</span>
                    </div>
                    <div class="relative mx-auto h-80 w-full max-w-sm rounded-lg bg-bg" aria-hidden="true">
                        @if ($route['route'])
                            <svg class="absolute inset-0 h-full w-full" viewBox="0 0 100 100" preserveAspectRatio="none">
                                <line x1="{{ $route['route']['x1'] }}" y1="{{ $route['route']['y1'] }}" x2="{{ $route['route']['x2'] }}" y2="{{ $route['route']['y2'] }}"
                                      class="stroke-lagon" stroke-width="3" stroke-dasharray="6 4" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                            </svg>
                        @endif
                        @if ($route['distance'])
                            <span class="absolute -translate-x-1/2 -translate-y-1/2 rounded-pill bg-surface px-2 text-caption font-semibold text-lagon-700 shadow-sm tabular"
                                  style="left: {{ $route['distance']['x'] }}%; top: {{ $route['distance']['y'] }}%">⇄ {{ $route['distance']['label'] }}</span>
                        @endif
                        @foreach ($route['agencies'] as $agency)
                            <div class="absolute flex -translate-x-1/2 -translate-y-1/2 flex-col items-center gap-1"
                                 style="left: {{ $agency['x'] }}%; top: {{ $agency['y'] }}%">
                                <span @class([
                                    'block size-3.5 rounded-pill border-2',
                                    'border-marine bg-marine' => $agency['role'] === 'from',
                                    'border-lagon bg-lagon' => $agency['role'] === 'to',
                                    'border-line-strong bg-surface' => $agency['role'] === 'other',
                                ])></span>
                                <span @class([
                                    'whitespace-nowrap text-caption',
                                    'font-semibold text-ink' => $agency['role'] !== 'other',
                                    'text-ink-700' => $agency['role'] === 'other',
                                ])>{{ $agency['name'] }}@if ($agency['role'] === 'from') · départ @elseif ($agency['role'] === 'to') · arrivée @endif</span>
                            </div>
                        @endforeach
                    </div>
                    @if ($route['unplaced'])
                        <p class="text-caption text-ink-700">Une agence dont la ville n’est pas connue est dessinée sur le bord gauche : le super admin règle sa place dans la fiche agence.</p>
                    @endif
                </section>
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

            {{-- Lot C5c : signatures de l'agent et du convoyeur, au départ et à l'arrivée, pendant le trajet ;
                 case vide : motif de l'absence (TODO(Q151), TODO(Q152)). Cases préparées par la page. --}}
            @if ($signatures !== [])
            <x-av.card title="Signatures">
                <div class="grid gap-4 md:grid-cols-2">
                    @foreach ($signatures as $slot)
                        <div class="flex flex-col gap-2 rounded-md border border-line-soft p-3" wire:key="signature-{{ $slot['slot'] }}">
                            <div class="flex items-baseline justify-between gap-2">
                                <h3 class="text-label font-semibold text-ink">{{ $slot['label'] }}</h3>
                                @if ($slot['url'] !== null)
                                    <x-av.badge tone="success" glyph="✓" label="Signée" />
                                @elseif ($slot['reason'] !== null)
                                    <x-av.badge tone="warning" glyph="▲" label="Sans signature" />
                                @else
                                    <x-av.badge tone="neutral" glyph="○" label="À signer" />
                                @endif
                            </div>
                            @if ($slot['url'] !== null)
                                <img src="{{ $slot['url'] }}" alt="Signature : {{ $slot['label'] }}" class="max-h-24 rounded-md bg-surface">
                                <p class="text-caption text-ink-700">{{ $slot['signer'] }}</p>
                            @elseif ($slot['reason'] !== null)
                                <p class="text-body text-ink">Motif : {{ $slot['reason'] }}</p>
                            @endif

                            @if ($slot['editable'])
                                @if ($slot['driver'])
                                    <label class="flex flex-col gap-1 text-label font-semibold text-ink-700">Nom du convoyeur
                                        <input type="text" wire:model="signerNames.{{ $slot['slot'] }}" maxlength="120" class="{{ $field }}">
                                    </label>
                                @endif
                                <div x-data="window.aviatorInspection.signatureField($wire, 'saveTransferSignature', ['{{ $slot['stage'] }}', '{{ $slot['role'] }}'])" wire:ignore>
                                    <canvas x-ref="canvas" class="h-32 w-full touch-none rounded-md border-2 border-dashed border-dropzone-line bg-surface" aria-label="Zone de signature : {{ $slot['label'] }}"></canvas>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <button type="button" @click="save()" :disabled="empty || saving"
                                            class="inline-flex h-12 items-center rounded-md bg-lagon px-5 font-semibold text-white hover:bg-lagon-700 disabled:cursor-not-allowed disabled:bg-disabled disabled:text-subtle">
                                            {{ $slot['url'] === null ? 'Enregistrer la signature' : 'Remplacer la signature' }}
                                        </button>
                                        <x-av.button size="lg" variant="secondary" x-on:click="clear()">Effacer</x-av.button>
                                    </div>
                                </div>
                                <div class="flex flex-wrap items-end gap-2">
                                    <label class="flex min-w-48 flex-1 flex-col gap-1 text-label font-semibold text-ink-700">Pas de signature (refus, absence) : motif
                                        <input type="text" wire:model="missingReasons.{{ $slot['slot'] }}" maxlength="255" class="{{ $field }}">
                                    </label>
                                    <x-av.button size="lg" variant="secondary" wire:click="markSignatureMissing('{{ $slot['stage'] }}', '{{ $slot['role'] }}')">Noter le motif</x-av.button>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </x-av.card>
            @endif

            {{-- Lot C5d (Q153, Q154) : dommages du départ et nouveaux dommages à l'arrivée, préparés par la page. --}}
            @if ($damages !== null)
            <x-av.card title="Dommages">
                <div class="grid gap-4 md:grid-cols-2">
                    @foreach ($damages['stages'] as $stage)
                        <div class="flex flex-col gap-2 rounded-md border border-line-soft p-3" wire:key="damages-{{ $stage['stage'] }}">
                            <div class="flex items-baseline justify-between gap-2">
                                <h3 class="text-label font-semibold text-ink">{{ $stage['title'] }}</h3>
                                @if ($stage['confirmed'])
                                    <x-av.badge tone="success" glyph="✓" label="Confirmé" />
                                @endif
                            </div>
                            @if ($stage['rows'] === [])
                                <x-av.state>{{ $stage['stage'] === 'departure' ? 'Aucun dommage relevé au départ.' : 'Aucun nouveau dommage.' }}</x-av.state>
                            @else
                                <ul class="flex flex-col gap-2">
                                    @foreach ($stage['rows'] as $row)
                                        <li class="flex items-start justify-between gap-3 text-body" wire:key="damage-{{ $row['id'] }}">
                                            <span class="flex flex-col">
                                                <span class="flex items-center gap-2 font-semibold">{{ $row['zone'] }}
                                                    @if ($row['carried'])
                                                        <x-av.badge tone="neutral" glyph="○" label="Déjà présent" />
                                                    @elseif ($stage['stage'] === 'departure')
                                                        <x-av.badge tone="info" glyph="●" label="Ajouté au départ" />
                                                    @else
                                                        <x-av.badge tone="warning" glyph="▲" label="Nouveau" />
                                                    @endif
                                                </span>
                                                <span class="text-ink">{{ $row['description'] }}</span>
                                                <span class="text-caption text-ink-700">{{ $row['severity'] }}</span>
                                            </span>
                                            @if ($row['removable'])
                                                <x-av.button size="lg" variant="secondary" wire:click="removeTransferDamage({{ $row['id'] }})">Retirer</x-av.button>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            @endif

                            @if ($stage['editable'])
                                <div class="flex flex-col gap-2 border-t border-line-soft pt-2">
                                    <label class="flex flex-col gap-1 text-label font-semibold text-ink-700">Zone
                                        <select wire:model="damageForms.{{ $stage['stage'] }}.zone" class="{{ $field }}">
                                            <option value="">Choisir une zone</option>
                                            @foreach ($damages['zones'] as $value => $label)
                                                <option value="{{ $value }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="flex flex-col gap-1 text-label font-semibold text-ink-700">Description
                                        <input type="text" wire:model="damageForms.{{ $stage['stage'] }}.description" maxlength="255" class="{{ $field }}">
                                    </label>
                                    <label class="flex flex-col gap-1 text-label font-semibold text-ink-700">Gravité
                                        <select wire:model="damageForms.{{ $stage['stage'] }}.severity" class="{{ $field }}">
                                            @foreach ($damages['severities'] as $value => $label)
                                                <option value="{{ $value }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <x-av.button size="lg" variant="secondary" wire:click="addTransferDamage('{{ $stage['stage'] }}')">Noter le dommage</x-av.button>
                                    @if ($stage['stage'] === 'departure')
                                        <p class="text-caption text-ink-700">La signature de l’agent au départ confirme cet état : il ne change plus ensuite.</p>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
                @if ($damages['incidents'] !== [])
                    <p class="mt-3 text-body text-ink-700">Sinistre déclaré :
                        @foreach ($damages['incidents'] as $incident)
                            @if ($incident['url'])
                                <a href="{{ $incident['url'] }}" class="font-semibold text-brand underline">{{ $incident['number'] }}</a>
                            @else
                                <span class="font-semibold">{{ $incident['number'] }}</span>
                            @endif
                        @endforeach
                    </p>
                @endif
            </x-av.card>
            @endif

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

            {{-- Lot C5e : frais du trajet, dépenses rattachées au transfert ; siège seulement (D70). --}}
            @if ($costs !== null)
                <x-av.card title="Frais du trajet">
                    @if ($costs['rows'] === [])
                        <x-av.state>Aucun frais enregistré pour ce transfert.</x-av.state>
                    @else
                        <ul class="flex flex-col gap-2">
                            @foreach ($costs['rows'] as $row)
                                <li @class(['flex items-start justify-between gap-3 text-body', 'text-muted' => $row['cancelled']])>
                                    <span class="flex flex-col">
                                        <span class="flex items-center gap-2 font-semibold">{{ $row['nature'] }}@if ($row['cancelled'])<x-av.badge :status="$row['cancelled']" />@endif</span>
                                        <span class="text-caption text-ink-700">{{ $row['date'] }} · {{ $row['supplier'] }}</span>
                                    </span>
                                    <span class="text-right tabular">{{ $row['excl_tax'] }} HT<br><span class="text-caption text-ink-700">{{ $row['incl_tax'] }} TTC</span></span>
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-3 flex justify-between border-t border-line-soft pt-3 text-body font-semibold tabular">
                            <span>Total</span><span>{{ $costs['total_excl_tax'] }} HT · {{ $costs['total_incl_tax'] }} TTC</span>
                        </p>
                    @endif
                    <p class="mt-3 text-caption text-ink-700">Dépenses au nom de l’agence {{ $costs['agency'] }}, comptées avec les dépenses du véhicule.</p>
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
