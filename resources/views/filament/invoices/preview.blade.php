{{-- Aperçu de la facture (BO-Facture-Detail, zone 3) : format A4 réduit. Données de la facture seulement
     (émetteur et client figés à la validation, lignes, taxes enregistrées par taux, timbre) : rien n'est
     recalculé. Brouillon : émetteur et client courants, taxes et numéro attribués à la validation (RG-07). --}}
@php
    /** @var \App\Models\Invoice $record */
    $record = $getRecord();
    $validated = $record->status !== \App\Enums\InvoiceStatus::Draft;
    $issuer = $record->issuer_snapshot ?? [];
    $customer = $record->customer_snapshot ?? [];
    $lines = $record->lines()->with('taxCode')->orderBy('position')->get();
    $rates = $validated ? app(\App\Domain\Billing\Documents\InvoiceDocuments::class)->rates($record) : [];
    $isCreditNote = $record->type === \App\Enums\InvoiceType::CreditNote;
    $quantity = fn (string $value): string => str_replace('.', ',', rtrim(rtrim($value, '0'), '.'));
@endphp
<article aria-label="Aperçu de la facture" class="overflow-hidden rounded-lg border border-line bg-surface shadow-sm">
    <header class="flex items-center justify-between gap-4 bg-marine-900 px-6 py-4">
        <img src="{{ asset('images/aviator/logo-transparent.svg') }}" alt="Aviator Rent Car" class="h-16 w-40 object-cover">
        <div class="text-end">
            <p class="text-title-2 font-bold uppercase text-white">{{ $record->type->label() }}</p>
            <p class="text-label font-semibold text-on-marine tabular">{{ $record->number ?? 'Brouillon' }}</p>
        </div>
    </header>

    <div class="flex flex-col gap-5 p-6 text-body">
        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <p class="text-caption font-semibold tracking-[0.08em] text-muted uppercase">Émetteur</p>
                @if ($issuer !== [])
                    <p class="font-semibold text-ink">{{ $issuer['trade_name'] ?? $issuer['legal_name'] ?? '' }}</p>
                    <p class="text-ink-700">{{ $issuer['legal_name'] ?? '' }}@if (! empty($issuer['tax_id'])) · MF {{ $issuer['tax_id'] }}@endif</p>
                    <p class="text-ink-700">{{ collect([$issuer['address'] ?? null, $issuer['city'] ?? null])->filter()->implode(', ') }}</p>
                @else
                    <p class="text-muted">Figé à la validation.</p>
                @endif
            </div>
            <div>
                <p class="text-caption font-semibold tracking-[0.08em] text-muted uppercase">Client</p>
                <p class="font-semibold text-ink">{{ $customer['name'] ?? $record->customer->displayName() }}</p>
                @if (! empty($customer['tax_id']))
                    <p class="text-ink-700">MF {{ $customer['tax_id'] }}</p>
                @endif
                <p class="text-ink-700">{{ collect([$customer['address'] ?? null, $customer['city'] ?? null])->filter()->implode(', ') }}</p>
            </div>
        </div>

        <p class="flex flex-wrap gap-x-6 gap-y-1 text-ink-700">
            <span>Date : <strong class="text-ink tabular">{{ \App\Support\Ui\Format::date($record->validated_at) }}</strong></span>
            @if ($record->contract !== null)
                <span>Contrat : <strong class="text-ink tabular">{{ $record->contract->number }}</strong></span>
            @endif
            @if ($record->period_start !== null)
                <span>Période : <strong class="text-ink tabular">{{ \App\Support\Ui\Format::date($record->period_start) }} → {{ \App\Support\Ui\Format::date($record->period_end) }}</strong></span>
            @endif
            @if ($isCreditNote && $record->creditedInvoice !== null)
                <span>Facture d'origine : <strong class="text-ink tabular">{{ $record->creditedInvoice->number }}</strong></span>
            @endif
        </p>

        <table class="w-full text-body">
            <caption class="sr-only">Lignes de la facture</caption>
            <thead class="bg-bg text-caption font-semibold text-ink-700">
                <tr>
                    <th scope="col" class="px-3 py-2 text-start">Désignation</th>
                    <th scope="col" class="px-3 py-2 text-end">Qté</th>
                    <th scope="col" class="px-3 py-2 text-end">P.U. HT</th>
                    <th scope="col" class="px-3 py-2 text-end">Total HT</th>
                </tr>
            </thead>
            <tbody class="tabular">
                @forelse ($lines as $line)
                    <tr class="border-t border-line-soft">
                        <td class="px-3 py-2">
                            {{ $line->label }}
                            @if ($line->tax_code_id === null)
                                <x-av.badge tone="warning" glyph="▲" label="code fiscal à choisir" class="ms-1" />
                            @endif
                        </td>
                        <td class="px-3 py-2 text-end">{{ $quantity($line->quantity) }}</td>
                        <td class="px-3 py-2 text-end">{{ \App\Support\Ui\Format::money($line->unit_amount_excl_tax) }}</td>
                        <td class="px-3 py-2 text-end">{{ \App\Support\Ui\Format::money($line->total_excl_tax_amount) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-3 py-3 text-muted">Aucune ligne</td></tr>
                @endforelse
            </tbody>
        </table>

        <dl class="ms-auto flex w-full max-w-sm flex-col tabular">
            <div class="flex justify-between py-1"><dt class="font-semibold">Total HT</dt><dd class="font-semibold">{{ \App\Support\Ui\Format::money($record->total_excl_tax_amount) }}</dd></div>
            @if ($validated)
                @foreach ($rates as $rate)
                    <div class="flex justify-between py-1 text-ink-700"><dt>{{ $rate['label'] }}</dt><dd>{{ \App\Support\Ui\Format::money($rate['tax']) }}</dd></div>
                @endforeach
                <div class="flex justify-between py-1 text-ink-700">
                    <dt>Timbre fiscal</dt>
                    <dd>{{ $record->stamp_exemption_rule_id !== null ? 'Exonéré' : \App\Support\Ui\Format::money($record->stamp_duty_amount) }}</dd>
                </div>
                <div class="flex justify-between border-t border-line py-2 text-title-3 font-bold text-marine">
                    <dt>{{ $isCreditNote ? 'Total de l’avoir' : 'Net à payer' }}</dt>
                    <dd>{{ \App\Support\Ui\Format::money($record->total_due_amount) }}</dd>
                </div>
            @else
                <div class="py-1 text-caption text-muted">Total HT provisoire : la TVA, le timbre et le numéro sont attribués à la validation.</div>
            @endif
        </dl>

        @if (! empty($issuer['legal_mentions']))
            <p class="border-t border-line pt-3 text-caption text-muted">{!! nl2br(e($issuer['legal_mentions'])) !!}</p>
        @endif
    </div>
</article>
