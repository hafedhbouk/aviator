{{-- x-av.progress (docs/ui/02-composants.md §4) : barre 8 px, piste chart-track, remplissage lagon.
     Variante empilée (segments : list{value: pourcentage, class: bg-…}) pour la caution :
     restitué (bg-success) + retenu (bg-warning) ≤ reçu (RG-08).
     La barre est décorative (aria-hidden) : la valeur est écrite dans la légende. --}}
@props(['value' => null, 'segments' => [], 'legend' => null])
@php
    $segments = $segments !== [] ? $segments : [['value' => (float) $value, 'class' => 'bg-lagon']];
@endphp
<div {{ $attributes->class('av-progress flex flex-col gap-1.5') }}>
    <div aria-hidden="true" class="flex h-2 w-full gap-0.5 overflow-hidden rounded-pill bg-chart-track">
        @foreach ($segments as $segment)
            @if ($segment['value'] > 0)
                <span class="{{ $segment['class'] }} h-full" style="width: {{ min(100, max(0, (float) $segment['value'])) }}%"></span>
            @endif
        @endforeach
    </div>
    @if (filled($legend))
        <p class="text-caption text-muted tabular">{{ $legend }}</p>
    @endif
</div>
