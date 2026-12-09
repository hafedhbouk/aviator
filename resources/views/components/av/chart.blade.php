{{-- x-av.chart (D84, docs/ui/04-tableaux-graphiques.md §2) : graphique rendu côté serveur en SVG,
     couleurs des tokens uniquement, aucune bibliothèque JavaScript (Alpine pour le survol des colonnes).
     Les valeurs arrivent calculées : `width`, `previous` et `height` viennent de App\Support\Ui\ChartScale.
     Types :
       - bars    : barres horizontales ; item {label, value, width, fill, dot?, previous?, previousText?}
                   ; trait noir 2 px = N-1 (`previous`) ;
       - columns : barres verticales, chaque barre est un bouton qui affiche son détail ;
                   item {label, height, y (100 − height), detail, current?} ;
       - split   : barre de répartition empilée 12 px ; item {label, value, width, fill, swatch}.
     « Voir en tableau » : `head` (en-têtes) et `cells` de chaque item (sinon libellé + valeur).
     Smartphone (J-09) : libellé et valeur au-dessus de la barre, une colonne. --}}
@props(['type' => 'bars', 'items' => [], 'label', 'head' => null, 'caption' => null, 'series' => null])
@php
    $head ??= ['', 'Valeur'];
    $currentIndex = 0;
    foreach ($items as $index => $item) {
        if (($item['current'] ?? false) === true) {
            $currentIndex = $index;
        }
    }
