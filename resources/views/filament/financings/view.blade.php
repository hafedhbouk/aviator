{{-- Points de rupture : md et xl seulement (tokens en px ; sm et lg, en rem, passeraient devant : C35).
     Fiche d'un financement (BO-Leasing) : tuiles, conditions, fin du leasing (B-13, B-14), frise des loyers.
     Montants : ceux enregistrés par le domaine (échéancier B-12) ; la décision de fin passe par l'action
     « settle » (SettleFinancing) et le pointage par l'échéancier (MarkInstallmentPaid). --}}
@php
    /** @var \App\Models\VehicleFinancing $record */
    $record = $getRecord()->loadMissing(['vehicle.agency', 'supplier']);
    $board = new \App\Filament\Resources\VehicleFinancings\FinancingBoard($record);
    $money = fn (?\App\Support\Money\Money $amount): string => $amount === null ? '—' : \App\Support\Ui\Format::money($amount);
    $date = fn ($value): string => \App\Support\Ui\Format::date($value);
    $leasing = $board->isLeasing();
    $next = $board->nextDue();
    $days = $board->daysToEnd();
@endphp
<div class="flex flex-col gap-5">
    <div @class(['grid gap-4 md:grid-cols-2', 'xl:grid-cols-5' => $leasing, 'xl:grid-cols-4' => ! $leasing])>
        @if ($leasing)
            <x-av.kpi-tile label="Apport initial" :value="$money($record->initial_payment_amount)" note="premier loyer majoré" />
        @else
            <x-av.kpi-tile label="Capital emprunté" :value="$money($record->principal_amount)" :note="$record->interest_rate === null ? null : 'taux '.str_replace('.', ',', $record->interest_rate).' %'" />
        @endif
        <x-av.kpi-tile :label="$leasing ? 'Loyers payés' : 'Échéances payées'" :value="$money($board->paidExclTax())" :note="$board->paidCount().' sur '.$board->count().' (HT)'" />
        <x-av.kpi-tile :label="$leasing ? 'Loyers restants' : 'Échéances restantes'" :value="$money($board->remainingExclTax())" :note="($board->count() - $board->paidCount()).' à payer (HT)'" />
        @if ($leasing)
            <x-av.kpi-tile label="Valeur résiduelle" :value="$money($record->residual_value_amount)" note="prix de l'option d'achat" />
        @endif
        <x-av.kpi-tile label="Coût total engagé" :value="$money($board->committedExclTax())" :note="($leasing ? 'apport + ' : '').$board->count().' échéances HT'" />
    </div>

    <div @class(['grid items-start gap-5', 'xl:grid-cols-2' => $leasing && $record->isOpen()])>
        <x-av.card title="Conditions du contrat" aside="B-11">
            <dl class="flex flex-col text-body">
                @foreach (array_filter([
                    'Type' => $record->type->label(),
                    ($leasing ? 'Société de leasing' : 'Banque') => $record->supplier->name ?? '—',
                    'Référence' => $record->reference,
                    'Début' => $date($record->starts_on),
                    'Fin' => $date($record->ends_on),
                    'Durée' => $board->months().' mois',
                    'Première échéance' => $date($record->first_due_on),
                    'Mensualité' => $money($record->monthly_amount_excl_tax).' HT · '.$money($record->monthly_amount_incl_tax).' TTC',
                    'Valeur résiduelle' => $leasing ? $money($record->residual_value_amount) : null,
                    'Option d’achat' => $leasing ? ($record->purchase_option_on === null ? 'Non précisée' : 'À lever avant le '.$date($record->purchase_option_on)) : null,
                    'Issue' => $record->outcome === null ? 'En cours' : $record->outcome->label().' le '.$date($record->outcome_on),
                ], fn ($value) => $value !== null) as $label => $value)
                    <div class="flex justify-between gap-4 border-t border-line-soft py-2 first:border-t-0">
                        <dt class="text-ink-700">{{ $label }}</dt>
                        <dd class="text-end font-semibold text-ink tabular">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-av.card>

        @if ($leasing && $record->isOpen())
            <section aria-labelledby="leasing-end" class="overflow-hidden rounded-lg border border-info-200 bg-surface">
                <header class="bg-lagon-50 px-5 py-4">
                    <h2 id="leasing-end" class="text-title-3 font-semibold text-lagon-700">
                        <span aria-hidden="true">◆</span> Fin du leasing le {{ $date($record->ends_on) }} ·
                        {{ $days >= 0 ? 'dans '.$days.' jour'.($days > 1 ? 's' : '') : 'dépassée de '.abs($days).' jour'.(abs($days) > 1 ? 's' : '') }}
                    </h2>
                    <p class="text-label text-lagon-700">Décision à enregistrer à l'échéance (B-13, B-14) ; elle est journalisée.</p>
                </header>
                <div class="flex flex-col gap-3 px-5 py-4">
                    @foreach ([
                        \App\Enums\FinancingOutcome::OptionExercised->value => ['Lever l’option d’achat', 'Le véhicule devient propriété d’Aviator pour '.$money($record->residual_value_amount).'. Il reste dans le parc.'],
                        \App\Enums\FinancingOutcome::Returned->value => ['Restituer le véhicule', 'Le véhicule sort du parc à la date de restitution (définitif). Il ne pourra plus être réservé.'],
                    ] as $outcome => [$title, $text])
                        <button type="button" wire:click="mountAction('settle', @js(['outcome' => $outcome]))"
                            class="flex min-h-11 flex-col items-start gap-1 rounded-md border border-line-strong bg-surface px-4 py-3 text-start hover:border-lagon hover:bg-row-selected focus-visible:outline-2 focus-visible:outline-lagon">
                            <span class="text-body font-semibold text-ink">{{ $title }}</span>
                            <span class="text-label text-ink-700">{{ $text }}</span>
                        </button>
                    @endforeach
                </div>
            </section>
        @endif
    </div>

    @if ($board->count() > 0)
        <x-av.card :title="$leasing ? 'Loyers (B-12)' : 'Échéances (B-12)'"
            :aside="$board->paidCount().' payé'.($board->paidCount() > 1 ? 's' : '').' sur '.$board->count().($next !== null ? ' · prochaine échéance le '.$date($next->due_date) : '')">
            @if ($next === null)
                <x-av.alert tone="success" class="mb-3">Échéancier entièrement payé.</x-av.alert>
            @endif
            <ol aria-label="Frise des échéances" class="grid grid-cols-6 gap-1 md:grid-cols-12 xl:grid-cols-18">
                @foreach ($board->installments as $installment)
                    <li @class([
                        'flex h-7 items-center justify-center rounded-sm text-caption font-semibold tabular',
                        'bg-lagon text-white' => $installment->paid_on !== null,
                        'border border-line-strong bg-surface text-muted' => $installment->paid_on === null,
                    ]) title="{{ $installment->sequence }} · {{ $date($installment->due_date) }}">
                        {{ $installment->sequence }}<span class="sr-only"> : {{ $installment->paid_on !== null ? 'payée' : 'à payer' }}</span>
                    </li>
                @endforeach
            </ol>
            <p class="mt-2 flex gap-4 text-caption text-muted">
                <span><span aria-hidden="true" class="inline-block size-3 rounded-sm bg-lagon align-middle"></span> ● Payé</span>
                <span><span aria-hidden="true" class="inline-block size-3 rounded-sm border border-line-strong align-middle"></span> ○ À payer</span>
            </p>
        </x-av.card>
    @endif
</div>
