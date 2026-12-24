{{-- Carte « Rentabilité · 12 mois » de la fiche du véhicule (BO-Vehicule-Fiche, avenant
     « Évolutions du parc », lot E1) : chiffres de l'onglet « Rentabilité » des statistiques,
     lus par App\Domain\Statistics\VehicleProfitabilitySheet ; aucun calcul ici. --}}
@use('App\Domain\Statistics\StatisticsTab')
@use('App\Filament\Pages\StatisticsPage')
@use('App\Support\Ui\Format')
@use('App\Support\Ui\StatisticsView')
@php
    $vehicle = $getRecord();
    $data = app(\App\Domain\Statistics\VehicleProfitabilitySheet::class)->twelveMonths($vehicle);
    $row = $data['row'];
    $statisticsUrl = StatisticsPage::getUrl([
        'tab' => StatisticsTab::Profitability->value,
        'period' => '12m:'.$data['filter']->to->format('Y-m'),
        'vehicle' => $vehicle->id,
    ]);
@endphp

<div class="flex flex-col text-body" data-test="vehicle-profitability">
    @if ($row === null)
        <p class="py-2 text-muted">Aucun chiffre sur les 12 derniers mois : véhicule récent, ou statistiques pas encore calculées.</p>
    @else
        <p class="flex justify-between gap-3 border-b border-line-soft py-2"><span class="text-ink-700">Chiffre d’affaires HT</span><span class="font-semibold whitespace-nowrap tabular">{{ Format::money($row->revenue) }}</span></p>
        <p class="flex justify-between gap-3 border-b border-line-soft py-2"><span class="text-ink-700">Charges</span><span class="font-semibold whitespace-nowrap tabular">{{ Format::money($row->charges) }}</span></p>
        <p class="flex justify-between gap-3 border-b border-line-soft py-2"><span class="text-ink-700">Marge estimée</span><span @class(['font-semibold whitespace-nowrap tabular', 'text-success-700' => $row->margin->isPositive(), 'text-warning-700' => $row->margin->isNegative()])>{{ StatisticsView::signedMoney($row->margin) }}</span></p>
        <p class="flex justify-between gap-3 border-b border-line-soft py-2"><span class="text-ink-700">Rentabilité</span><span class="font-semibold tabular">{{ Format::percent($row->profitability, signed: true) }}</span></p>
        <p class="flex justify-between gap-3 py-2"><span class="text-ink-700">Taux d’utilisation</span><span class="font-semibold tabular">{{ Format::percent($data['utilisation']) }}</span></p>
        @if ($row->needsReview())
            <p class="mt-1 rounded-md bg-warning-50 px-3 py-2 text-caption text-warning-700">▲ {{ $row->negativeMargin ? 'Marge négative sur 12 mois' : 'Réparations au-dessus du seuil' }}</p>
        @endif
    @endif
    <p class="mt-2 text-caption text-muted">
        {{ $data['filter']->from->locale('fr')->isoFormat('MMM YYYY') }} à {{ $data['filter']->to->locale('fr')->isoFormat('MMM YYYY') }} · estimation de gestion, pas un résultat comptable{{ $data['computed_at'] !== null ? ' · calculé le '.Format::dateTime($data['computed_at']) : '' }}.
        Détail mois par mois : onglet « Charges et rentabilité ».
    </p>
    <a href="{{ $statisticsUrl }}" class="mt-1 font-semibold text-lagon-700 hover:underline">Voir dans les statistiques</a>
</div>
