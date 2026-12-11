{{-- Onglet « Activité et agences » (BO-Stats-Activite, I-11 à I-17) : tuiles, comparaison des agences
     (I-14, trait noir = même période N-1), prix et durée par catégorie (I-13) et par saison,
     réservations (I-17), immobilisations (I-15), parc (I-16). Seul onglet de l'utilisateur d'agence. --}}
@use('App\Support\Ui\Format')
@use('App\Support\Ui\StatisticsView')
@use('App\Support\Ui\VehicleIllustration')
@php
    $agencies = StatisticsView::agencyBars($data, $this->metric, $compare);
    $reservations = $data['reservations'];
    $fleet = $data['fleet'];
@endphp

@include('filament.pages.statistics.tiles', ['tiles' => StatisticsView::activityTiles($data), 'compare' => $compare])

<section aria-labelledby="agencies-title" class="av-card min-w-0 rounded-lg border border-line bg-surface px-5 py-4">
    <header class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h2 id="agencies-title" class="text-title-3 font-semibold text-ink">Comparaison des agences (I-14)</h2>
        <div role="radiogroup" aria-label="Indicateur" class="flex flex-wrap gap-1.5">
            @foreach (StatisticsView::AGENCY_METRICS as $key => $label)
                <button type="button" role="radio" aria-checked="{{ $this->metric === $key ? 'true' : 'false' }}" wire:click="$set('metric', '{{ $key }}')"
                    @class([
                        'h-8 rounded-pill border px-3 text-label font-semibold transition duration-150 ease-out focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-lagon',
                        'border-marine bg-marine text-white' => $this->metric === $key,
                        'border-line-strong bg-surface text-ink hover:bg-bg' => $this->metric !== $key,
                    ])>{{ $label }}</button>
            @endforeach
        </div>
    </header>
    @if ($agencies === [])
        <x-av.state kind="no-result" title="Aucune activité sur cette période">Changez la période ou les filtres.</x-av.state>
    @else
        <x-av.chart type="bars" :items="$agencies" label="Comparaison des agences : {{ StatisticsView::AGENCY_METRICS[$this->metric] ?? '' }}"
            :head="['Agence', $period->label(), 'N-1']"
            :caption="($compare ? 'Trait noir : même période de l’année précédente · ' : '').'couleur fixe par agence · utilisation = jours loués ÷ jours disponibles (I-11)'" />
    @endif
</section>

