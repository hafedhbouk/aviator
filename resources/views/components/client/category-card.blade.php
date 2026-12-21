{{-- client.category-card (C-Accueil, refonte R3) : catégorie du catalogue public (L-06). Photo saisie
     par l'admin du siège (modèle détouré, affiché entier), sinon illustration neutre ; mention
     (« La plus demandée »), exemples « ou similaire », caractéristiques (D133), sinon équipements ;
     prix « dès » lu dans les grilles (StartingPrice), jamais calculé ici.
     Props : category (CatalogueCategory), url (page de la catégorie : toute la carte est cliquable),
     cta (libellé du bouton dessiné en bas de carte, avec url seulement). --}}
@props(['category', 'url' => null, 'cta' => null])
@php
    $hasFeatures = $category->seats !== null || $category->luggage !== null || $category->doors !== null
        || $category->transmission !== null || $category->fuel !== null || $category->airConditioning !== null;
@endphp
<article {{ $attributes->class('relative flex w-[260px] shrink-0 snap-start flex-col overflow-hidden rounded-xl border border-line bg-surface text-ink') }}>
    <div class="relative">
        @if ($category->photoUrl)
            <div class="flex aspect-[16/10] w-full items-center justify-center border-b border-line-soft bg-surface p-4">
                <img src="{{ $category->photoUrl }}" alt="{{ __('Catégorie :name', ['name' => $category->name]) }}" class="h-full w-full object-contain" loading="lazy">
            </div>
        @else
            <x-av.vehicle-image :kind="$category->illustration" format="card" :alt="__('Catégorie :name', ['name' => $category->name])" />
        @endif
        @if ($category->badge)
            <span class="absolute top-3 left-3 rounded-pill bg-cuivre-200 px-3 py-1 text-caption font-bold text-cuivre-700">{{ $category->badge }}</span>
        @endif
    </div>
    <div class="flex flex-1 flex-col gap-3 px-4 py-4">
        <div class="flex flex-col gap-0.5">
            <h3 class="font-display text-title-3 font-bold">@if ($url !== null)<a href="{{ $url }}" class="after:absolute after:inset-0 hover:underline">{{ $category->name }}</a>@else{{ $category->name }}@endif</h3>
            @if ($category->exampleModels)
                <p class="text-label text-muted">{{ __(':example_models ou similaire', ['example_models' => $category->exampleModels]) }}</p>
            @endif
        </div>
        @if ($hasFeatures)
            <x-client.category-features :category="$category" />
        @elseif ($category->equipment !== [])
            <p class="text-caption text-ink-700">{{ implode(' · ', $category->equipment) }}</p>
        @endif
        @if ($category->description && ! $hasFeatures)
            <p class="text-caption text-muted">{{ $category->description }}</p>
        @endif
        <div class="mt-auto flex items-end justify-between gap-3 border-t border-line-soft pt-3">
            <p class="flex flex-col">
                <span class="text-caption text-muted">{{ __('dès, par jour') }}</span>
                <strong class="text-title-2 font-extrabold whitespace-nowrap text-marine tabular-nums">{{ \App\Support\Ui\Format::money($category->fromDailyAmount) }}</strong>
            </p>
            @if ($url !== null && $cta !== null)
                <span aria-hidden="true" class="flex h-11 shrink-0 items-center rounded-lg bg-lagon px-4 text-body font-semibold text-white">{{ $cta }}</span>
            @endif
        </div>
    </div>
</article>
