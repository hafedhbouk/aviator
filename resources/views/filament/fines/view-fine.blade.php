{{-- Fiche d'une amende (avenant « Évolutions du parc », lot E6, scénario 4) : l'avis à gauche avec « Qui conduisait ? » ;
     la suite et l'échéance à droite. Actions dans l'en-tête de page, selon FinePolicy. Aucun calcul ici : recherche
     par FineLookup, dates et montants préparés par la page. Refacturation absente (Q135). --}}
@php
    /** @var \App\Filament\Resources\Fines\Pages\ViewFine $this */
    $fine = $this->fine();
    $driving = $this->driving();
    $candidates = $this->candidates();
    $due = $this->due();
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
