{{-- Fiche de caution (BO-Caution-Detail, docs/ui/ecrans/14) : montants et barre empilée (RG-08), retenue en
     attente (F-05) avec décision du super admin dans l'en-tête de page, état « en attente » pour l'agence,
     restitution du solde, mouvements. Justificatifs : consultables depuis la demande d'approbation. --}}
@php
    /** @var \App\Filament\Resources\Deposits\Pages\ViewDeposit $this */
    $amounts = $this->amounts();
    $received = $amounts['received'];
    $percent = fn (\App\Support\Money\Money $part): float => $received->isZero() ? 0.0
        : (float) \Brick\Math\BigDecimal::of($part->toDecimalString())->multipliedBy(100)->dividedBy($received->toDecimalString(), 2, \Brick\Math\RoundingMode::Down)->toFloat();
    $pending = $this->pendingRetention();
    $canDecide = $pending !== null && (auth()->user()?->can('decide', $pending) ?? false);
@endphp

<x-filament-panels::page>
    <div class="flex flex-col gap-4">
        <x-av.card>
            <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
                @foreach ([
                    ['Reçu', $amounts['received'], 'text-ink'],
                    ['Retenu', $amounts['retained'], 'text-approval-700'],
                    ['Restitué', $amounts['refunded'], 'text-success-700'],
                    ['Reste détenu', $amounts['remaining'], 'text-ink'],
                ] as [$label, $value, $class])
                    <div class="flex flex-col gap-1">
                        <span class="text-label text-ink-700">{{ $label }}</span>
                        <span class="{{ $class }} text-title-2 font-bold tabular">{{ \App\Support\Ui\Format::money($value) }}</span>
                    </div>
                @endforeach
            </div>
            <x-av.progress class="mt-4"
                :segments="[
                    ['value' => $percent($amounts['refunded']), 'class' => 'bg-success'],
                    ['value' => $percent($amounts['retained']), 'class' => 'bg-warning'],
                    ['value' => $percent($amounts['pending']), 'class' => 'bg-approval-200'],
                ]"
                :legend="'● Restitué '.\App\Support\Ui\Format::money($amounts['refunded']).' · ▲ Retenu '.\App\Support\Ui\Format::money($amounts['retained']).' · reste '.\App\Support\Ui\Format::money($amounts['remaining']).' — restitué + retenu ≤ reçu : le serveur recalcule et verrouille la caution à chaque mouvement (RG-08).'" />
        </x-av.card>

        <div class="grid gap-4 xl:grid-cols-3">
            <div class="flex flex-col gap-4 xl:col-span-2">
                @if ($pending !== null)
                    @if ($canDecide)
                        <section class="flex flex-col gap-3 rounded-lg border border-approval-200 bg-surface">
                            <header class="flex flex-wrap items-center justify-between gap-2 rounded-t-lg bg-approval-50 px-5 py-4">
                                <h2 class="text-title-3 font-semibold text-approval-700">◷ Retenue en attente de votre approbation (F-05)</h2>
                                <span class="text-caption text-approval-700">demandée par {{ $pending->requester->name ?? '—' }} le {{ \App\Support\Ui\Format::dateTime($pending->created_at) }}</span>
                            </header>
                            <dl class="grid gap-4 px-5 pb-5 md:grid-cols-3">
                                <div><dt class="text-caption text-muted">Motif</dt><dd class="text-body font-semibold text-ink">{{ $pending->reason }}</dd></div>
                                <div><dt class="text-caption text-muted">Facture de frais liée</dt><dd class="text-body font-semibold text-ink tabular">{{ $pending->payload['invoice_number'] ?? '—' }}</dd></div>
                                <div><dt class="text-caption text-muted">Montant de la retenue</dt><dd class="text-body font-semibold text-ink tabular">{{ \App\Support\Ui\Format::money((string) ($pending->payload['retention_amount'] ?? '0')) }}</dd></div>
                            </dl>
                            <p class="px-5 pb-5 text-caption text-muted">Décision avec « Refuser la retenue » ou « Approuver la retenue » en haut de la page ; le refus exige un motif.</p>
                        </section>
                    @else
                        <x-av.card>
                            <x-av.state kind="pending" title="Retenue en attente">
                                Demande envoyée au super admin le {{ \App\Support\Ui\Format::dateTime($pending->created_at) }} · {{ \App\Support\Ui\Format::money((string) ($pending->payload['retention_amount'] ?? '0')) }}.
                            </x-av.state>
                        </x-av.card>
                    @endif
                @endif

                <x-av.card title="Restitution du solde">
                    @if ($pending !== null)
                        <p class="text-body text-muted">La restitution sera possible après la décision sur la retenue.</p>
                    @elseif ($amounts['remaining']->isPositive())
                        <p class="text-body text-ink">Montant restituable calculé par le serveur : <strong class="tabular">{{ \App\Support\Ui\Format::money($amounts['available']) }}</strong>. Utilisez « Restituer la caution » en haut de la page.</p>
                    @else
                        <p class="text-body text-muted">Caution soldée : rien à restituer.</p>
                    @endif
                </x-av.card>
            </div>

            <x-av.card title="Mouvements">
                <x-av.timeline :items="$this->movements()" />
            </x-av.card>
        </div>
    </div>
</x-filament-panels::page>
