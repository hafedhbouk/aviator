{{-- Onglet « Clients et risques » (I-18 à I-22, D83), sans maquette dédiée : gabarit des autres onglets
     (fiche UI 17) : tuiles, meilleurs clients (nom seul, jamais de coordonnées ; export nominatif
     réservé au super admin, journalisé), impayés par ancienneté et par agence, cautions et sinistres,
     retards et échéances. --}}
@use('App\Support\Ui\Format')
@use('App\Support\Ui\StatisticsView')
@php
    $unpaid = $data['unpaid'];
    $risks = $data['risks'];
    $due = $data['due'];
@endphp

@include('filament.pages.statistics.tiles', ['tiles' => StatisticsView::customersTiles($data), 'compare' => $compare])

<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-2">
    <section aria-labelledby="top-title" class="av-card min-w-0 overflow-hidden rounded-lg border border-line bg-surface">
        <header class="flex flex-wrap items-baseline justify-between gap-2 px-5 py-4">
            <h2 id="top-title" class="text-title-3 font-semibold text-ink">Meilleurs clients · {{ $period->shortLabel() }} (I-19)</h2>
            <span class="text-caption text-muted">CA HT net des avoirs</span>
        </header>
        <table class="w-full text-body">
            <thead>
                <tr class="bg-bg text-left text-label font-semibold whitespace-nowrap text-ink-700">
                    <th scope="col" class="w-12 px-5 py-2.5">Rang</th>
                    <th scope="col" class="px-3 py-2.5">Client</th>
                    <th scope="col" class="px-3 py-2.5 text-right">Locations</th>
                    <th scope="col" class="px-5 py-2.5 text-right">CA HT</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($data['top'] as $index => $row)
                    <tr class="border-b border-line">
                        <td class="px-5 py-2.5 text-muted tabular">{{ $index + 1 }}</td>
                        <td class="px-3 py-2.5">
                            <span class="font-semibold text-ink">{{ $row['name'] }}</span>
                            <span class="block text-caption text-muted">{{ $row['type']->label() }}</span>
                        </td>
                        <td class="px-3 py-2.5 text-right tabular">{{ $row['rentals'] }}</td>
                        <td class="px-5 py-2.5 text-right font-semibold whitespace-nowrap tabular">{{ Format::money($row['revenue']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-5 py-4 text-muted">Aucun client facturé sur cette période.</td></tr>
                @endforelse
            </tbody>
        </table>
        <p class="px-5 py-3 text-caption text-muted">Nom seulement, aucune coordonnée · l’export nominatif est réservé au super admin et inscrit au journal (D83).</p>
    </section>

    <section aria-labelledby="unpaid-title" class="av-card flex min-w-0 flex-col gap-4 rounded-lg border border-line bg-surface px-5 py-4">
        <h2 id="unpaid-title" class="text-title-3 font-semibold text-ink">Impayés par ancienneté (I-20)</h2>
        @if ($unpaid['count'] === 0)
            <p class="text-label text-muted">Aucun impayé au jour du calcul.</p>
        @else
            <x-av.chart type="bars" :items="StatisticsView::unpaidBars($unpaid)" label="Impayés par ancienneté" :head="['Ancienneté', 'Factures', 'Reste dû']" />
            <ul class="flex flex-col gap-1 border-t border-line pt-3 text-label" role="list">
                @foreach ($unpaid['agencies'] as $row)
                    <li class="flex justify-between gap-2 tabular">
                        <span class="flex items-center gap-2 text-ink"><span aria-hidden="true" class="{{ \App\Support\Ui\AgencyColor::dotClass($row['agency']->code) }} size-2 rounded-pill"></span>{{ $row['agency']->name }}</span>
                        <span class="text-ink-700">{{ StatisticsView::plural($row['count'], 'facture', 'factures') }} · <span class="font-semibold text-ink">{{ Format::money($row['amount']) }}</span></span>
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($unpaid['legacy']['count'] > 0)
            <p class="flex justify-between gap-2 border-t border-line pt-3 text-label tabular">
                <span class="text-ink">Créances reprises de l’ancien système</span>
                <span class="text-ink-700">{{ StatisticsView::plural($unpaid['legacy']['count'], 'créance', 'créances') }} · <span class="font-semibold text-ink">{{ Format::money($unpaid['legacy']['amount']) }}</span></span>
            </p>
        @endif
    </section>
</div>

<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-2">
    <section aria-labelledby="risks-title" class="av-card min-w-0 rounded-lg border border-line bg-surface px-5 py-4">
        <h2 id="risks-title" class="mb-3 text-title-3 font-semibold text-ink">Cautions et sinistres (I-21)</h2>
        <dl class="grid grid-cols-2 gap-3 text-label">
            <div class="rounded-md bg-bg px-3 py-2.5"><dt class="text-caption text-ink-700">Retenues sur caution</dt><dd class="font-semibold text-ink tabular">{{ $risks['retentions'] }} · {{ Format::money($risks['retained']) }}</dd></div>
            <div class="rounded-md bg-bg px-3 py-2.5"><dt class="text-caption text-ink-700">Sinistres</dt><dd class="font-semibold text-ink tabular">{{ $risks['incidents'] }}</dd></div>
            <div class="rounded-md bg-bg px-3 py-2.5"><dt class="text-caption text-ink-700">Coût estimé · indemnisé</dt><dd class="font-semibold text-ink tabular">{{ Format::money($risks['estimated']) }} · {{ Format::money($risks['indemnified']) }}</dd></div>
            <div class="rounded-md bg-bg px-3 py-2.5"><dt class="text-caption text-ink-700">Part non couverte</dt><dd @class(['font-semibold tabular', 'text-warning-700' => $risks['uncovered']->isPositive(), 'text-ink' => ! $risks['uncovered']->isPositive()])>{{ Format::money($risks['uncovered']) }}</dd></div>
        </dl>
    </section>

    <section aria-labelledby="due-title" class="av-card min-w-0 rounded-lg border border-line bg-surface px-5 py-4">
        <h2 id="due-title" class="mb-3 text-title-3 font-semibold text-ink">Retards et échéances (I-22)</h2>
        <ul class="flex flex-col text-label" role="list">
            @foreach ([
                'Retours en retard' => $due['late_returns'],
                'Assurances qui expirent sous 30 j' => $due['insurance'],
                'Visites techniques sous 30 j' => $due['technical_inspection'],
                'Entretiens en retard' => $due['maintenance_overdue'],
                'Fins de leasing sous 30 j' => $due['leasing_ends'],
            ] as $label => $count)
                <li class="flex justify-between gap-2 border-b border-line-soft py-2 last:border-b-0">
                    <span class="text-ink">{{ $label }}</span>
                    <span @class(['font-semibold tabular', 'text-warning-700' => $count > 0, 'text-muted' => $count === 0])>{{ $count > 0 ? '▲ '.$count : '0' }}</span>
                </li>
            @endforeach
        </ul>
        <p class="mt-2 text-caption text-muted">Au jour du calcul, dans la portée de l’utilisateur.</p>
    </section>
</div>
