{{-- Nouvel avoir (BO-Avoir) : lignes à créditer, motif en cartes, aperçu collant. Montants, plafonds,
     taxes et numéro : domaine (CreateCreditNote) ; l'aperçu ne montre que la somme HT saisie (C22). --}}
@php
    $invoice = $this->invoice();
    $lines = $this->lines();
    $total = $this->creditedTotal();
    $blocker = $this->blocker();
@endphp
<x-filament-panels::page>
    <div class="grid items-start gap-5 xl:grid-cols-3">
        <x-av.card title="Lignes de la facture à créditer" aside="Avoir total : choisissez « Totalité » sur toutes les lignes" class="xl:col-span-2" flush>
            <div class="overflow-x-auto">
                <table class="w-full text-body">
                    <caption class="sr-only">Lignes de la facture {{ $invoice->number }}</caption>
                    <thead class="bg-bg text-caption font-semibold text-ink-700">
                        <tr>
                            <th scope="col" class="px-5 py-2 text-start">Désignation</th>
                            <th scope="col" class="hidden px-3 py-2 text-end md:table-cell">Facturé HT</th>
                            <th scope="col" class="px-5 py-2 text-start">Montant crédité HT</th>
                        </tr>
                    </thead>
                    <tbody class="tabular">
                        @foreach ($lines as $line)
                            @php
                                $remaining = $this->remaining($line);
                                $mode = $modes[$line->id] ?? 'none';
                            @endphp
                            <tr wire:key="line-{{ $line->id }}" @class(['border-t border-line-soft', 'bg-row-selected' => $mode !== 'none'])>
                                <td class="px-5 py-3 text-ink">
                                    {{ $line->label }}
                                    <span class="block text-caption text-muted md:hidden">Facturé HT : {{ \App\Support\Ui\Format::money($line->total_excl_tax_amount) }}</span>
                                    @if (! $remaining->equals($line->total_excl_tax_amount))
                                        <span class="block text-caption text-muted">Reste à créditer : {{ \App\Support\Ui\Format::money($remaining) }}</span>
                                    @endif
                                </td>
                                <td class="hidden px-3 py-3 text-end whitespace-nowrap md:table-cell">{{ \App\Support\Ui\Format::money($line->total_excl_tax_amount) }}</td>
                                <td class="px-5 py-3">
                                    @if (! $remaining->isPositive())
                                        <span class="text-muted">déjà créditée</span>
                                    @else
                                        <fieldset class="flex flex-wrap items-center gap-2">
                                            <legend class="sr-only">Crédit de la ligne « {{ $line->label }} »</legend>
                                            @foreach (['full' => 'Totalité · '.\App\Support\Ui\Format::money($remaining), 'partial' => 'Partiel', 'none' => 'Non créditée'] as $value => $label)
                                                <label @class([
                                                    'inline-flex min-h-9 cursor-pointer items-center whitespace-nowrap rounded-md border px-3 text-label font-semibold focus-within:ring-2 focus-within:ring-lagon',
                                                    'border-marine bg-marine text-white' => $mode === $value,
                                                    'border-line-strong bg-surface text-ink' => $mode !== $value,
                                                ])>
                                                    <input type="radio" class="sr-only" name="mode-{{ $line->id }}" value="{{ $value }}" wire:model.live="modes.{{ $line->id }}">
                                                    {{ $label }}
                                                </label>
                                            @endforeach
                                            @if ($mode === 'partial')
                                                <label class="inline-flex items-center gap-2">
                                                    <span class="sr-only">Montant HT crédité, au plus {{ \App\Support\Ui\Format::money($remaining) }}</span>
                                                    <input type="text" inputmode="decimal" wire:model.live.debounce.400ms="partials.{{ $line->id }}"
                                                        placeholder="0,000" class="w-28 rounded-md border border-line-strong px-2 py-1.5 text-end tabular focus:border-lagon focus:ring-lagon">
                                                    <span class="text-caption text-muted">DT HT</span>
                                                </label>
                                            @endif
                                        </fieldset>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="flex flex-col gap-3 border-t border-line px-5 py-4">
                <fieldset>
                    <legend class="text-label font-semibold text-ink">Motif de l'avoir <span aria-hidden="true">*</span></legend>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach (\App\Filament\Resources\Invoices\Pages\CreditInvoice::MOTIVES as $key => $label)
                            <button type="button" wire:click="chooseMotive('{{ $key }}')" aria-pressed="{{ $motive === $key ? 'true' : 'false' }}" @class([
                                'min-h-11 rounded-pill border px-4 text-label font-semibold focus-visible:outline-2 focus-visible:outline-lagon',
                                'border-lagon bg-row-selected text-lagon-700' => $motive === $key,
                                'border-line-strong bg-surface text-ink' => $motive !== $key,
                            ])>{{ $label }}</button>
                        @endforeach
                    </div>
                </fieldset>
                <label class="flex flex-col gap-1">
                    <span class="text-label text-ink-700">Texte du motif (repris sur l'avoir, {{ \App\Domain\Billing\Actions\CreateCreditNote::MIN_REASON_LENGTH }} caractères au moins)</span>
                    <textarea wire:model.live.debounce.400ms="reason" rows="2" maxlength="500"
                        class="rounded-md border border-line-strong px-3 py-2 text-body focus:border-lagon focus:ring-lagon"></textarea>
                </label>
            </div>
        </x-av.card>

        <x-av.card title="Aperçu de l'avoir" class="xl:sticky xl:top-20" flush>
            <dl class="flex flex-col gap-2 px-5 pt-4 text-body tabular">
                <div class="flex justify-between gap-3"><dt class="text-ink-700">Numéro</dt><dd class="font-semibold text-ink">attribué à la validation</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-700">Facture d'origine</dt><dd class="text-end font-semibold text-ink">{{ $invoice->number }} · {{ \App\Support\Ui\Format::money($invoice->total_due_amount) }} TTC</dd></div>
                <div class="flex justify-between gap-3 border-t border-line pt-2"><dt class="text-title-3 font-bold text-ink">Total HT crédité</dt>
                    <dd class="text-title-3 font-bold text-ink">{{ $total === null ? '—' : \App\Support\Ui\Format::money($total->negated()) }}</dd></div>
            </dl>
            <div class="flex flex-col gap-2 px-5 pt-2 pb-4">
                <p class="text-caption text-muted">Taxes et total TTC : calculés à la validation, aux taux figés de la facture d'origine.</p>
                <p class="text-caption text-muted">Un avoir ne peut pas dépasser le montant facturé. La facture {{ $invoice->number }} n'est pas modifiée.</p>
            </div>
            <div class="flex flex-col gap-2 px-5 pb-5">
                {{ $this->validateAction }}
                @if ($blocker !== null)
                    <p class="text-caption text-warning-700" role="status">{{ $blocker }}</p>
                @endif
            </div>
        </x-av.card>
    </div>

</x-filament-panels::page>
