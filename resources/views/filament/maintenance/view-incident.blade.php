{{-- Fiche d'un sinistre (G-06, docs/ui/ecrans/16) : véhicule, sinistre, assurance et montants à gauche ; effet sur
     les réservations (D69) et suivi à droite. Actions dans l'en-tête de page, selon la policy (D70). Aucune
     facturation ici (D76). Points de rupture md et xl seulement (C35).
     Lot E5 : réparations rattachées et bilan à gauche ; journal des étapes, relance de l'assureur et sinistralité du
     véhicule à droite. Montants calculés par IncidentBalance, jamais ici.
     Complément, lot C3 : photos du contrat jointes d'office (à gauche) et pièces du dossier cochées au fil des étapes
     (à droite), préparées par IncidentPieces ; état toujours écrit, jamais la couleur seule. --}}
@php
    /** @var \App\Filament\Resources\Incidents\Pages\ViewIncident $this */
    $incident = $this->incident();
    $vehicle = $incident->vehicle;
    $image = $this->vehicleImage();
    $affected = $this->affectedReservations();
    $uncovered = $this->uncovered();
    $balance = $this->balance();
    $steps = $this->steps();
    $reminder = $this->reminder();
    $claims = $this->vehicleIncidents();
    $pieces = $this->pieces();
    $photos = $this->contractPhotos();
    $pieceStates = [
        \App\Domain\Maintenance\IncidentPieces::PRESENT => [\App\Support\Ui\Tone::Success, '✓'],
        \App\Domain\Maintenance\IncidentPieces::MISSING => [\App\Support\Ui\Tone::Warning, '!'],
        \App\Domain\Maintenance\IncidentPieces::LATER => [\App\Support\Ui\Tone::Neutral, '○'],
        \App\Domain\Maintenance\IncidentPieces::NOT_APPLICABLE => [\App\Support\Ui\Tone::Neutral, '–'],
    ];
@endphp

