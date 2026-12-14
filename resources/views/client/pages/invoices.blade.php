{{-- C-Factures (docs/ui/ecrans/18-espace-client.md) : « Factures et cautions », L-16, L-17.
     Données de MyBilling, limitées à la fiche du compte (RG-19) ; montants et statuts lus
     dans les documents, jamais calculés ici. --}}
@php($f = \App\Support\Ui\Format::class)
<x-client.layout :title="__('Factures et cautions')">
    <section class="flex flex-col gap-3.5 px-4 py-4">
        <h1 class="font-display text-title-1 font-extrabold text-marine">{{ __('Factures et cautions') }}</h1>

        <h2 class="mt-1 text-title-3 font-bold text-ink">{{ __('Mes cautions') }}</h2>
        @forelse ($overview->deposits as $deposit)
            <article id="caution-{{ $deposit->publicId }}" class="flex scroll-mt-4 flex-col gap-3 rounded-xl border border-line bg-surface p-3.5">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex min-w-0 flex-col gap-0.5">
                        <strong class="font-display text-title-1 font-extrabold text-marine tabular-nums">{{ $f::money($deposit->amount) }}</strong>
                        <span class="text-label text-muted">{{ implode(' · ', array_filter([$deposit->method, $deposit->contractNumber, $deposit->vehicle])) }}</span>
                    </div>
                    <x-av.badge :status="$deposit->status" />
                </div>
                <x-av.timeline :items="$deposit->timeline" />
                @foreach ($deposit->retentions as $retention)
                    <div class="flex flex-col gap-1 rounded-md border border-warning-200 bg-warning-50 px-3 py-2 text-label">
                        <strong class="text-ink tabular-nums">{{ __('Retenue de :amount · :date', ['amount' => $f::money($retention['amount']), 'date' => $retention['date']]) }}</strong>
                        <span class="text-ink-700">{{ __('Motif : :reason', ['reason' => $retention['reason']]) }}</span>
                        @if ($retention['hasFile'])
                            <a href="{{ route('client.invoices.retention-file', ['rental' => $deposit->publicId, 'movement' => $retention['id']]) }}"
                               class="font-semibold text-lagon-700 underline underline-offset-2">{{ __('Voir le justificatif') }}</a>
                        @endif
                    </div>
                @endforeach
                <a href="{{ route('client.invoices.deposit-receipt', ['rental' => $deposit->publicId]) }}"
                   class="self-start text-label font-semibold text-lagon-700 underline underline-offset-2">{{ __('Reçu de caution (PDF)') }}</a>
            </article>
        @empty
            <x-av.state kind="empty" :title="__('Aucune caution')" />
        @endforelse
        <p class="text-caption text-muted">{{ __('En cas de retenue, le montant, le motif et le justificatif (photo, facture) s\'affichent ici.') }}</p>

        <h2 class="mt-1 text-title-3 font-bold text-ink">{{ __('Mes factures') }}</h2>
        @forelse ($overview->invoices as $invoice)
            <article class="flex items-center justify-between gap-3 rounded-xl border border-line bg-surface p-3.5">
                <div class="flex min-w-0 flex-col gap-1">
                    <strong class="text-title-3 font-bold text-ink">{{ $invoice->title }}</strong>
                    <span class="text-caption text-muted tabular-nums">{{ $invoice->meta }}</span>
                    <x-av.badge :status="$invoice->status" class="self-start" />
                </div>
                <div class="flex shrink-0 flex-col items-end gap-2">
                    @if ($invoice->amount)
                        <strong class="text-title-3 font-bold text-ink tabular-nums">{{ $f::money($invoice->amount) }}</strong>
                    @else
                        <span aria-hidden="true" class="text-title-3 font-bold text-ink">—</span>
                    @endif
                    @if ($invoice->publicId)
                        <a href="{{ route('client.invoices.pdf', ['invoice' => $invoice->publicId]) }}" aria-label="{{ __('Télécharger la facture :title en PDF', ['title' => $invoice->title]) }}"
                           class="flex h-11 items-center rounded-md border border-line-strong px-3 text-label font-semibold text-lagon-700 hover:bg-bg">{{ __('PDF ↓') }}</a>
                    @endif
                </div>
            </article>
        @empty
            <x-av.state kind="empty" :title="__('Aucune facture')" />
        @endforelse
    </section>
</x-client.layout>
