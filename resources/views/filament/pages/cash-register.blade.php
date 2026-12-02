{{-- Caisse du jour (BO-Caisse, docs/ui/ecrans/14) : tuiles par mode, encaissements du jour, mouvements de cautions
     (hors chiffre d'affaires, F-07), clôture des espèces (E-09). Ouverture et clôture : actions de l'en-tête. --}}
@php
    /** @var \App\Filament\Pages\CashRegisterPage $this */
    $board = $this->board();
    $session = $board->session();
    $payments = $board->payments();
    $tiles = $board->byMethod($payments);
    $total = collect($payments)->reduce(fn ($sum, $p) => $sum->plus($p['amount']), \App\Support\Money\Money::zero());
    $deposits = $board->depositMovements();
@endphp

<x-filament-panels::page>
    <div class="flex flex-col gap-4">
        @if ($this->agencyPills() !== [])
            <div role="tablist" aria-label="Agence" class="flex flex-wrap gap-2">
                @foreach ($this->agencyPills() as $pill)
                    <a href="{{ static::getUrl(['agency' => $pill['id'], 'date' => $this->day()->format('Y-m-d')]) }}" role="tab"
                       aria-selected="{{ $this->agency === $pill['id'] ? 'true' : 'false' }}"
                       @class([
                           'inline-flex h-9 items-center gap-2 rounded-pill px-4 text-label font-semibold',
                           'bg-marine text-white' => $this->agency === $pill['id'],
                           'border border-line-strong bg-surface text-ink hover:bg-bg' => $this->agency !== $pill['id'],
                       ])>
                        <span class="{{ $pill['dot'] }} size-2 rounded-pill" aria-hidden="true"></span>{{ $pill['name'] }}
                    </a>
                @endforeach
            </div>
        @endif

        <div>
            @if ($session === null)
                <x-av.badge tone="neutral" glyph="○" label="Caisse non ouverte" />
            @elseif ($session->isOpen())
                <x-av.badge tone="success" glyph="●" label="Ouverte" />
            @else
                <x-av.badge tone="neutral" glyph="▣" :label="'Clôturée à '.\App\Support\Ui\Format::time($session->closed_at)" />
            @endif
        </div>

        <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-5">
            @foreach ($tiles as $tile)
                <x-av.kpi-tile :label="$tile['method']" :value="\App\Support\Ui\Format::money($tile['total'])"
                    :note="$tile['count'].' encaissement'.($tile['count'] > 1 ? 's' : '')" />
            @endforeach
            <x-av.kpi-tile label="Total encaissé" :value="\App\Support\Ui\Format::money($total)" note="hors cautions" />
        </div>

        <div class="grid gap-4 xl:grid-cols-3">
            <div class="flex flex-col gap-4 xl:col-span-2">
                <x-av.card title="Encaissements du jour" flush>
                    <x-slot:aside>
                        {{ count($payments) }} opération{{ count($payments) > 1 ? 's' : '' }}
                        @if ($this->paymentsUrl())
                            · <a href="{{ $this->paymentsUrl() }}" class="font-semibold text-lagon-700 hover:underline">tous les encaissements</a>
                        @endif
                    </x-slot:aside>
                    @if ($payments === [])
                        <x-av.state kind="empty" title="Aucun encaissement ce jour" />
                    @else
                        <table class="w-full text-body">
                            <caption class="sr-only">Encaissements du jour</caption>
                            <thead class="bg-bg text-caption font-semibold text-ink-700">
                                <tr>
                                    <th scope="col" class="px-5 py-2.5 text-start">Heure</th>
                                    <th scope="col" class="px-5 py-2.5 text-start">Client</th>
                                    <th scope="col" class="px-5 py-2.5 text-start">Document</th>
                                    <th scope="col" class="px-5 py-2.5 text-start max-md:hidden">Mode</th>
                                    <th scope="col" class="px-5 py-2.5 text-end">Montant</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($payments as $payment)
                                    <tr class="border-t border-line">
                                        <td class="px-5 py-3 tabular">{{ $payment['time'] }}</td>
                                        <td class="px-5 py-3">{{ $payment['customer'] }}</td>
                                        <td class="px-5 py-3 tabular">
                                            @if ($payment['url'])
                                                <a href="{{ $payment['url'] }}" class="font-semibold text-lagon-700 hover:underline">{{ $payment['document'] }}</a>
                                            @else
                                                {{ $payment['document'] }}
                                            @endif
                                        </td>
                                        <td class="px-5 py-3 max-md:hidden">{{ $payment['method'] }}</td>
                                        <td class="px-5 py-3 text-end font-semibold tabular">{{ \App\Support\Ui\Format::money($payment['amount']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </x-av.card>

                <x-av.card title="Mouvements de cautions" flush>
                    <x-slot:aside>suivis à part, hors chiffre d’affaires (F-07)</x-slot:aside>
                    @if ($deposits === [])
                        <x-av.state kind="empty" title="Aucun mouvement de caution ce jour" />
                    @else
                        <table class="w-full text-body">
                            <caption class="sr-only">Mouvements de cautions du jour</caption>
                            <tbody>
                                @foreach ($deposits as $row)
                                    <tr class="border-t border-line first:border-0">
                                        <td class="px-5 py-3 tabular">{{ $row['time'] }}</td>
                                        <td class="px-5 py-3">{{ $row['customer'] }}</td>
                                        <td class="px-5 py-3"><a href="{{ $row['url'] }}" class="font-semibold text-lagon-700 hover:underline">{{ $row['label'] }}</a></td>
                                        <td class="px-5 py-3 max-md:hidden">{{ $row['method'] }}</td>
                                        <td @class(['px-5 py-3 text-end font-semibold tabular', 'text-ink' => $row['in'], 'text-danger-700' => ! $row['in']])>{{ $row['amount'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </x-av.card>
            </div>

            <x-av.card title="Clôture de la caisse espèces">
                @if ($session === null)
                    <x-av.state kind="empty" title="Caisse non ouverte">
                        {{ $this->isToday() ? 'Ouvrez la caisse du jour pour enregistrer les espèces.' : 'Aucune caisse ce jour.' }}
                    </x-av.state>
                @else
                    @php($cash = $board->cash($session))
                    <dl class="flex flex-col text-body">
                        @foreach ([
                            ['Fonds de caisse à l’ouverture', $cash['opening'], ''],
                            ['Encaissements en espèces', $cash['paymentsIn'], '+'],
                            ['Remboursements en espèces', $cash['refundsOut'], "\u{2212}"],
                            ['Cautions en espèces reçues', $cash['depositsIn'], '+'],
                            ['Cautions en espèces restituées', $cash['depositsOut'], "\u{2212}"],
                        ] as [$label, $amount, $sign])
                            <div class="flex justify-between gap-3 border-b border-line-soft py-2">
                                <dt class="text-muted">{{ $label }}</dt>
                                <dd class="tabular">{{ $sign }}{{ \App\Support\Ui\Format::money($amount) }}</dd>
                            </div>
                        @endforeach
                        <div class="flex justify-between gap-3 py-2">
                            <dt class="font-semibold text-ink">Espèces attendues</dt>
                            <dd class="font-semibold text-marine tabular">{{ \App\Support\Ui\Format::money($cash['expected']) }}</dd>
                        </div>
                    </dl>
                    @if ($session->isOpen())
                        <p class="mt-2 text-caption text-muted">Clôture par « Clôturer la caisse du jour » en haut de la page : saisissez les espèces comptées ; un écart exige un motif. Les chèques et paiements par carte sont remis en banque séparément.</p>
                    @else
                        <x-av.state kind="locked" title="Caisse clôturée" class="mt-3">
                            Espèces comptées {{ \App\Support\Ui\Format::money($session->counted_amount) }} · écart {{ \App\Support\Ui\Format::money($session->difference_amount) }}{{ $session->difference_reason ? ' · '.$session->difference_reason : '' }}.
                        </x-av.state>
                    @endif
                @endif
            </x-av.card>
        </div>
    </div>
</x-filament-panels::page>
