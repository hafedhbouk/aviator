{{-- Recommandations et liste noire : BO-Recos (docs/ui/ecrans/15-relation-client.md). Répartition des
     clients par niveau, demandes en attente (super admin), dernières recommandations des 4 agences. --}}
@php
    /** @var \App\Filament\Resources\CustomerRecommendations\Pages\ListCustomerRecommendations $this */
    $distribution = $this->distribution();
@endphp
<x-filament-panels::page>
    <x-av.card class="av-recommendation-distribution">
        <x-av.progress :segments="$distribution" />
        <ul class="mt-3 flex flex-wrap gap-x-6 gap-y-2 text-body text-ink">
            @foreach ($distribution as $slice)
                <li class="inline-flex items-center gap-2">
                    <span aria-hidden="true" class="size-2.5 rounded-sm {{ $slice['class'] }}"></span>
                    <span><span aria-hidden="true">{{ $slice['level']->glyph() }}</span> {{ $slice['level']->label() }}</span>
                    <strong class="tabular">{{ $slice['count'] }}</strong>
                </li>
            @endforeach
        </ul>
    </x-av.card>

    @if ($this->showsDecisions())
        @livewire(\App\Filament\Widgets\RecommendationDecisions::class)
    @endif

    {{ $this->content }}
</x-filament-panels::page>