@endphp
<figure {{ $attributes->class('av-chart flex min-w-0 flex-col gap-3') }} aria-label="{{ $label }}">
    @if ($type === 'bars')
        <ul class="flex flex-col gap-2.5" role="list">
            @foreach ($items as $item)
                <li class="grid grid-cols-[1fr_auto] items-center gap-x-4 gap-y-1 md:grid-cols-[minmax(8rem,12rem)_1fr_minmax(6rem,auto)]">
                    <span class="flex min-w-0 items-center gap-2 text-body text-ink">
                        @if (filled($item['dot'] ?? null))
                            <span aria-hidden="true" class="{{ $item['dot'] }} size-2 shrink-0 rounded-pill"></span>
                        @endif
                        <span class="truncate">{{ $item['label'] }}</span>
                    </span>
                    <svg class="order-last col-span-2 h-4 w-full md:order-none md:col-span-1" viewBox="0 0 100 16" preserveAspectRatio="none" aria-hidden="true">
                        <rect x="0" y="3" width="100" height="10" class="fill-chart-track" />
                        <rect x="0" y="3" width="{{ $item['width'] }}" height="10" class="{{ $item['fill'] ?? 'fill-lagon' }}" />
                        @if (($item['previous'] ?? null) !== null)
                            <line x1="{{ $item['previous'] }}" x2="{{ $item['previous'] }}" y1="0" y2="16" class="stroke-ink" stroke-width="2" vector-effect="non-scaling-stroke" />
                        @endif
                    </svg>
                    <span class="text-right text-label text-ink tabular">
                        <span class="font-semibold">{{ $item['value'] }}</span>
                        @if (filled($item['previousText'] ?? null))
                            <span class="text-muted"> · {{ $item['previousText'] }}</span>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
    @elseif ($type === 'columns')
        <div x-data="{ selected: {{ $currentIndex }} }" class="flex flex-col gap-2">
            <div class="flex h-44 items-end gap-1 border-b border-line-strong md:gap-1.5">
                @foreach ($items as $index => $item)
                    <button type="button" class="group flex h-full min-w-0 flex-1 items-end rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-lagon"
                        x-on:click="selected = {{ $index }}" x-on:mouseenter="selected = {{ $index }}" x-on:focus="selected = {{ $index }}"
                        x-bind:aria-pressed="selected === {{ $index }} ? 'true' : 'false'" aria-label="{{ $item['detail'] }}">
                        <svg class="h-full w-full" viewBox="0 0 10 100" preserveAspectRatio="none" aria-hidden="true">
                            <rect x="0" y="{{ $item['y'] }}" width="10" height="{{ $item['height'] }}"
                                @class(['fill-lagon' => ($item['current'] ?? false), 'fill-lagon/40 group-hover:fill-lagon/60' => ! ($item['current'] ?? false)]) />
                        </svg>
                    </button>
                @endforeach
            </div>
            <div class="flex gap-1 md:gap-1.5" aria-hidden="true">
                @foreach ($items as $item)
                    <span class="min-w-0 flex-1 truncate text-center text-caption text-muted">{{ $item['label'] }}</span>
                @endforeach
            </div>
            <p class="rounded-md bg-bg px-3 py-2 text-label text-ink tabular" aria-live="polite">
                @foreach ($items as $index => $item)
                    <span x-show="selected === {{ $index }}" @if ($index !== $currentIndex) x-cloak @endif>{{ $item['detail'] }}</span>
                @endforeach
            </p>
        </div>
    @elseif ($type === 'line')
        {{-- Courbe N (plein 2 px) et N-1 (pointillé, même couleur) ; une zone de survol par mois
             affiche le détail (mois, N, N-1, variation). `series` : DashboardView::revenueLine(). --}}
        <div x-data="{ selected: {{ max(0, count($items) - 1) }} }" class="flex flex-col gap-2">
            <div class="flex items-center justify-end gap-4 text-caption text-ink-700" aria-hidden="true">
                <span class="flex items-center gap-1.5"><svg class="h-2 w-5" viewBox="0 0 20 2"><line x1="0" x2="20" y1="1" y2="1" class="stroke-lagon" stroke-width="2" /></svg>{{ $series['legend']['current'] }}</span>
                @if ($series['previous'] !== null)
                    <span class="flex items-center gap-1.5"><svg class="h-2 w-5" viewBox="0 0 20 2"><line x1="0" x2="20" y1="1" y2="1" class="stroke-lagon" stroke-width="2" stroke-dasharray="4 3" /></svg>{{ $series['legend']['previous'] }}</span>
                @endif
            </div>
            <div class="flex gap-2">
                <div class="flex h-48 w-10 shrink-0 flex-col-reverse justify-between text-right text-caption text-muted tabular" aria-hidden="true">
                    @foreach ($series['ticks'] as $tick)
                        <span class="-my-2">{{ $tick }}</span>
                    @endforeach
                </div>
                <div class="relative h-48 min-w-0 flex-1">
                    <svg class="absolute inset-0 h-full w-full overflow-visible" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                        @foreach ([0, 25, 50, 75, 100] as $y)
                            <line x1="0" x2="100" y1="{{ $y }}" y2="{{ $y }}" class="stroke-chart-grid" stroke-width="1" vector-effect="non-scaling-stroke" />
                        @endforeach
                        @if ($series['previous'] !== null)
                            <polyline points="{{ $series['previous'] }}" fill="none" class="stroke-lagon" stroke-width="2" stroke-dasharray="5 4" vector-effect="non-scaling-stroke" />
                        @endif
                        <polyline points="{{ $series['current'] }}" fill="none" class="stroke-lagon" stroke-width="2" vector-effect="non-scaling-stroke" />
                    </svg>
                    <div class="absolute inset-0 flex">
                        @foreach ($items as $index => $item)
                            <button type="button" class="flex-1 border-ink/40 focus-visible:outline-2 focus-visible:outline-lagon"
                                x-bind:class="selected === {{ $index }} ? 'border-r border-dashed' : ''"
                                x-on:click="selected = {{ $index }}" x-on:mouseenter="selected = {{ $index }}" x-on:focus="selected = {{ $index }}"
                                aria-label="{{ $item['detail'] }}"></button>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="ml-12 flex" aria-hidden="true">
                @foreach ($items as $item)
                    <span class="min-w-0 flex-1 truncate text-center text-caption text-muted">{{ $item['label'] }}</span>
                @endforeach
            </div>
            <p class="rounded-md bg-bg px-3 py-2 text-label text-ink tabular" aria-live="polite">
                @foreach ($items as $index => $item)
                    <span x-show="selected === {{ $index }}" @if ($index !== count($items) - 1) x-cloak @endif>{{ $item['detail'] }}</span>
                @endforeach
            </p>
        </div>
    @elseif ($type === 'split')
        <div class="flex h-3 w-full gap-0.5 overflow-hidden rounded-pill bg-chart-track" aria-hidden="true">
            @foreach ($items as $item)
                @if (\App\Support\Ui\ChartScale::visible($item['width']))
                    <span class="{{ $item['swatch'] }} h-full" style="width: {{ $item['width'] }}%"></span>
                @endif
            @endforeach
        </div>
        <ul class="flex flex-wrap gap-x-4 gap-y-1" role="list">
            @foreach ($items as $item)
                <li class="flex items-center gap-1.5 text-label text-ink tabular">
                    <span aria-hidden="true" class="{{ $item['swatch'] }} size-2.5 rounded-sm border border-line"></span>
                    {{ $item['label'] }} {{ $item['value'] }}
                </li>
            @endforeach
        </ul>
    @endif

    @if (filled($caption))
        <figcaption class="text-caption text-muted">{{ $caption }}</figcaption>
    @endif

    @if ($items !== [])
        <details class="av-chart-table">
            <summary class="cursor-pointer text-caption font-semibold text-lagon-700">Voir en tableau</summary>
            <table class="mt-2 w-full text-label">
                <thead>
                    <tr class="bg-bg text-left text-ink-700">
                        @foreach ($head as $index => $title)
                            <th scope="col" @class(['px-3 py-2 font-semibold', 'text-right' => $index > 0])>{{ $title }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($items as $item)
                        <tr class="border-b border-line-soft">
                            @foreach ($item['cells'] ?? [$item['label'], $item['value'] ?? ($item['detail'] ?? '')] as $index => $cell)
                                <td @class(['px-3 py-1.5', 'text-right tabular' => $index > 0])>{{ $cell }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </details>
    @endif
</figure>
