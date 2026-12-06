{{-- Onglet « Charges et leasing » (BO-Stats-Charges, I-01 à I-05, RG-17, Q19) : tuiles, engagements à
     venir par mois (I-03, chaque barre est un bouton qui affiche son détail), charges par nature (I-01),
     coût au kilomètre et entretiens (I-04, I-05), apports initiaux (I-02). --}}
@use('App\Support\Ui\Format')
@use('App\Support\Ui\StatisticsView')
@php
    $ending = $data['leasings_ending'];
@endphp

@include('filament.pages.statistics.tiles', ['tiles' => StatisticsView::chargesTiles($data, $period->shortLabel()), 'compare' => $compare])

<section aria-labelledby="commitments-title" class="av-card min-w-0 rounded-lg border border-line bg-surface px-5 py-4">
    <header class="mb-4 flex flex-wrap items-baseline justify-between gap-3">
        <h2 id="commitments-title" class="text-title-3 font-semibold text-ink">Engagements de leasing et de crédit à venir, par mois (I-03)</h2>
        <span class="text-caption text-muted">HT · survolez ou touchez un mois</span>
    </header>
    <x-av.chart type="columns" :items="StatisticsView::commitmentColumns($data['commitments'])" label="Engagements à venir sur 12 mois"
        :head="['Mois', 'Montant HT', 'Loyers de leasing', 'Mensualités de crédit']"
        :caption="StatisticsView::commitmentsCaption($ending)" />
</section>

<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-2">
    <section aria-labelledby="natures-title" class="av-card min-w-0 rounded-lg border border-line bg-surface px-5 py-4">
        <h2 id="natures-title" class="mb-3 text-title-3 font-semibold text-ink">Charges par nature · {{ $period->shortLabel() }} (I-01)</h2>
        @php($natures = StatisticsView::natureBars($data['natures']))
        @if ($natures === [])
            <p class="text-label text-muted">Aucune charge sur cette période.</p>
        @else
            <x-av.chart type="bars" :items="$natures" label="Charges par nature" :head="['Nature', 'Montant HT']"
                caption="L’apport et le prix d’achat répartis sont une estimation de gestion (Q19), jamais repris dans les exports comptables." />
        @endif
    </section>

    <section aria-labelledby="km-title" class="av-card min-w-0 overflow-hidden rounded-lg border border-line bg-surface">
        <h2 id="km-title" class="px-5 py-4 text-title-3 font-semibold text-ink">Coût au kilomètre et entretiens (I-04, I-05)</h2>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[480px] text-body">
                <thead>
                    <tr class="bg-bg text-left text-label font-semibold whitespace-nowrap text-ink-700">
                        <th scope="col" class="px-5 py-2.5">Catégorie</th>
                        <th scope="col" class="px-3 py-2.5 text-right">Coût / km</th>
                        <th scope="col" class="px-3 py-2.5 text-right">Entretiens</th>
                        <th scope="col" class="px-5 py-2.5 text-right">Intervalle moyen</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($data['categories'] as $row)
                        <tr class="border-b border-line">
                            <td class="px-5 py-2.5 font-semibold text-ink">{{ $row['category'] }}</td>
                            <td class="px-3 py-2.5 text-right whitespace-nowrap tabular">{{ Format::money($row['cost_per_km']) }}</td>
                            <td class="px-3 py-2.5 text-right tabular">
                                {{ $row['maintenances'] }}
                                @if ($row['overdue'] > 0)
                                    <span class="ml-1 text-caption font-semibold text-warning-700">▲ {{ $row['overdue'] }} en retard</span>
                                @endif
                            </td>
                            <td class="px-5 py-2.5 text-right tabular">{{ Format::km($row['average_interval_km']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-5 py-4 text-muted">Aucun véhicule dans ces filtres.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-line px-5 py-3">
            <h3 class="text-label font-semibold text-ink">Apports initiaux (I-02)</h3>
            <p class="mt-1 text-label text-ink-700">
                @if ($data['initial_payments'] === [])
                    Aucun apport enregistré pour ces véhicules.
                @else
                    {{ Format::money($data['initial_paid']) }} versés pour {{ StatisticsView::plural(count($data['initial_payments']), 'véhicule', 'véhicules') }} ;
                    {{ Format::money($data['initial_spread']) }} répartis sur la période (sur la durée du leasing, méthode provisoire en attente de Q19).
                @endif
            </p>
        </div>
    </section>
</div>
