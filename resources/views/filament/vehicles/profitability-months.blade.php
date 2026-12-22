{{-- Marge mois par mois d'un véhicule (avenant « Évolutions du parc », lot E1) : barres
     divergentes, du plus ancien au plus récent ; valeurs fournies par
     VehicleProfitabilitySheet::months() et placées sur 24 mois par monthSlots(), longueurs par
     ChartScale ; aucun calcul métier ici. --}}
@use('App\Support\Ui\ChartScale')
@use('App\Support\Ui\StatisticsView')
@php
    /** @var list<array{month: \Carbon\CarbonImmutable, margin: \App\Support\Money\Money}> $months */
    $chronological = \App\Domain\Statistics\VehicleProfitabilitySheet::monthSlots($months);
    $bars = ChartScale::diverging(array_map(fn (array $row) => $row['margin'], $chronological));
    $count = count($chronological);
    $step = 100 / $count;
@endphp

@if ($months !== [])
    <figure class="flex flex-col gap-2 px-4 pt-4" aria-label="Marge estimée mois par mois">
        <figcaption class="text-label font-semibold text-ink">Marge estimée mois par mois</figcaption>
        <svg class="h-28 w-full" viewBox="0 0 100 60" preserveAspectRatio="none" aria-hidden="true">
            <line x1="0" x2="100" y1="30" y2="30" class="stroke-line-strong" stroke-width="1" vector-effect="non-scaling-stroke" />
            @foreach ($chronological as $index => $row)
                @php($height = (float) $bars[$index]['width'] * 0.28)
                @if ($bars[$index]['positive'])
                    <rect x="{{ $index * $step + $step * 0.15 }}" y="{{ 30 - $height }}" width="{{ $step * 0.7 }}" height="{{ $height }}" class="fill-chart-positive" />
                @elseif ($bars[$index]['negative'])
                    <rect x="{{ $index * $step + $step * 0.15 }}" y="30" width="{{ $step * 0.7 }}" height="{{ $height }}" class="fill-chart-negative" />
                @endif
            @endforeach
        </svg>
        <div class="flex justify-between text-caption text-muted">
            <span>{{ ucfirst($chronological[0]['month']->locale('fr')->isoFormat('MMM YYYY')) }}</span>
            <span>{{ ucfirst($chronological[$count - 1]['month']->locale('fr')->isoFormat('MMM YYYY')) }}</span>
        </div>
        <p class="text-caption text-muted">Mois sans barre : marge nulle, ou aucun chiffre calculé ce mois-là.</p>
        <table class="sr-only">
            <caption>Marge estimée par mois</caption>
            <thead><tr><th scope="col">Mois</th><th scope="col">Marge</th></tr></thead>
            <tbody>
                @foreach ($chronological as $row)
                    @continue($row['margin'] === null)
                    <tr><td>{{ $row['month']->locale('fr')->isoFormat('MMMM YYYY') }}</td><td>{{ StatisticsView::signedMoney($row['margin']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </figure>
@endif
