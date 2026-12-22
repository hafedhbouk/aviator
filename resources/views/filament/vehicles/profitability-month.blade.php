{{-- Détail d'un mois de l'onglet « Charges et rentabilité » (avenant « Évolutions du parc »,
     lot E1) : documents fournis par VehicleProfitabilitySheet::monthDetail() ; aucun calcul ici.
     Si l'agrégat diffère du détail (documents modifiés depuis le dernier calcul), on le dit. --}}
@use('App\Support\Ui\Format')
@use('App\Support\Ui\StatisticsView')
@php
    $sections = [
        ['title' => 'Recettes HT', 'lines' => $detail['revenue'], 'total' => $detail['totals']['revenue'], 'empty' => 'Aucune facture ni avoir validé ce mois-ci.'],
        ['title' => 'Charges réelles', 'lines' => $detail['operating'], 'total' => $detail['totals']['operating'], 'empty' => 'Aucune dépense ni échéance ce mois-ci.'],
        ['title' => 'Charges estimées', 'lines' => $detail['estimated'], 'total' => $detail['totals']['estimated'], 'empty' => 'Aucune charge estimée ce mois-ci.'],
    ];
    $stale = ! $detail['totals']['margin']->equals($aggregate['margin']);
@endphp

<div class="flex flex-col gap-5 text-body" data-test="vehicle-profitability-month">
    @foreach ($sections as $section)
        <section class="flex flex-col">
            <h3 class="mb-1 text-label font-semibold text-ink">{{ $section['title'] }}</h3>
            @forelse ($section['lines'] as $line)
                <p class="flex items-start justify-between gap-3 border-b border-line-soft py-1.5">
                    <span class="min-w-0 text-ink-700">
                        {{ $line['label'] }}
                        <span class="block text-caption text-muted">{{ collect([$line['date'] !== null ? Format::date($line['date']) : null, $line['reference']])->filter()->implode(' · ') ?: '—' }}</span>
                    </span>
                    <span class="font-semibold whitespace-nowrap tabular">{{ Format::money($line['amount']) }}</span>
                </p>
            @empty
                <p class="py-1.5 text-muted">{{ $section['empty'] }}</p>
            @endforelse
            <p class="flex justify-between gap-3 py-1.5 font-semibold"><span>Total</span><span class="whitespace-nowrap tabular">{{ Format::money($section['total']) }}</span></p>
        </section>
    @endforeach

    <p class="flex justify-between gap-3 border-t border-line pt-2 text-title-3 font-semibold">
        <span>Marge estimée</span>
        <span @class(['whitespace-nowrap tabular', 'text-success-700' => $detail['totals']['margin']->isPositive(), 'text-warning-700' => $detail['totals']['margin']->isNegative()])>{{ StatisticsView::signedMoney($detail['totals']['margin']) }}</span>
    </p>

    @if ($stale)
        <p class="rounded-md bg-warning-50 px-3 py-2 text-caption text-warning-700">▲ Les statistiques de ce mois ne sont pas à jour (marge calculée : {{ StatisticsView::signedMoney($aggregate['margin']) }}). Elles seront recalculées à la prochaine mise à jour.</p>
    @endif
    <p class="text-caption text-muted">Estimation de gestion, pas un résultat comptable.</p>
</div>
