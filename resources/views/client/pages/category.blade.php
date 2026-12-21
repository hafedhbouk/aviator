{{-- Page d'une catégorie (D122 lot S3, refonte R3 ; maquette docs/ui/site/maquettes/categorie.html).
     Contenus saisis par le siège (D121), caractéristiques et galerie de modèles (D133), conditions
     effectives (A-03), prix « dès » de chaque agence lus dans les grilles (StartingPrice), jamais
     calculés ici. Galerie sans JavaScript : une vignette recharge la page avec ?photo=n.
     Écart à la maquette : une seule colonne de prix (« dès ») ; le prix par durée vient avec la
     page des tarifs (R4). TODO(Q43, Q45) : kilométrage et franchise affichés seulement s'ils sont saisis. --}}
@php
    $category = $sheet->category;
    $rules = $sheet->rules;
    $f = \App\Support\Ui\Format::class;
    $icons = \Filament\Support\Icons\Heroicon::class;
    $gallery = $category->gallery;
    $main = $photo !== null ? $gallery[$photo] : ($category->photoUrl !== null ? ['url' => $category->photoUrl, 'model' => $category->exampleModels] : ($gallery[0] ?? null));
    $whatsapp = \App\Http\Client\SiteShell::whatsapp();
    $first = $sheet->agencies[0]['agency'];
    $phoneHref = \App\Domain\CustomerPortal\Pages\PublicPages::phoneHref($first->phone);
    $included = array_values(array_filter([
        $rules->includedKmPerDay === null ? null : ($rules->extraKmAmount === null
            ? __(':count km par jour', ['count' => $rules->includedKmPerDay])
            : __(':count km par jour, puis :amount par km', ['count' => $rules->includedKmPerDay, 'amount' => $f::money($rules->extraKmAmount)])),
        ...$category->equipment,
    ]));
@endphp
<x-client.layout :title="__('Location :name', ['name' => $category->name])" :wide="true" :canonical="route('client.category', ['code' => $category->code])" :image="$main['url'] ?? null"
                 :description="__('Location :name chez Aviator Rent Car : modèles, équipements, conditions et prix par agence.', ['name' => $category->name])">
    <div class="mx-auto flex w-full max-w-7xl flex-col gap-10 px-4 py-6 xl:px-10 xl:py-10">
        <nav aria-label="{{ __('Fil d\'Ariane') }}" class="flex flex-wrap items-center gap-2 text-label text-muted">
            <a href="{{ route('client.home') }}" class="inline-flex min-h-11 items-center text-lagon-700">{{ __('Accueil') }}</a>
            <span aria-hidden="true">›</span>
            <a href="{{ route('client.vehicles') }}" class="inline-flex min-h-11 items-center text-lagon-700">{{ __('Nos véhicules') }}</a>
            <span aria-hidden="true">›</span>
            <span aria-current="page">{{ $category->name }}</span>
        </nav>

        <div class="grid gap-8 xl:grid-cols-12 xl:gap-10">
            <article class="flex min-w-0 flex-col gap-8 xl:col-span-8">
                <header class="flex flex-col gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($category->badge)
                            <span class="rounded-pill bg-cuivre-200 px-3 py-1 text-caption font-bold text-cuivre-700">{{ $category->badge }}</span>
                        @endif
                        <span class="rounded-pill bg-lagon-50 px-3 py-1 text-caption font-semibold text-lagon-700">{{ trans_choice('Disponible dans :count agence|Disponible dans :count agences', count($sheet->agencies)) }}</span>
                    </div>
                    <h1 class="font-display text-title-1 font-extrabold text-marine xl:text-kpi">{{ $category->name }}</h1>
                    @if ($category->exampleModels)
                        <p class="text-title-3 font-normal text-muted">{{ __(':example_models ou similaire', ['example_models' => $category->exampleModels]) }}</p>
                    @endif
                </header>

                <figure id="galerie" class="flex flex-col gap-3">
                    <div class="overflow-hidden rounded-xl border border-line bg-surface">
                        @if ($main !== null)
                            <div class="flex aspect-[16/10] w-full items-center justify-center bg-surface p-6">
                                <img src="{{ $main['url'] }}" alt="{{ $main['model'] ?? __('Catégorie :name', ['name' => $category->name]) }}" class="h-full w-full object-contain">
                            </div>
                        @else
                            <x-av.vehicle-image :kind="$category->illustration" format="card" :alt="__('Catégorie :name', ['name' => $category->name])" />
                        @endif
                    </div>
                    @if (count($gallery) > 1 || ($gallery !== [] && $category->photoUrl !== null))
                        <ul class="flex gap-2 overflow-x-auto pb-1" aria-label="{{ __('Modèles de la catégorie') }}">
                            @foreach ($gallery as $index => $item)
                                <li class="shrink-0">
                                    <a href="{{ route('client.category', ['code' => $category->code, 'photo' => $index]) }}#galerie" aria-label="{{ __('Voir :model', ['model' => $item['model']]) }}" @if ($photo === $index) aria-current="true" @endif
                                       @class(['flex h-16 w-24 items-center justify-center overflow-hidden rounded-md border-2 bg-surface p-1', 'border-lagon' => $photo === $index, 'border-line' => $photo !== $index])>
                                        <img src="{{ $item['url'] }}" alt="" class="h-full w-full object-contain" loading="lazy">
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <figcaption class="text-caption text-muted">{{ __('Photos non contractuelles : le modèle remis dépend des disponibilités de l\'agence, dans la même catégorie.') }}</figcaption>
                </figure>

                {{-- Téléphone et tablette : la carte de réservation vient en bas de page ; un raccourci y mène. --}}
                <div class="flex items-center justify-between gap-3 rounded-xl border border-line bg-surface p-4 xl:hidden">
                    <p class="flex flex-col">
                        <span class="text-caption text-muted">{{ __('dès, par jour') }}</span>
                        <span class="text-title-2 font-extrabold text-marine tabular-nums">{{ $f::money($category->fromDailyAmount) }}</span>
                    </p>
                    <a href="#reserver" class="flex h-11 shrink-0 items-center rounded-lg bg-lagon px-4 text-body font-semibold text-white">{{ $bookable ? __('Voir le prix exact') : __('Contacter l\'agence') }}</a>
                </div>

                <section aria-labelledby="caracteristiques" class="flex flex-col gap-3">
                    <h2 id="caracteristiques" class="font-display text-title-2 font-bold text-marine">{{ __('Caractéristiques') }}</h2>
                    <x-client.category-features :category="$category" :detailed="true" />
                </section>

                @if ($category->description)
                    <section aria-labelledby="presentation" class="flex flex-col gap-2">
                        <h2 id="presentation" class="font-display text-title-2 font-bold text-marine">{{ __('Pour qui ?') }}</h2>
                        <p class="max-w-3xl text-body text-ink-700">{{ $category->description }}</p>
                    </section>
                @endif

                <div class="grid gap-6 md:grid-cols-2">
                    @if ($included !== [])
                        <section aria-labelledby="inclus" class="flex flex-col gap-3">
                            <h2 id="inclus" class="font-display text-title-2 font-bold text-marine">{{ __('Inclus dans le prix') }}</h2>
                            <ul class="flex flex-col gap-2 rounded-xl border border-line bg-surface p-4">
                                @foreach ($included as $item)
                                    <li class="flex items-start gap-2 text-body text-ink-700"><x-filament::icon :icon="$icons::OutlinedCheck" class="mt-0.5 size-5 shrink-0 text-success" />{{ $item }}</li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    <section aria-labelledby="conditions" class="flex flex-col gap-3">
                        <h2 id="conditions" class="font-display text-title-2 font-bold text-marine">{{ __('Conditions de la catégorie') }}</h2>
                        <dl class="flex flex-col divide-y divide-line-soft rounded-xl border border-line bg-surface px-4 text-body">
                            @foreach (array_filter([
                                __('Âge minimum du conducteur') => __(':count ans', ['count' => $rules->minDriverAge]),
                                __('Ancienneté du permis') => $rules->minLicenseYears > 1 ? __(':count ans minimum', ['count' => $rules->minLicenseYears]) : ($rules->minLicenseYears === 1 ? __('1 an minimum') : null),
                                __('Caution') => $rules->depositAmount === null ? __('Montant fixé par l\'agence au départ') : $f::money($rules->depositAmount),
                                __('Franchise en cas de dommage') => $rules->insuranceExcessAmount === null ? null : $f::money($rules->insuranceExcessAmount),
                            ]) as $label => $value)
                                <div class="flex items-baseline justify-between gap-4 py-3">
                                    <dt class="text-muted">{{ $label }}</dt>
                                    <dd @class(['text-right font-semibold text-ink tabular-nums', 'whitespace-nowrap' => mb_strlen($value) <= 16])>{{ $value }}</dd>
                                </div>
                            @endforeach
                        </dl>
                        <a href="{{ route('client.terms') }}" class="inline-flex min-h-11 items-center self-start font-semibold text-lagon-700 underline underline-offset-2">{{ __('Conditions de location') }}</a>
                    </section>
                </div>

                <section aria-labelledby="prix" class="flex flex-col gap-3">
                    <h2 id="prix" class="font-display text-title-2 font-bold text-marine">{{ __('Prix par agence') }}</h2>
                    <ul class="flex flex-col divide-y divide-line-soft rounded-xl border border-line bg-surface px-4">
                        @foreach ($sheet->agencies as ['agency' => $agency, 'amount' => $amount])
                            @php($agencyPhone = \App\Domain\CustomerPortal\Pages\PublicPages::phoneHref($agency->phone))
                            <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                                <div class="flex min-w-0 flex-col">
                                    <a href="{{ route('client.agency', ['code' => $agency->code]) }}" class="inline-flex min-h-11 items-center text-body font-semibold text-lagon-700 underline underline-offset-2">{{ $agency->city }}</a>
                                    <span class="text-body">{{ __('à partir de') }}
                                        <strong class="font-extrabold whitespace-nowrap text-marine tabular-nums">{{ $f::money($amount) }}</strong>
                                        {{ __('/ jour') }}</span>
                                </div>
                                @if ($bookable)
                                    <a href="{{ route('client.home', ['agence' => $agency->code]) }}" aria-label="{{ __('Réserver à :city', ['city' => $agency->city]) }}"
                                       class="flex h-11 shrink-0 items-center rounded-lg border border-line-strong px-5 text-body font-semibold text-marine">{{ __('Réserver') }}</a>
                                @elseif ($agencyPhone !== null)
                                    <a href="{{ $agencyPhone }}" class="flex h-11 shrink-0 items-center rounded-lg border border-line-strong px-5 text-body font-semibold whitespace-nowrap text-marine tabular-nums">{{ __('Appeler :phone', ['phone' => $agency->phone]) }}</a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    <p class="text-caption text-muted">{{ $bookable ? __('Prix indicatifs hors taxes en basse saison ; le prix exact s\'affiche dans votre devis.') : __('Prix indicatifs hors taxes en basse saison ; l\'agence vous donne le prix exact.') }}</p>
                </section>
            </article>

            <div class="min-w-0 xl:col-span-4">
                <aside id="reserver" aria-label="{{ $bookable ? __('Réserver cette catégorie') : __('Prix de cette catégorie') }}" class="flex flex-col gap-4 rounded-xl border border-line bg-surface p-5 shadow-md xl:sticky xl:top-6">
                    <p class="flex items-baseline gap-2">
                        <span class="text-label text-muted">{{ __('dès') }}</span>
                        <strong class="font-display text-kpi font-extrabold text-marine tabular-nums">{{ $f::money($category->fromDailyAmount) }}</strong>
                        <span class="text-label text-muted">{{ __('/ jour HT') }}</span>
                    </p>
                    @if ($bookable)
                        <form method="GET" action="{{ route('client.results') }}" class="flex flex-col gap-4">
                            <fieldset class="flex flex-col gap-2">
                                <legend class="mb-2 text-label font-semibold text-ink-700">{{ __('Agence de départ') }}</legend>
                                <div class="grid grid-cols-2 gap-2">
                                    @foreach ($sheet->agencies as ['agency' => $agency])
                                        <label @class([
                                            'flex h-11 cursor-pointer items-center justify-center rounded-md border border-line-strong bg-surface px-1 text-body font-semibold text-ink',
                                            'has-[:checked]:border-marine has-[:checked]:bg-marine has-[:checked]:text-white',
                                            'has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-lagon',
                                        ])>
                                            <input type="radio" name="agence" value="{{ $agency->code }}" class="sr-only" @checked($loop->first) required>
                                            <span class="truncate">{{ $agency->city }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                            @foreach (['depart' => __('Départ'), 'retour' => __('Retour')] as $field => $label)
                                <div class="flex flex-col gap-2">
                                    <label for="categorie-{{ $field }}" class="text-label font-semibold text-ink-700">{{ $label }}</label>
                                    <input type="datetime-local" id="categorie-{{ $field }}" name="{{ $field }}" required step="900" value="{{ $dates[$field] }}"
                                           class="h-12 w-full min-w-0 rounded-md border border-line-strong bg-surface px-3 text-input font-semibold tabular-nums text-ink">
                                </div>
                            @endforeach
                            <button type="submit" class="flex h-12 items-center justify-center rounded-lg bg-lagon text-body font-semibold text-white hover:bg-lagon-700">{{ __('Voir le prix exact') }}</button>
                        </form>
                        <p class="flex items-center gap-2 rounded-md bg-cuivre-50 px-3 py-2 text-label text-cuivre-700">
                            <x-filament::icon :icon="$icons::OutlinedWallet" class="size-4 shrink-0" />{{ __('Rien à payer en ligne : vous réglez à l\'agence.') }}
                        </p>
                    @endif
                    <div class="grid grid-cols-2 gap-2">
                        @if ($phoneHref !== null)
                            <a href="{{ $phoneHref }}" class="flex h-11 items-center justify-center gap-2 rounded-md border border-line-strong text-label font-semibold text-marine tabular-nums">
                                <x-filament::icon :icon="$icons::OutlinedPhone" class="size-4" />{{ $first->phone }}
                            </a>
                        @endif
                        @if ($whatsapp !== null)
                            <a href="{{ $whatsapp['href'] }}" rel="noopener" class="flex h-11 items-center justify-center gap-2 rounded-md border border-line-strong text-label font-semibold text-marine">
                                <x-filament::icon :icon="$icons::OutlinedChatBubbleOvalLeftEllipsis" class="size-4" />{{ __('WhatsApp') }}
                            </a>
                        @endif
                    </div>
                </aside>
            </div>
        </div>

        @if ($related !== [])
            <section aria-labelledby="proches" class="flex flex-col gap-5">
                <h2 id="proches" class="font-display text-title-1 font-bold text-marine">{{ __('Catégories proches') }}</h2>
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3 xl:gap-5">
                    @foreach ($related as $item)
                        <x-client.category-card :category="$item" :url="route('client.category', ['code' => $item->code])" :cta="$bookable ? __('Réserver') : __('Voir')" class="w-full" />
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</x-client.layout>
