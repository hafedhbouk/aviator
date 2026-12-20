{{-- C-Accueil (docs/ui/ecrans/18-espace-client.md) : bandeau, carte de recherche, catégories de
     l'agence choisie (L-06), « Comment ça marche ».
     L'agence se choisit dans la carte de recherche (GET ?agence=CODE) ; aucun prix n'est calculé
     ici : catégories et prix viennent de App\Domain\CustomerPortal\Catalogue\PublicCatalogue.
     La recherche (agence, départ, retour) s'envoie à C-Resultats ; changer d'agence recharge
     l'accueil en gardant les dates.
     Site public ouvert (D122, lot S2) : atouts, offres du moment, agences, création de compte ;
     une section vide n'est pas affichée.
     Site public ouvert seul (D126, bookable faux) : ni recherche ni réservation ; choix de
     l'agence et son téléphone.
     TODO(Q3) : interrupteur « Retour dans une autre agence », absent tant que Q3 est ouverte. --}}
<x-client.layout :title="__('Location de voitures')" :structured="\App\Http\Client\StructuredData::organization()"
                 :description="__('Location de voitures en Tunisie : catégories, prix et agences Aviator Rent Car (:cities).', ['cities' => implode(', ', $cities)])">
    <x-slot:banner>
        <section @class(['bg-marine pt-5.5', 'pb-18' => $agency !== null && $bookable, 'pb-8' => $agency === null || ! $bookable])>
            <div class="mx-auto flex w-full max-w-3xl flex-col gap-2 px-4">
                @if ($cities !== [])
                    <span class="text-caption font-bold tracking-widest text-cuivre-200">{{ mb_strtoupper(implode(' · ', $cities)) }}</span>
                @endif
                <h1 class="font-display text-kpi font-extrabold text-white">{{ $bookable ? __('Votre voiture de location, réservée en 2 minutes') : __('Votre voiture de location dans nos agences') }}</h1>
                <p class="text-body text-on-marine">{{ $bookable ? __('Aucun paiement en ligne : vous réglez à l\'agence, au départ.') : __('Appelez l\'agence de votre choix pour réserver.') }}</p>
            </div>
        </section>
    </x-slot:banner>

    @if ($agency !== null && ! $bookable)
        <section aria-labelledby="choix-agence" class="flex flex-col gap-3 px-4 pt-4">
            <h2 id="choix-agence" class="font-display text-title-2 font-bold text-marine">{{ __('Choisissez votre agence') }}</h2>
            <nav aria-label="{{ __('Agences') }}" class="grid gap-1.5" style="grid-template-columns: repeat({{ min(count($agencies), 4) }}, minmax(0, 1fr))">
                @foreach ($agencies as $option)
                    <a href="{{ route('client.home', ['agence' => $option->code]) }}" @if ($option->code === $agency->code) aria-current="true" @endif
                       @class([
                           'flex h-11 items-center justify-center rounded-md border px-1 text-body font-semibold',
                           'border-marine bg-marine text-white' => $option->code === $agency->code,
                           'border-line-strong bg-surface text-ink' => $option->code !== $agency->code,
                       ])><span class="truncate">{{ $option->city }}</span></a>
                @endforeach
            </nav>
            @if ($phoneHref !== null)
                <a href="{{ $phoneHref }}" class="flex h-13 items-center justify-center rounded-lg bg-lagon text-title-3 font-semibold text-white tabular-nums hover:bg-lagon-700">{{ __('Appeler :phone', ['phone' => $agency->phone]) }}</a>
            @endif
        </section>
    @endif

    @if ($agency !== null && $bookable)
        <form id="recherche" method="GET" action="{{ route('client.results') }}" aria-label="{{ __('Rechercher un véhicule') }}"
              class="relative mx-4 -mt-13.5 flex flex-col gap-3.5 rounded-xl bg-surface p-4 shadow-lg">
            <fieldset class="flex flex-col gap-1.5">
                <legend class="mb-1.5 text-label font-semibold text-ink-700">{{ __('Agence de départ') }}</legend>
                <div class="grid gap-1.5" style="grid-template-columns: repeat({{ min(count($agencies), 4) }}, minmax(0, 1fr))">
                    @foreach ($agencies as $option)
                        <label @class([
                            'flex h-11 cursor-pointer items-center justify-center rounded-md border px-1 text-body font-semibold',
                            'has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-lagon',
                            'border-marine bg-marine text-white' => $option->code === $agency->code,
                            'border-line-strong bg-surface text-ink' => $option->code !== $agency->code,
                        ])>
                            <input type="radio" name="agence" value="{{ $option->code }}" class="sr-only" data-autosubmit="{{ route('client.home') }}"
                                   @checked($option->code === $agency->code)>
                            <span class="truncate">{{ $option->city }}</span>
                        </label>
                    @endforeach
                </div>
                @error('agence')
                    <p class="text-label text-danger">{{ $message }}</p>
                @enderror
            </fieldset>
            <noscript>
                <button type="submit" formaction="{{ route('client.home') }}" class="flex h-12 w-full items-center justify-center rounded-lg border border-line-strong text-body font-semibold text-marine">{{ __('Afficher les catégories de l\'agence') }}</button>
            </noscript>
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                @foreach (['depart' => __('Départ'), 'retour' => __('Retour')] as $field => $label)
                    <div class="flex flex-col gap-1.5">
                        <label for="recherche-{{ $field }}" class="text-label font-semibold text-ink-700">{{ $label }}</label>
                        <input type="datetime-local" id="recherche-{{ $field }}" name="{{ $field }}" required step="900"
                               value="{{ $dates[$field] }}"
                               @error($field) aria-invalid="true" aria-describedby="recherche-{{ $field }}-erreur" @enderror
                               @class([
                                   'h-14 w-full min-w-0 rounded-md border bg-surface px-2.5 text-input font-semibold tabular-nums text-ink',
                                   'focus-within:outline-2 focus-within:outline-offset-0 focus-within:outline-lagon',
                                   'border-danger' => $errors->has($field),
                                   'border-line-strong' => ! $errors->has($field),
                               ])>
                        @error($field)
                            <p id="recherche-{{ $field }}-erreur" class="text-label text-danger">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach
            </div>
            <button type="submit" class="flex h-13 items-center justify-center rounded-lg bg-lagon text-title-3 font-semibold text-white hover:bg-lagon-700">{{ __('Voir les véhicules disponibles') }}</button>
        </form>
    @endif

    @if ($highlights !== null)
        <x-client.site-highlights :content="$highlights" />
    @endif

    @if ($agency !== null)
        <section aria-labelledby="categories" class="flex flex-col gap-3 px-4 pt-6 last:pb-6">
            <div class="flex items-baseline justify-between gap-3">
                <h2 id="categories" class="font-display text-title-2 font-bold text-marine">{{ __('Nos catégories à :city', ['city' => $agency->city]) }}</h2>
                @if ($categories !== [])
                    <span class="shrink-0 text-caption text-muted">{{ count($categories) > 1 ? __(':count catégories', ['count' => count($categories)]) : __(':count catégorie', ['count' => count($categories)]) }}</span>
                @endif
            </div>
            @if ($categories === [])
                <p class="rounded-xl border border-line bg-surface p-4 text-body text-muted">{{ __('Aucune catégorie n\'est présentée pour l\'instant dans cette agence. Contactez l\'agence pour connaître ses véhicules.') }}</p>
            @else
                {{-- Défilement au clavier (L19) : la bande est atteinte par Tab, puis défile avec les flèches. --}}
                <div tabindex="0" role="region" aria-label="{{ __('Catégories de véhicules') }}" class="-mx-4 flex snap-x snap-mandatory scroll-px-4 gap-3 overflow-x-auto px-4 pb-1.5 md:mx-0 md:grid md:grid-cols-4 md:overflow-visible md:px-0">
                    @foreach ($categories as $category)
                        <x-client.category-card :category="$category" :url="$siteOpen ? route('client.category', ['code' => $category->code]) : null" class="md:w-auto" />
                    @endforeach
                </div>
                <p class="text-caption text-muted">{{ $bookable ? __('Prix indicatifs hors taxes en basse saison ; le prix exact s\'affiche dans votre devis.') : __('Prix indicatifs hors taxes en basse saison ; l\'agence vous donne le prix exact.') }}</p>
            @endif
        </section>
    @endif

    @if ($offers !== [])
        <section aria-labelledby="offres" class="flex flex-col gap-3 px-4 pt-6 last:pb-6">
            <h2 id="offres" class="font-display text-title-2 font-bold text-marine">{{ __('Offres du moment') }}</h2>
            <div class="grid items-start gap-3 sm:grid-cols-2">
                @foreach ($offers as $offer)
                    <x-client.site-offer :offer="$offer" />
                @endforeach
            </div>
        </section>
    @endif

    @if ($bookable)
        <section aria-labelledby="etapes" class="px-4 pt-6 last:pb-6">
            <h2 id="etapes" class="sr-only">{{ __('Comment ça marche') }}</h2>
            <ol class="flex flex-col gap-3 rounded-xl border border-line bg-surface p-4">
                @foreach ([
                    [__('Choisissez dates et agence'), __('Seules les catégories disponibles s\'affichent.')],
                    [__('Recevez votre devis'), __('Prix, options, caution demandée et conditions d\'annulation, avant de réserver.')],
                    [__('Réglez à l\'agence'), __('Location et caution se règlent au départ ; apportez votre permis et votre pièce d\'identité.')],
                ] as [$step, $text])
                    <li class="flex gap-3">
                        <span aria-hidden="true" class="flex size-7 shrink-0 items-center justify-center rounded-pill bg-cuivre-50 text-label font-bold text-cuivre-700">{{ $loop->iteration }}</span>
                        <span class="flex flex-col">
                            <strong class="text-body font-bold text-ink">{{ $step }}</strong>
                            <span class="text-body text-muted">{{ $text }}</span>
                        </span>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    @if ($siteAgencies !== [])
        <section aria-labelledby="agences" class="flex flex-col gap-3 px-4 pt-6 last:pb-6">
            <h2 id="agences" class="font-display text-title-2 font-bold text-marine">{{ __('Nos agences') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($siteAgencies as $siteAgency)
                    <x-client.agency-card :agency="$siteAgency" :detailed="false" :nested="true" :url="route('client.agency', ['code' => $siteAgency->code])" />
                @endforeach
            </div>
            <a href="{{ route('client.agencies') }}" class="inline-flex min-h-11 items-center self-start font-semibold text-lagon-700 underline underline-offset-2">{{ __('Voir les horaires des agences') }}</a>
        </section>
    @endif

    @if ($canRegister)
        <section aria-labelledby="compte" class="px-4 pt-6 last:pb-6">
            <div class="flex flex-col gap-3 rounded-xl border border-line bg-surface p-4">
                <h2 id="compte" class="font-display text-title-2 font-bold text-marine">{{ __('Créez votre compte') }}</h2>
                <p class="text-body text-ink-700">{{ __('Retrouvez vos réservations, vos contrats et vos factures au même endroit.') }}</p>
                <a href="{{ route('client.register') }}" class="flex h-12 items-center justify-center rounded-lg bg-lagon text-body font-semibold text-white hover:bg-lagon-700">{{ __('Créer mon compte') }}</a>
            </div>
        </section>
    @endif
</x-client.layout>