<x-filament-panels::page>
    {{-- Lot C1 : frise d'étapes préparée par le domaine (page::progress). --}}
    <x-av.card>
        <x-av.steps :progress="$this->progress()" label="Étapes du sinistre" />
    </x-av.card>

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

            <x-av.card title="Véhicule et circonstances">
                <dl class="grid gap-4 text-body md:grid-cols-3">
                    @foreach ([
                        'Date et heure' => \App\Support\Ui\Format::dateTime($incident->occurred_at),
                        'Lieu' => $incident->location ?? '—',
                        'Contrat' => $incident->contract?->number ?? '—',
                    ] + ($incident->transfer_id !== null ? ['Transfert' => $incident->transfer?->number ?? '—'] : []) as $label => $value)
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

            @if ($photos !== null)
                <x-av.card title="Photos de l’état des lieux du contrat">
                    <div class="flex flex-col gap-3">
                        @foreach ($photos['rows'] as $row)
                            <div class="grid grid-cols-2 gap-2">
                                @foreach (['departure' => 'Départ', 'return' => 'Retour'] as $side => $label)
                                    <figure class="flex flex-col gap-1">
                                        @if ($row[$side] !== null)
                                            <img src="{{ $row[$side] }}" alt="{{ $label }} · {{ $row['angle'] }}" loading="lazy" class="aspect-[4/3] w-full rounded-md border border-line object-cover">
                                        @else
                                            <div class="flex aspect-[4/3] w-full items-center justify-center rounded-md border border-dashed border-line-strong bg-bg text-caption text-muted">Pas de photo</div>
                                        @endif
                                        <figcaption class="text-caption text-ink-700">{{ $row['angle'] }} · {{ $label }}</figcaption>
                                    </figure>
                                @endforeach
                            </div>
                        @endforeach
                        <p class="flex flex-wrap gap-4 text-caption">
                            <a href="{{ $photos['compare'] }}" class="font-semibold text-brand underline">Comparer les photos départ / retour</a>
                            <a href="{{ $photos['pdf'] }}" class="font-semibold text-brand underline">Dossier photo (PDF)</a>
                        </p>
                    </div>
                </x-av.card>
            @endif

            <x-av.card title="Assurance et montants">
                <dl class="grid gap-4 text-body md:grid-cols-3">
                    @foreach ([
                        'Assureur d’Aviator' => $incident->insurer?->name ?? '—',
                        'N° de déclaration' => $incident->report_reference ?? 'À recevoir',
                        'Montant estimé' => \App\Support\Ui\Format::money($incident->estimated_amount),
                        'Montant indemnisé' => \App\Support\Ui\Format::money($incident->indemnified_amount),
                        'Part non couverte' => \App\Support\Ui\Format::money($uncovered),
                    ] as $label => $value)
                        <div class="flex flex-col gap-1">
                            <dt class="text-label text-ink-700">{{ $label }}</dt>
                            <dd class="font-semibold text-ink tabular">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
                <p class="mt-4 text-caption text-ink-700">
                    La franchise ou les dégâts facturés au client passent par la facturation ; le coût non couvert est saisi en
                    dépense « Sinistre non couvert ».
                </p>
            </x-av.card>

            <x-av.card title="Réparations">
                @if ($balance->orders === [])
                    <p class="text-body text-ink-700">Aucune réparation rattachée. « Ouvrir une réparation » retire le véhicule du planning sur la période prévue.</p>
                @else
                    <ul class="flex flex-col divide-y divide-line">
                        @foreach ($balance->orders as $order)
                            <li class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                                <div class="flex flex-col gap-1">
                                    <a href="{{ $this->orderUrl($order) }}" class="font-semibold text-brand underline">{{ $order->number }}</a>
                                    <span class="text-caption text-ink-700 tabular">
                                        {{ \App\Support\Ui\Format::dateTime($order->planned_start_at) }} → {{ \App\Support\Ui\Format::dateTime($order->planned_end_at) }}
                                        @if ($order->supplier !== null) · {{ $order->supplier->name }} @endif
                                    </span>
                                </div>
                                <div class="flex items-center gap-3">
                                    <span class="text-body font-semibold text-ink tabular">
                                        @if ($order->amount !== null)
                                            {{ $order->amount_kind?->label() }} {{ \App\Support\Ui\Format::money($order->amount) }} HT
                                        @else
                                            <span class="text-muted">Devis à saisir</span>
                                        @endif
                                    </span>
                                    <x-av.badge :status="$order->status" />
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-av.card>

            <x-av.card title="Bilan du sinistre">
                <dl class="grid gap-4 text-body md:grid-cols-3">
                    @foreach ([
                        ($balance->repairsFromEstimate ? 'Réparations (estimation de l’expert)' : 'Réparations HT') => \App\Support\Ui\Format::money($balance->repairs),
                        'Franchise facturée au client HT' => \App\Support\Ui\Format::money($balance->deductible),
                        'Indemnité de l’assureur' => \App\Support\Ui\Format::money($balance->indemnity),
                        'Reste à charge' => \App\Support\Ui\Format::money($balance->remaining),
                        'Jours d’immobilisation' => $balance->immobilisedDays,
                    ] as $label => $value)
                        <div class="flex flex-col gap-1">
                            <dt class="text-label text-ink-700">{{ $label }}</dt>
                            <dd class="font-semibold text-ink tabular">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if ($balance->provisional)
                    <p class="mt-4 text-caption text-ink-700">
                        Bilan provisoire :
                        @if ($balance->ordersWithoutAmount > 0) {{ $balance->ordersWithoutAmount }} réparation(s) sans montant ; @endif
                        définitif une fois l’indemnité saisie. Reste à charge = réparations − indemnité − franchise.
                    </p>
                @endif
            </x-av.card>
        </div>

        <div class="flex flex-col gap-5">
            <x-av.card title="Effet sur les réservations">
                <p class="text-body text-ink-700">
                    @if ($incident->status === \App\Enums\IncidentStatus::Open && $vehicle->status === \App\Enums\VehicleStatus::Rented)
                        Véhicule en location : il passera « Indisponible » à son retour, jusqu'à l'expertise.
                    @else
                        Jusqu'à l'expertise, le véhicule est « Indisponible » et ne peut pas être réservé.
                    @endif
                </p>
                @include('filament.maintenance.partials.affected-reservations', ['open' => $this->immobilises(), 'affected' => $affected])
            </x-av.card>

            <x-av.card title="Suivi">
                <x-av.timeline :items="$this->history()" />
            </x-av.card>

            <x-av.card title="Pièces du dossier">
                <ul class="flex flex-col gap-3">
                    @foreach ($pieces as $piece)
                        @php([$tone, $glyph] = $pieceStates[$piece['state']])
                        <li class="flex items-start gap-3">
                            <span aria-hidden="true" class="{{ $tone->softCircleClasses() }} flex size-7 shrink-0 items-center justify-center rounded-pill text-label font-bold">{{ $glyph }}</span>
                            <div class="flex min-w-0 flex-col gap-1">
                                <span class="text-body font-semibold text-ink">{{ $piece['label'] }}</span>
                                <span class="text-caption {{ $tone->textClass() }}">{{ $piece['note'] }}</span>
                                @foreach ($piece['links'] as $link)
                                    @if ($link['url'] !== null)
                                        <a href="{{ $link['url'] }}" class="text-caption font-semibold text-brand underline" target="_blank" rel="noopener">{{ $link['label'] }}</a>
                                    @else
                                        <span class="text-caption text-muted">{{ $link['label'] }}</span>
                                    @endif
                                @endforeach
                            </div>
                        </li>
                    @endforeach
                </ul>
            </x-av.card>

            <x-av.card title="Journal des étapes">
                @if ($reminder !== null)
                    <x-av.alert :tone="$reminder['late'] ? 'warning' : 'info'" class="mb-4">
                        @if ($reminder['late'])
                            Sans nouvelle de l’assureur depuis le {{ $reminder['since'] }} : relancez-le, puis notez la relance.
                        @else
                            Dernière nouvelle de l’assureur le {{ $reminder['since'] }} ; relance prévue le {{ $reminder['due'] }}.
                        @endif
                    </x-av.alert>
                @endif
                @if ($steps === [])
                    <p class="text-body text-ink-700">Aucune étape notée. « Noter une étape » date la déclaration, l’expertise, le devis, la relance…</p>
                @else
                    <ol class="flex flex-col gap-3">
                        @foreach ($steps as $step)
                            <li class="flex flex-col gap-1">
                                <span class="text-body font-semibold text-ink">{{ $step['kind'] }}</span>
                                <span class="text-caption text-ink-700 tabular">{{ $step['date'] }} · {{ $step['author'] }}</span>
                                @if ($step['note'] !== null)
                                    <span class="whitespace-pre-line text-caption text-ink">{{ $step['note'] }}</span>
                                @endif
                                @if ($step['url'] !== null)
                                    <a href="{{ $step['url'] }}" class="text-caption font-semibold text-brand underline" target="_blank" rel="noopener">Ouvrir la pièce</a>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @endif
            </x-av.card>

            <x-av.card title="Sinistralité du véhicule">
                <p class="mb-3 text-caption text-ink-700">{{ count($claims) }} sinistre(s) sur les 24 derniers mois.</p>
                <ul class="flex flex-col gap-2">
                    @foreach ($claims as $claim)
                        <li class="flex items-center justify-between gap-3">
                            @if ($claim['current'])
                                <span class="font-semibold text-ink tabular">{{ $claim['number'] }} · {{ $claim['date'] }}</span>
                            @else
                                <a href="{{ $claim['url'] }}" class="font-semibold text-brand underline tabular">{{ $claim['number'] }} · {{ $claim['date'] }}</a>
                            @endif
                            <x-av.badge :status="$claim['status']" />
                        </li>
                    @endforeach
                </ul>
            </x-av.card>
        </div>
    </div>
</x-filament-panels::page>
