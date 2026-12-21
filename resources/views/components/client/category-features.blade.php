{{-- client.category-features : caractéristiques d'une catégorie (D133, lot R3), en pictogrammes.
     Seules les valeurs saisies au siège sont affichées ; aucune liste vide.
     Props : category (CatalogueCategory), detailed (page de la catégorie : libellé et valeur). --}}
@props(['category', 'detailed' => false])
@php
    $icons = \Filament\Support\Icons\Heroicon::class;
    $items = array_values(array_filter([
        $category->seats === null ? null : [$icons::OutlinedUsers, __('Places'), trans_choice(':count place|:count places', $category->seats), trans_choice(':count adulte|:count adultes', $category->seats)],
        $category->luggage === null ? null : [$icons::OutlinedBriefcase, __('Bagages'), trans_choice(':count valise|:count valises', $category->luggage), trans_choice(':count grande valise|:count grandes valises', $category->luggage)],
        $category->doors === null ? null : [$icons::OutlinedViewColumns, __('Portes'), trans_choice(':count porte|:count portes', $category->doors), (string) $category->doors],
        $category->transmission === null ? null : [$icons::OutlinedAdjustmentsVertical, __('Boîte'), __($category->transmission->label()), __($category->transmission->label())],
        $category->fuel === null ? null : [$icons::OutlinedFire, __('Carburant'), __($category->fuel->label()), __($category->fuel->label())],
        $category->airConditioning === null ? null : [$icons::OutlinedSun, __('Climatisation'), $category->airConditioning ? __('Clim.') : __('Sans clim.'), $category->airConditioning ? __('Oui') : __('Non')],
    ]));
@endphp
@if ($items !== [])
    @if ($detailed)
        <dl {{ $attributes->class('grid grid-cols-2 gap-3 md:grid-cols-3') }}>
            @foreach ($items as [$icon, $label, $short, $long])
                <div class="flex flex-col gap-1 rounded-lg border border-line bg-surface p-3">
                    <dt class="flex items-center gap-2 text-caption text-muted"><x-filament::icon :icon="$icon" class="size-5 shrink-0 text-lagon-700" />{{ $label }}</dt>
                    <dd class="text-body font-semibold text-ink">{{ $long }}</dd>
                </div>
            @endforeach
        </dl>
    @else
        <ul {{ $attributes->class('flex flex-wrap gap-x-3 gap-y-1.5 text-caption text-ink-700') }} aria-label="{{ __('Caractéristiques') }}">
            @foreach ($items as [$icon, $label, $short])
                <li class="flex items-center gap-1"><x-filament::icon :icon="$icon" class="size-4 shrink-0 text-muted" /><span>{{ $short }}</span></li>
            @endforeach
        </ul>
    @endif
@endif
