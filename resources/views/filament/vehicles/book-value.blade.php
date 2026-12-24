{{-- Carte « Valeur nette de gestion » de la fiche du véhicule (avenant « Évolutions du parc »,
     lot E2, D140) : situation lue par App\Domain\Statistics\VehicleBookValue ; aucun calcul ici. --}}
@use('App\Support\Ui\Format')
@php
    $value = app(\App\Domain\Statistics\VehicleBookValue::class)->for($getRecord());
@endphp

<div class="flex flex-col text-body" data-test="vehicle-book-value">
    @if ($value === null)
        <p class="py-2 text-muted">Rien à répartir : prix d’achat ou apport du leasing non saisi.</p>
    @else
        @php($purchase = $value['kind'] === 'purchase')
        <p class="flex justify-between gap-3 border-b border-line-soft py-2"><span class="text-ink-700">{{ $purchase ? 'Prix d’achat' : 'Apport du leasing' }}</span><span class="font-semibold whitespace-nowrap tabular">{{ Format::money($value['amount']) }}</span></p>
        <p class="flex justify-between gap-3 border-b border-line-soft py-2">
            <span class="text-ink-700">Réparti sur</span>
            <span class="text-right font-semibold tabular">{{ $value['months'] }} mois{{ $value['default_months'] ? ' (durée par défaut)' : '' }}<span class="block text-caption font-normal text-muted">{{ $value['start']->locale('fr')->isoFormat('MMM YYYY') }} à {{ $value['last_month']->locale('fr')->isoFormat('MMM YYYY') }}</span></span>
        </p>
        <p class="flex justify-between gap-3 border-b border-line-soft py-2"><span class="text-ink-700">Déjà compté en charge · {{ $value['elapsed_months'] }} mois</span><span class="font-semibold whitespace-nowrap tabular">{{ Format::money($value['spread']) }}</span></p>
        <p class="flex justify-between gap-3 py-2"><span class="text-ink-700">{{ $purchase ? 'Valeur nette de gestion' : 'Apport restant à répartir' }}</span><span class="font-semibold whitespace-nowrap text-marine tabular">{{ Format::money($value['remaining']) }}</span></p>
    @endif
    <p class="mt-2 text-caption text-muted">Estimation de gestion, pas un amortissement comptable : même répartition que les statistiques, méthode à valider.</p>
</div>
