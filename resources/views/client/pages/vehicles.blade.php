{{-- « Nos véhicules » du site public (lot R3, D133 ; maquette docs/ui/site/maquettes/vehicules.html).
     Catégories d'une agence avec leur prix « dès » (PublicCatalogue), filtrées et triées côté serveur
     (CatalogueFilter) : un seul formulaire GET, sans JavaScript ; sur téléphone, les filtres s'ouvrent
     par une case à cocher (CSS). Seules les valeurs saisies sur les catégories deviennent des filtres. --}}
@php
    $icons = \Filament\Support\Icons\Heroicon::class;
    $options = [
        'boite' => collect($categories)->pluck('transmission')->filter()->unique(fn ($case) => $case->value)
            ->sortBy(fn ($case) => array_search($case, \App\Enums\Transmission::cases(), true))
            ->mapWithKeys(fn ($case) => [$case->value => __($case->label())])->all(),
        'places' => collect(\App\Domain\CustomerPortal\Catalogue\CatalogueFilter::SEATS)
            ->filter(fn ($label, $key) => collect($categories)->contains(fn ($category) => $category->seats !== null && ($category->isLarge() ? 'grand' : 'petit') === $key))
            ->map(fn ($label) => __($label))->all(),
        'carburant' => collect($categories)->pluck('fuel')->filter()->unique(fn ($case) => $case->value)
            ->sortBy(fn ($case) => array_search($case, \App\Enums\FuelType::cases(), true))
            ->mapWithKeys(fn ($case) => [$case->value => __($case->label())])->all(),
    ];
    $types = collect($categories)->mapWithKeys(fn ($category) => [$category->code => $category->name])->all();
    $selected = [
        'type' => $filter->types,
        'boite' => array_map(fn ($case) => $case->value, $filter->transmissions),
        'places' => $filter->seats,
        'carburant' => array_map(fn ($case) => $case->value, $filter->fuels),
    ];
    $labels = ['type' => $types] + $options;
    $groups = array_filter([
        'type' => [__('Type'), $types],
        'boite' => [__('Boîte de vitesses'), $options['boite']],
        'places' => [__('Places'), $options['places']],
        'carburant' => [__('Carburant'), $options['carburant']],
    ], fn ($group) => count($group[1]) > 0);
    $base = $agency === null ? [] : ['agence' => $agency->code];
