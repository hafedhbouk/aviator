{{-- client.category-card (C-Accueil) : catégorie du catalogue public (L-06). Photo saisie par
     l'admin du siège, sinon illustration neutre de la catégorie ; exemples « ou similaire »,
     équipements, prix « à partir de » lu dans les grilles (StartingPrice), jamais calculé ici.
     Prop : category (App\Domain\CustomerPortal\Catalogue\CatalogueCategory). --}}
@props(['category'])
<article {{ $attributes->class('flex w-[260px] shrink-0 snap-start flex-col overflow-hidden rounded-xl border border-line bg-surface text-ink') }}>
    <x-av.vehicle-image :kind="$category->illustration" :photo="$category->photoUrl" format="card"
                        :alt="__('Catégorie :name', ['name' => $category->name])" />
    <div class="flex flex-col gap-1.5 px-3.5 py-3">
        <h3 class="font-display text-title-3 font-bold">{{ $category->name }}</h3>
        @if ($category->exampleModels)
            <p class="text-label text-muted">{{ __(':example_models ou similaire', ['example_models' => $category->exampleModels]) }}</p>
        @endif
        @if ($category->equipment !== [])
            <p class="text-caption text-ink-700">{{ implode(' · ', $category->equipment) }}</p>
        @endif
        @if ($category->description)
            <p class="text-caption text-muted">{{ $category->description }}</p>
        @endif
        <p class="text-body">{{ __('à partir de') }}
            <strong class="text-title-3 font-extrabold whitespace-nowrap text-marine tabular-nums">{{ \App\Support\Ui\Format::money($category->fromDailyAmount) }}</strong>
            {{ __('/ jour') }}</p>
    </div>
</article>
