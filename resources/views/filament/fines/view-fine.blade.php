{{-- Fiche d'une amende (avenant « Évolutions du parc », lot E6, scénario 4) : l'avis à gauche avec « Qui conduisait ? » ;
     la suite et l'échéance à droite. Actions dans l'en-tête de page, selon FinePolicy. Aucun calcul ici : recherche
     par FineLookup, dates et montants préparés par la page. Refacturation absente (Q135). --}}
@php
    /** @var \App\Filament\Resources\Fines\Pages\ViewFine $this */
    $fine = $this->fine();
    $driving = $this->driving();
    $candidates = $this->candidates();
    $due = $this->due();
    $timeline = $this->vehicleTimeline();
@endphp

<x-filament-panels::page>
    {{-- Lot C1 : frise d'étapes préparée par le domaine (page::progress). --}}
    <x-av.card>
        <x-av.steps :progress="$this->progress()" label="Étapes de l’amende" />
    </x-av.card>

    <div class="grid items-start gap-5 xl:grid-cols-3">
        <div class="flex flex-col gap-5 xl:col-span-2">
            <x-av.card title="Avis de contravention">
                <dl class="grid gap-4 text-body md:grid-cols-3">
                    @foreach ([
                        'N° de l’avis' => $fine->notice_number,
                        'Autorité' => $fine->authority,
                        'Immatriculation' => $fine->vehicle->label(),
                        'Date et heure' => \App\Support\Ui\Format::dateTime($fine->offence_at),
                        'Infraction' => $fine->nature,
                        'Lieu' => $fine->location ?? '—',
                        'Montant' => \App\Support\Ui\Format::money($fine->amount),
                        'À payer avant le' => \App\Support\Ui\Format::date($fine->due_on),
                    ] as $label => $value)
                        <div class="flex flex-col gap-1">
                            <dt class="text-label text-ink-700">{{ $label }}</dt>
                            <dd class="font-semibold text-ink tabular">{{ $value }}</dd>
                        </div>
                    @endforeach
                    <div class="flex flex-col gap-1">
                        <dt class="text-label text-ink-700">Avis scanné</dt>
                        <dd>
                            @if ($url = $this->fileUrl())
                                <a href="{{ $url }}" class="font-semibold text-brand underline" target="_blank" rel="noopener">Ouvrir l’avis</a>
                            @else
                                <span class="text-muted">Non joint</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </x-av.card>

            <x-av.card :title="'Qui conduisait le '.\App\Support\Ui\Format::date($fine->offence_at).' à '.$fine->offence_at->timezone(config('app.timezone'))->format('H:i').' ?'">
                {{-- Lot C4 : frise du véhicule autour de l'infraction, positions préparées par la page (FineVehicleTimeline).
                     Le dessin est doublé par la liste en dessous, lue par les lecteurs d'écran. --}}
                <section aria-labelledby="fine-timeline" class="mb-5">
                    <div class="mb-2 flex flex-wrap items-baseline justify-between gap-2">
                        <h3 id="fine-timeline" class="text-label font-semibold text-ink">{{ $fine->vehicle->label() }} · le véhicule autour de l’infraction</h3>
                        <span class="text-caption text-ink-700 tabular">{{ $timeline['period'] }}</span>
                    </div>
                    <div aria-hidden="true">
                        <div class="relative h-4 text-caption text-muted tabular">
                            @foreach ($timeline['ticks'] as $tick)
                                @if ($tick['major'])
                                    <span class="absolute top-0 -translate-x-1/2" style="left: {{ $tick['left'] }}%">{{ $tick['label'] }}</span>
                                @endif
                            @endforeach
                        </div>
                        <div class="relative mt-1 h-11 rounded-md bg-bg">
                            @foreach ($timeline['blocks'] as $block)
                                <span @class([
                                    $block['class'],
                                    'absolute top-1.5 flex h-8 items-center overflow-hidden whitespace-nowrap rounded-md px-2 text-caption font-semibold',
                                    'ring-2 ring-lagon ring-offset-2' => $block['hit'],
                                ]) style="left: {{ $block['left'] }}%; width: {{ $block['width'] }}%">{{ $block['glyph'] }} {{ $block['label'] }}</span>
                            @endforeach
                            <span class="absolute -top-2 -bottom-2 w-0.5 bg-danger" style="left: {{ $timeline['offence']['left'] }}%"></span>
                        </div>
                        <div class="relative h-7">
                            <span class="absolute top-2 -translate-x-1/2 whitespace-nowrap rounded-pill bg-danger px-2 text-caption font-semibold text-white tabular"
                                  style="left: {{ $timeline['offence']['left'] }}%">{{ $timeline['offence']['label'] }}</span>
                        </div>
                    </div>
                    @if ($timeline['blocks'] === [])
                        <p class="text-caption text-ink-700">Aucun contrat, aucune réparation ni aucun transfert du véhicule sur ces jours.</p>
                    @else
                        <ol class="flex flex-col gap-1 text-caption text-ink-700">
                            @foreach ($timeline['blocks'] as $block)
                                <li class="flex flex-wrap items-center gap-x-2">
                                    <span aria-hidden="true">{{ $block['glyph'] }}</span>
                                    @if ($block['url'] !== null)
                                        <a href="{{ $block['url'] }}" class="font-semibold text-brand underline tabular">{{ $block['label'] }}</a>
                                    @else
                                        <span class="font-semibold text-ink">{{ $block['label'] }}</span>
                                    @endif
                                    <span class="tabular">{{ $block['period'] }}</span>
                                    @if ($block['hit'])
                                        <span class="font-semibold text-lagon-700">✓ en cours au moment de l’infraction</span>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </section>

                <div class="mb-4"><x-av.badge :status="$fine->match_state" /></div>

                @if ($fine->contract !== null && $driving !== null)
                    <dl class="grid gap-4 text-body md:grid-cols-2">
                        <div class="flex flex-col gap-1">
                            <dt class="text-label text-ink-700">Contrat</dt>
                            <dd class="font-semibold tabular">
                                <a href="{{ $this->contractUrl($fine->contract) }}" class="text-brand underline">{{ $fine->contract->number }}</a>
                                <span class="block text-caption font-normal text-ink-700">{{ $this->contractPeriod($fine->contract) }}</span>
                            </dd>
                        </div>
                        <div class="flex flex-col gap-1">
                            <dt class="text-label text-ink-700">Client</dt>
                            <dd class="font-semibold text-ink">{{ $driving['customer'] }}</dd>
                        </div>
                        <div class="flex flex-col gap-1">
                            <dt class="text-label text-ink-700">Agence de départ</dt>
                            <dd class="font-semibold text-ink">{{ $fine->contract->agency->name ?? '—' }}</dd>
                        </div>
                        @foreach ($driving['drivers'] as $driver)
                            <div class="flex flex-col gap-1">
                                <dt class="text-label text-ink-700">{{ $driver['role'] }}</dt>
                                <dd class="font-semibold text-ink">{{ $driver['name'] }}
                                    <span class="block text-caption font-normal text-ink-700">{{ $driver['license'] }}</span>
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                @elseif ($candidates !== [])
                    <p class="mb-3 text-body text-ink-700">L’infraction tombe près d’un départ ou d’un retour : vérifiez l’heure sur l’état des lieux, puis « Rattacher le contrat ».</p>
                    <ul class="flex flex-col gap-2">
                        @foreach ($candidates as $candidate)
                            <li class="flex flex-wrap items-center justify-between gap-2">
                                <a href="{{ $this->contractUrl($candidate) }}" class="font-semibold text-brand underline tabular">{{ $candidate->number }}</a>
                                <span class="text-caption text-ink-700 tabular">{{ $this->contractPeriod($candidate) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="text-body text-ink-700">
                        Aucun contrat en cours au moment de l’infraction : l’amende reste à la charge d’Aviator,
                        rattachée à l’agence qui détenait le véhicule ({{ $fine->agency->name ?? '—' }}).
                    </p>
                @endif
            </x-av.card>
        </div>

        <div class="flex flex-col gap-5">
            <x-av.card title="Suite">
                @if ($due !== null)
                    <x-av.alert :tone="$due['late'] ? 'danger' : ($due['soon'] ? 'warning' : 'info')" class="mb-4">{{ $due['text'] }}</x-av.alert>
                @endif
                <dl class="flex flex-col gap-3 text-body">
                    <div class="flex flex-col gap-1">
                        <dt class="text-label text-ink-700">État</dt>
                        <dd><x-av.badge :status="$fine->status" /></dd>
                    </div>
                    @if ($fine->decided_at !== null)
                        <div class="flex flex-col gap-1">
                            <dt class="text-label text-ink-700">Décidé</dt>
                            <dd class="text-ink tabular">{{ \App\Support\Ui\Format::dateTime($fine->decided_at) }} · {{ $fine->decider->name ?? '—' }}</dd>
                        </div>
                    @endif
                    @if ($fine->decision_note !== null)
                        <div class="flex flex-col gap-1">
                            <dt class="text-label text-ink-700">Précision</dt>
                            <dd class="whitespace-pre-line text-ink">{{ $fine->decision_note }}</dd>
                        </div>
                    @endif
                    @if ($fine->paid_on !== null)
                        <div class="flex flex-col gap-1">
                            <dt class="text-label text-ink-700">Payée le</dt>
                            <dd class="text-ink tabular">{{ \App\Support\Ui\Format::date($fine->paid_on) }}</dd>
                        </div>
                    @endif
                </dl>
                <p class="mt-4 text-caption text-ink-700">
                    Refacturation au client : non disponible tant que la clause du contrat (conseil juridique) et son traitement
                    fiscal (cabinet) ne sont pas validés. Désignation du conducteur : décision enregistrée, document à venir.
                </p>
            </x-av.card>
        </div>
    </div>
</x-filament-panels::page>