@endphp
<x-client.layout :title="__('Nos véhicules de location')" :wide="true" :canonical="route('client.vehicles')"
                 :description="__('Catégories de voitures de location Aviator Rent Car, caractéristiques et prix par agence (:cities).', ['cities' => implode(', ', array_map(fn ($item) => $item->city, $agencies))])">
    <x-slot:banner>
        <section class="border-b border-line bg-surface">
            <div class="mx-auto flex max-w-7xl flex-col gap-3 px-4 py-6 xl:px-10 xl:py-10">
                <nav aria-label="{{ __('Fil d\'Ariane') }}" class="flex items-center gap-2 text-label text-muted">
                    <a href="{{ route('client.home') }}" class="inline-flex min-h-11 items-center text-lagon-700">{{ __('Accueil') }}</a>
                    <span aria-hidden="true">›</span>
                    <span aria-current="page">{{ __('Nos véhicules') }}</span>
                </nav>
                <h1 class="font-display text-title-1 font-extrabold text-marine xl:text-kpi">{{ __('Nos véhicules de location') }}</h1>
                <p class="max-w-3xl text-body text-ink-700">{{ __('Chaque catégorie regroupe des modèles équivalents : vous recevez le modèle présenté ou un modèle similaire.') }}</p>
                @if (count($agencies) > 1 && $agency !== null)
                    <nav aria-label="{{ __('Prix pour l\'agence de') }}" class="flex flex-wrap items-center gap-2">
                        <span class="text-label font-semibold text-ink-700">{{ __('Prix pour l\'agence de') }}</span>
                        @foreach ($agencies as $option)
                            <a href="{{ route('client.vehicles', ['agence' => $option->code] + $filter->query()) }}" @if ($option->code === $agency->code) aria-current="true" @endif
                               @class([
                                   'flex h-11 items-center rounded-pill border px-4 text-body font-semibold',
                                   'border-marine bg-marine text-white' => $option->code === $agency->code,
                                   'border-line-strong bg-surface text-ink' => $option->code !== $agency->code,
                               ])>{{ $option->city }}</a>
                        @endforeach
                    </nav>
                @endif
            </div>
        </section>
    </x-slot:banner>

    <div class="mx-auto grid w-full max-w-7xl gap-6 px-4 py-6 xl:grid-cols-12 xl:gap-8 xl:px-10 xl:py-10">
        @if ($groups !== [])
            <div class="xl:col-span-3">
                {{-- Case de l'ouverture des filtres sur téléphone ; retirée de l'ordinateur, où les filtres restent ouverts (revue R7). --}}
                <input type="checkbox" id="voir-filtres" aria-controls="filtres" class="peer sr-only xl:hidden">
                <label for="voir-filtres" class="flex h-11 w-fit cursor-pointer items-center gap-2 rounded-md border border-line-strong bg-surface px-4 text-body font-semibold text-marine peer-focus-visible:outline-2 peer-focus-visible:outline-lagon xl:hidden">
                    <x-filament::icon :icon="$icons::OutlinedAdjustmentsHorizontal" class="size-5" />{{ __('Filtres') }}
                </label>
                <form id="filtres" method="GET" action="{{ route('client.vehicles') }}" aria-label="{{ __('Filtres') }}"
                      class="mt-3 hidden flex-col gap-4 rounded-xl border border-line bg-surface p-5 peer-checked:flex xl:mt-0 xl:flex">
                    @if ($agency !== null)
                        <input type="hidden" name="agence" value="{{ $agency->code }}">
                    @endif
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="font-display text-title-3 font-bold text-marine">{{ __('Filtrer') }}</h2>
                        @if (! $filter->isEmpty())
                            <a href="{{ route('client.vehicles', $base) }}" class="inline-flex min-h-11 items-center text-label font-semibold text-lagon-700">{{ __('Tout effacer') }}</a>
                        @endif
                    </div>
                    @foreach ($groups as $name => [$legend, $choices])
                        <fieldset class="flex flex-col border-t border-line-soft pt-3">
                            <legend class="sr-only">{{ $legend }}</legend>
                            <span aria-hidden="true" class="mb-1 text-label font-semibold text-ink-700">{{ $legend }}</span>
                            @foreach ($choices as $value => $label)
                                <label class="flex min-h-11 cursor-pointer items-center gap-3 text-body text-ink">
                                    <input type="checkbox" name="{{ $name }}[]" value="{{ $value }}" class="size-5 shrink-0 accent-lagon" @checked(in_array($value, $selected[$name], true))>
                                    {{ $label }}
                                </label>
                            @endforeach
                        </fieldset>
                    @endforeach
                    <button type="submit" class="flex h-12 items-center justify-center rounded-lg bg-lagon text-body font-semibold text-white hover:bg-lagon-700">{{ __('Appliquer') }}</button>
                </form>
            </div>
        @endif

        <section aria-labelledby="liste" @class(['flex flex-col gap-5', 'xl:col-span-9' => $groups !== [], 'xl:col-span-12' => $groups === []])>
            @php($chips = collect($selected)->flatMap(fn ($values, $name) => array_map(fn ($value) => [$name, $value, $labels[$name][$value] ?? $value], $values))->all())
            @if ($chips !== [])
                <ul class="flex flex-wrap gap-2" aria-label="{{ __('Filtres choisis') }}">
                    @foreach ($chips as [$name, $value, $label])
                        <li>
                            <a href="{{ route('client.vehicles', $base + $filter->queryWithout($name, $value)) }}" class="flex h-11 items-center gap-2 rounded-pill bg-lagon-50 px-4 text-label font-semibold text-lagon-700">
                                {{ $label }}<x-filament::icon :icon="$icons::OutlinedXMark" class="size-4" /><span class="sr-only">{{ __('Retirer ce filtre') }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="liste" class="font-display text-title-3 font-bold text-ink">{{ trans_choice(':count catégorie|:count catégories', count($shown)) }}</h2>
                @if (count($shown) > 1)
                    <label class="flex items-center gap-2 text-label text-muted">{{ __('Trier par') }}
                        <select name="tri" form="filtres" data-autosubmit class="h-11 rounded-md border border-line-strong bg-surface px-3 text-body font-semibold text-ink">
                            @foreach (\App\Domain\CustomerPortal\Catalogue\CatalogueFilter::SORTS as $value => $label)
                                <option value="{{ $value }}" @selected($filter->sort === $value)>{{ __($label) }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
            </div>

            @if ($shown === [])
                <div class="flex flex-col items-start gap-3 rounded-xl border border-line bg-surface p-5">
                    <p class="text-body text-ink-700">{{ $categories === [] ? __('Aucune catégorie n\'est présentée pour l\'instant dans cette agence. Contactez l\'agence pour connaître ses véhicules.') : __('Aucune catégorie ne correspond à ces filtres.') }}</p>
                    @if ($categories !== [])
                        <a href="{{ route('client.vehicles', $base) }}" class="inline-flex min-h-11 items-center font-semibold text-lagon-700 underline underline-offset-2">{{ __('Tout effacer') }}</a>
                    @endif
                </div>
            @else
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3 xl:gap-5">
                    @foreach ($shown as $category)
                        <x-client.category-card :category="$category" :url="route('client.category', ['code' => $category->code])" :cta="$bookable ? __('Réserver') : __('Voir')" class="w-full" />
                    @endforeach
                </div>
                <p class="text-caption text-muted">{{ $bookable ? __('Prix indicatifs hors taxes en basse saison à :city ; le prix exact s\'affiche dans votre devis.', ['city' => $agency?->city]) : __('Prix indicatifs hors taxes en basse saison à :city ; l\'agence vous donne le prix exact.', ['city' => $agency?->city]) }}</p>
            @endif

            <div class="flex flex-col items-start gap-3 rounded-xl border border-line bg-surface p-5 xl:flex-row xl:items-center xl:justify-between">
                <div class="flex flex-col gap-1">
                    <strong class="text-title-3 text-ink">{{ __('Besoin d\'un utilitaire, d\'un 4 × 4 ou d\'une voiture avec chauffeur ?') }}</strong>
                    <p class="text-body text-muted">{{ __('Ces services se demandent à l\'agence, sur devis.') }}</p>
                </div>
                <a href="{{ route('client.contact') }}" class="flex h-11 shrink-0 items-center gap-2 rounded-md border border-line-strong bg-surface px-5 text-body font-semibold text-marine">{{ __('Demander un devis') }}<x-filament::icon :icon="$icons::OutlinedArrowRight" class="size-4" /></a>
            </div>
        </section>
    </div>
</x-client.layout>
