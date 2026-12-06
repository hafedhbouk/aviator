{{-- Onglet « Rentabilité » (BO-Stats-Renta, I-06 à I-10, Q19) : tuiles, classement des véhicules
     (« Trier par » Rentabilité · Marge · Chiffre d'affaires), barres divergentes, point mort, alertes I-10. --}}
@use('App\Support\Ui\Format')
@use('App\Support\Ui\StatisticsView')
@use('App\Support\Ui\VehicleIllustration')
@php
    $ranking = $data['ranking'];
    $bars = StatisticsView::profitabilityBars($ranking);
    $sorts = ['profitability' => 'Rentabilité', 'margin' => 'Marge', 'revenue' => 'Chiffre d’affaires'];
@endphp

@include('filament.pages.statistics.tiles', ['tiles' => StatisticsView::profitabilityTiles($data, $period->shortLabel()), 'compare' => $compare])

<section aria-labelledby="ranking-title" class="av-card min-w-0 overflow-hidden rounded-lg border border-line bg-surface">
    <header class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
        <h2 id="ranking-title" class="text-title-3 font-semibold text-ink">Classement des véhicules · {{ $period->shortLabel() }} (I-08)</h2>
        <div class="flex items-center gap-2">
            <span class="text-caption text-muted">Trier par</span>
            <div role="radiogroup" aria-label="Trier par" class="flex flex-wrap gap-1.5">
                @foreach ($sorts as $key => $label)
                    <button type="button" role="radio" aria-checked="{{ $this->sort === $key ? 'true' : 'false' }}" wire:click="$set('sort', '{{ $key }}')"
                        @class([
                            'h-8 rounded-pill border px-3 text-label font-semibold transition duration-150 ease-out focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-lagon',
                            'border-marine bg-marine text-white' => $this->sort === $key,
                            'border-line-strong bg-surface text-ink hover:bg-bg' => $this->sort !== $key,
                        ])>{{ $label }}</button>
                @endforeach
            </div>
        </div>
    </header>

    @if ($ranking === [])
        <div class="px-5 pb-5">
            <x-av.state kind="no-result" title="Aucun véhicule sur cette période">Changez la période ou les filtres ; si l'agrégat n'est pas encore calculé, utilisez « Recalculer ».</x-av.state>
        </div>
    @else
        {{-- Smartphone : une carte par véhicule (04-tableaux-graphiques §1). --}}
        <ul class="flex flex-col md:hidden" role="list">
            @foreach ($ranking as $index => $row)
                <li class="flex flex-col gap-1.5 border-t border-line px-4 py-3">
                    <div class="flex items-start justify-between gap-3">
                        <span class="flex min-w-0 flex-col">
                            <span class="font-semibold text-ink"><span class="text-muted tabular">{{ $index + 1 }}.</span> {{ $row->vehicle->brand }} {{ $row->vehicle->model }}</span>
                            <span class="text-caption text-muted">{{ $row->vehicle->plate_number }} · {{ $row->vehicle->agency->name ?? '—' }}</span>
                        </span>
                        <span class="flex shrink-0 flex-col items-end">
                            <span @class(['font-semibold whitespace-nowrap tabular', 'text-success-700' => $row->margin->isPositive(), 'text-warning-700' => $row->margin->isNegative()])>{{ StatisticsView::signedMoney($row->margin) }}</span>
                            <span @class(['text-caption font-semibold tabular', 'text-success-700' => $bars[$index]['positive'], 'text-warning-700' => $bars[$index]['negative']])>{{ Format::percent($row->profitability, signed: true) }}</span>
                        </span>
                    </div>
                    <p class="text-caption text-ink-700 tabular">CA {{ Format::money($row->revenue) }} · charges {{ Format::money($row->charges) }} · point mort {{ $row->breakEvenDays !== null ? $row->breakEvenDays.' j/mois' : '—' }}</p>
                    @if ($row->needsReview())
                        <span class="flex flex-wrap gap-1">
                            @if ($row->repairsAboveThreshold)
                                <x-av.badge tone="warning" label="réparations > seuil" glyph="▲" />
                            @endif
                            @if ($row->negativeMargin)
                                <x-av.badge tone="warning" label="marge négative" glyph="▲" />
                            @endif
                        </span>
                    @endif
                </li>
            @endforeach
        </ul>

        <div class="hidden overflow-x-auto md:block">
            <table class="w-full min-w-[880px] text-body">
                <thead>
                    <tr class="bg-bg text-left text-label font-semibold whitespace-nowrap text-ink-700">
                        <th scope="col" class="px-5 py-2.5">Véhicule</th>
                        <th scope="col" class="px-3 py-2.5 text-right">CA HT</th>
                        <th scope="col" class="px-3 py-2.5 text-right">Charges</th>
                        <th scope="col" class="px-3 py-2.5 text-right">Marge</th>
                        <th scope="col" class="px-3 py-2.5">Rentabilité</th>
                        <th scope="col" class="px-3 py-2.5 text-right">Point mort</th>
                        <th scope="col" class="px-5 py-2.5">Alerte (I-10)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($ranking as $index => $row)
                        @php($image = VehicleIllustration::for($row->vehicle))
                        @php($bar = $bars[$index])
                        <tr class="border-b border-line">
                            <td class="px-5 py-2.5">
                                <span class="flex items-center gap-3">
                                    <span class="w-4 text-label text-muted tabular">{{ $index + 1 }}</span>
                                    <x-av.vehicle-image :kind="$image['kind']" :color="$image['color']" :alt="$image['alt']" format="thumb" />
                                    <span class="flex min-w-0 flex-col">
                                        <span class="font-semibold text-ink">{{ $row->vehicle->brand }} {{ $row->vehicle->model }}</span>
                                        <span class="text-caption text-muted">{{ $row->vehicle->plate_number }} · {{ $row->vehicle->agency->name ?? '—' }}</span>
                                    </span>
                                </span>
                            </td>
                            <td class="px-3 py-2.5 text-right whitespace-nowrap tabular">{{ Format::money($row->revenue) }}</td>
                            <td class="px-3 py-2.5 text-right whitespace-nowrap tabular">{{ Format::money($row->charges) }}</td>
                            <td @class(['px-3 py-2.5 text-right font-semibold whitespace-nowrap tabular', 'text-success-700' => $row->margin->isPositive(), 'text-warning-700' => $row->margin->isNegative()])>{{ StatisticsView::signedMoney($row->margin) }}</td>
                            <td class="px-3 py-2.5">
                                <span class="flex items-center gap-3">
                                    <svg class="h-3.5 w-32 shrink-0" viewBox="-100 0 200 14" preserveAspectRatio="none" aria-hidden="true">
                                        <line x1="0" x2="0" y1="0" y2="14" class="stroke-line-strong" stroke-width="1" vector-effect="non-scaling-stroke" />
                                        @if ($bar['positive'])
                                            <rect x="0" y="1" width="{{ $bar['width'] }}" height="12" class="fill-chart-positive" />
                                        @elseif ($bar['negative'])
                                            <rect x="-{{ $bar['width'] }}" y="1" width="{{ $bar['width'] }}" height="12" class="fill-chart-negative" />
                                        @endif
                                    </svg>
                                    <span @class(['w-16 text-right text-label font-semibold tabular', 'text-success-700' => $bar['positive'], 'text-warning-700' => $bar['negative']])>{{ Format::percent($row->profitability, signed: true) }}</span>
                                </span>
                            </td>
                            <td class="px-3 py-2.5 text-right tabular">{{ $row->breakEvenDays !== null ? $row->breakEvenDays.' j/mois' : '—' }}</td>
                            <td class="px-5 py-2.5">
                                <span class="flex flex-wrap gap-1">
                                    @if ($row->repairsAboveThreshold)
                                        <x-av.badge tone="warning" label="réparations > seuil" glyph="▲" />
                                    @endif
                                    @if ($row->negativeMargin)
                                        <x-av.badge tone="warning" label="marge négative" glyph="▲" />
                                    @endif
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <footer class="px-5 py-3 text-caption text-muted">
        Rentabilité = marge ÷ coût total engagé (apport, loyers, mensualités, charges). Point mort = jours de location par mois pour couvrir les charges (I-09). Répartition de l'apport et du prix d'achat : méthode à valider (Q19) · {{ StatisticsView::plural(count($ranking), 'véhicule affiché', 'véhicules affichés') }}.
    </footer>
</section>
