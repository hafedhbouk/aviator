{{-- Rangée de tuiles des statistiques (x-av.kpi-tile avec ⓘ) ; variation N-1 seulement si la
     comparaison est demandée. Tuiles préparées par App\Support\Ui\StatisticsView. --}}
<div @class(['grid grid-cols-1 gap-4 sm:grid-cols-2', 'xl:grid-cols-4' => count($tiles) === 4, 'xl:grid-cols-5' => count($tiles) === 5])>
    @foreach ($tiles as $tile)
        <x-av.kpi-tile :label="$tile['label']" :value="$tile['value']" :info="$tile['info']" :tone="$tile['tone']"
            :variation="($compare || ($tile['always'] ?? false)) ? $tile['variation'] : null" :variation-tone="$tile['variationTone']" :note="$tile['note']" />
    @endforeach
</div>