<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-2">
    <section aria-labelledby="categories-title" class="av-card min-w-0 overflow-hidden rounded-lg border border-line bg-surface">
        <h2 id="categories-title" class="px-5 py-4 text-title-3 font-semibold text-ink">Prix moyen et durée par catégorie (I-13)</h2>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[460px] text-body">
                <thead>
                    <tr class="bg-bg text-left text-label font-semibold text-ink-700">
                        <th scope="col" class="px-5 py-2.5">Catégorie</th>
                        <th scope="col" class="px-3 py-2.5 text-right">Prix/jour</th>
                        <th scope="col" class="px-3 py-2.5 text-right">Durée moy.</th>
                        <th scope="col" class="px-3 py-2.5 text-right">Utilisation</th>
                        <th scope="col" class="px-5 py-2.5 text-right">Revenu/j dispo</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($data['categories'] as $row)
                        @php($image = VehicleIllustration::forCategory($row['category']))
                        <tr class="border-b border-line">
                            <td class="px-5 py-2.5">
                                <span class="flex items-center gap-3">
                                    <x-av.vehicle-image :kind="$image['kind']" :color="$image['color']" :alt="$image['alt']" format="thumb" />
                                    <span class="font-semibold text-ink">{{ $row['category']->name }}</span>
                                </span>
                            </td>
                            <td class="px-3 py-2.5 text-right whitespace-nowrap tabular">{{ Format::money($row['average_daily_price']) }}</td>
                            <td class="px-3 py-2.5 text-right tabular">{{ Format::days($row['average_duration']) }}</td>
                            <td class="px-3 py-2.5 text-right tabular">{{ Format::percent($row['utilisation']) }}</td>
                            <td class="px-5 py-2.5 text-right font-semibold whitespace-nowrap tabular">{{ Format::money($row['revenue_per_available_day']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-5 py-4 text-muted">Aucune catégorie louée sur cette période.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($data['seasons'] !== [])
            <div class="border-t border-line px-5 py-3">
                <h3 class="mb-1.5 text-label font-semibold text-ink">Par saison</h3>
                <ul class="flex flex-col gap-1 text-label text-ink-700" role="list">
                    @foreach ($data['seasons'] as $season)
                        <li class="flex flex-wrap justify-between gap-2 tabular">
                            <span>{{ $season['season'] }}</span>
                            <span>{{ Format::money($season['average_daily_price']) }} / jour · {{ StatisticsView::plural($season['contracts'], 'contrat', 'contrats') }} · {{ Format::days($season['average_duration']) }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
        <p class="border-t border-line px-5 py-3 text-caption text-muted">Revenu par jour disponible = CA HT ÷ jours où le véhicule était louable (I-12) · prix et durées des contrats partis dans la période, avant remise.</p>
    </section>

    <section aria-labelledby="reservations-title" class="av-card flex min-w-0 flex-col gap-4 rounded-lg border border-line bg-surface px-5 py-4">
        <h2 id="reservations-title" class="text-title-3 font-semibold text-ink">Réservations (I-17)</h2>
        @if ($reservations['total'] > 0)
            <x-av.chart type="split" :items="StatisticsView::reservationSplit($reservations)" label="Répartition des réservations" :head="['Réservations', 'Nombre', 'Part']" />
        @else
            <p class="text-label text-muted">Aucune réservation créée sur cette période.</p>
        @endif
        <div class="grid grid-cols-2 gap-3">
            <div class="rounded-md bg-bg px-3 py-2.5">
                <p class="text-caption text-ink-700">Délai moyen de réservation</p>
                <p class="text-title-3 font-semibold text-ink tabular">{{ Format::days($reservations['average_lead_days'], long: true) }}</p>
            </div>
            <div class="rounded-md bg-bg px-3 py-2.5">
                <p class="text-caption text-ink-700">Réservations de la période</p>
                <p class="text-title-3 font-semibold text-ink tabular">{{ $reservations['total'] }}</p>
            </div>
        </div>

        <h2 class="text-title-3 font-semibold text-ink">Immobilisations (I-15)</h2>
        <x-av.chart type="bars" :items="StatisticsView::immobilisationBars($data['immobilisations'])" label="Jours d'immobilisation par motif" :head="['Motif', 'Jours']" />

        <h2 class="text-title-3 font-semibold text-ink">Parc (I-16)</h2>
        <dl class="grid grid-cols-3 gap-3 text-label">
            <div><dt class="text-caption text-ink-700">Véhicules</dt><dd class="font-semibold text-ink tabular">{{ $fleet['vehicles'] }}</dd></div>
            <div><dt class="text-caption text-ink-700">Âge moyen</dt><dd class="font-semibold text-ink tabular">{{ $fleet['average_age_months'] !== null ? Format::number($fleet['average_age_months']).' mois' : '—' }}</dd></div>
            <div><dt class="text-caption text-ink-700">Kilométrage moyen</dt><dd class="font-semibold text-ink tabular">{{ Format::km($fleet['average_mileage']) }}</dd></div>
        </dl>
        @if (! $fleet['thresholds_set'])
            <p class="text-caption text-muted">Seuils de renouvellement non réglés (Paramétrage › Statistiques, Q62) : aucun véhicule signalé.</p>
        @elseif ($fleet['renewal'] !== [])
            <ul class="flex flex-col gap-1 text-label" role="list">
                @foreach ($fleet['renewal'] as $row)
                    <li class="flex flex-wrap justify-between gap-2">
                        <span class="text-ink">{{ $row['vehicle']->label() }}</span>
                        <x-av.badge tone="warning" glyph="▲" :label="implode(' · ', $row['reasons'])" />
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
