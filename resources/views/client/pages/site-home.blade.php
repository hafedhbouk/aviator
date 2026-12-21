{{-- Accueil du site public en pleine largeur (lot R2, D132 ; maquette docs/ui/site/maquettes/accueil.html).
     Servi par HomeController quand le site est ouvert ; site fermé, l'accueil de l'espace client
     (client.pages.home) reste en place. Aucun prix ni disponibilité calculé ici : catégories et
     prix viennent de PublicCatalogue (RG-18). Une section sans contenu publié n'est pas affichée.
     Engagements et chiffres clés : pages publiées par le super admin, chacune avec sa source
     interne, jamais affichée (D135). Avis clients publiés seulement (D134, lot R6).
     TODO(Q3) : interrupteur « Retour dans une autre agence », absent tant que Q3 est ouverte. --}}
@php
    $whatsapp = \App\Http\Client\SiteShell::whatsapp();
    $phone = \App\Http\Client\SiteShell::phone();
    $faqBlocks = $faq === null ? [] : array_slice($faq->blocks, 0, 5);
@endphp
<x-client.layout :title="__('Location de voitures')" :wide="true" :structured="\App\Http\Client\StructuredData::organization()"
                 :description="__('Location de voitures en Tunisie : catégories, prix et agences Aviator Rent Car (:cities).', ['cities' => implode(', ', $cities)])">
    <x-slot:banner>
        <section class="bg-marine">
            <div class="mx-auto grid max-w-7xl gap-8 px-4 pt-8 pb-8 xl:grid-cols-12 xl:gap-10 xl:px-10 xl:pt-16 xl:pb-12">
                <div class="flex flex-col gap-4 xl:col-span-7">
                    @if ($cities !== [])
                        <span class="text-caption font-bold uppercase tracking-widest text-cuivre-200">{{ implode(' · ', $cities) }}</span>
                    @endif
                    <h1 class="font-display text-kpi font-extrabold text-white xl:text-display">{{ $bookable ? __('Louez votre voiture en Tunisie, réglez à l\'agence au départ') : __('Votre voiture de location dans nos agences') }}</h1>
                    <p class="max-w-xl text-title-3 font-normal text-on-marine">{{ $bookable ? __('Un devis clair avant de réserver, aucun paiement en ligne.') : __('Appelez l\'agence de votre choix pour réserver.') }}</p>
                    @if ($heroPhoto !== null)
                        <img src="{{ $heroPhoto }}" alt="" class="mt-2 hidden max-h-80 w-full max-w-xl self-center object-contain xl:block">
                    @endif
                </div>

                <div class="xl:col-span-5 xl:self-start">
                    @if ($agency !== null && $bookable)
                        <form id="recherche" method="GET" action="{{ route('client.results') }}" aria-labelledby="recherche-titre"
                              class="flex flex-col gap-4 rounded-xl bg-surface p-5 shadow-lg xl:p-6">
                            <h2 id="recherche-titre" class="font-display text-title-2 font-bold text-marine">{{ __('Trouver un véhicule') }}</h2>
                            <fieldset class="flex flex-col gap-2">
                                <legend class="mb-2 text-label font-semibold text-ink-700">{{ __('Agence de départ') }}</legend>
                                <div class="grid gap-2" style="grid-template-columns: repeat({{ min(count($agencies), 4) }}, minmax(0, 1fr))">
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
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                @foreach (['depart' => __('Départ'), 'retour' => __('Retour')] as $field => $label)
                                    <div class="flex flex-col gap-2">
                                        <label for="recherche-{{ $field }}" class="text-label font-semibold text-ink-700">{{ $label }}</label>
                                        <input type="datetime-local" id="recherche-{{ $field }}" name="{{ $field }}" required step="900"
                                               value="{{ $dates[$field] }}"
                                               @error($field) aria-invalid="true" aria-describedby="recherche-{{ $field }}-erreur" @enderror
                                               @class([
                                                   'h-14 w-full min-w-0 rounded-md border bg-surface px-3 text-input font-semibold tabular-nums text-ink',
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
                            <button type="submit" class="flex h-13 items-center justify-center gap-2 rounded-lg bg-lagon text-title-3 font-semibold text-white hover:bg-lagon-700">
                                {{ __('Voir les véhicules disponibles') }}<x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedArrowRight" class="size-5" />
                            </button>
                            <p class="flex items-center gap-2 rounded-md bg-cuivre-50 px-3 py-2 text-label text-cuivre-700">
                                <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedWallet" class="size-4 shrink-0" />{{ __('Rien à payer maintenant : location et caution se règlent à l\'agence.') }}
                            </p>
                        </form>
                    @elseif ($agency !== null)
                        <section aria-labelledby="choix-agence" class="flex flex-col gap-4 rounded-xl bg-surface p-5 shadow-lg xl:p-6">
                            <h2 id="choix-agence" class="font-display text-title-2 font-bold text-marine">{{ __('Choisissez votre agence') }}</h2>
                            <nav aria-label="{{ __('Agences') }}" class="grid gap-2" style="grid-template-columns: repeat({{ min(count($agencies), 4) }}, minmax(0, 1fr))">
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
                </div>
            </div>
        </section>

        @if ($guarantees !== null && $guarantees->blocks !== [])
            <section aria-labelledby="engagements" class="border-b border-line bg-surface">
                <h2 id="engagements" class="sr-only">{{ $guarantees->title }}</h2>
                <ul class="mx-auto grid max-w-7xl grid-cols-1 gap-4 px-4 py-5 sm:grid-cols-2 xl:grid-cols-4 xl:gap-6 xl:px-10 xl:py-6">
                    @foreach ($guarantees->blocks as $block)
                        <li class="flex items-start gap-3">
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-pill bg-lagon-50 text-lagon-700"><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedCheckBadge" class="size-5" /></span>
                            <span class="flex flex-col"><strong class="text-body font-bold text-ink">{{ $block['title'] }}</strong><span class="text-label text-muted">{{ $block['text'] }}</span></span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </x-slot:banner>

    <div class="mx-auto flex w-full max-w-7xl flex-col gap-10 px-4 py-8 xl:gap-16 xl:px-10 xl:py-12">
        @if ($figures !== null && $figures->blocks !== [])
            <section aria-labelledby="chiffres">
                <h2 id="chiffres" class="sr-only">{{ $figures->title }}</h2>
                <dl @class(['grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-line bg-line', 'xl:grid-cols-4' => count($figures->blocks) === 4, 'xl:grid-cols-3' => count($figures->blocks) === 3])>
                    @foreach ($figures->blocks as $block)
                        <div class="flex flex-col-reverse items-center gap-1 bg-surface p-5 text-center">
                            <dt class="text-label text-muted">{{ $block['text'] }}</dt>
                            <dd class="font-display text-kpi font-extrabold text-marine tabular-nums">{{ $block['title'] }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endif

        @if ($agency !== null)
            <section aria-labelledby="categories" class="flex flex-col gap-5">
                <div class="flex flex-col gap-1">
                    <span class="text-caption font-bold uppercase tracking-widest text-lagon-700">{{ __('Notre flotte') }}</span>
                    <h2 id="categories" class="font-display text-title-1 font-bold text-marine">{{ __('Nos catégories à :city', ['city' => $agency->city]) }}</h2>
                </div>
                @if ($categories === [])
                    <p class="rounded-xl border border-line bg-surface p-4 text-body text-muted">{{ __('Aucune catégorie n\'est présentée pour l\'instant dans cette agence. Contactez l\'agence pour connaître ses véhicules.') }}</p>
                @else
                    {{-- Défilement au clavier sur téléphone : la bande est atteinte par Tab, puis défile avec les flèches. --}}
                    <div tabindex="0" role="region" aria-label="{{ __('Catégories de véhicules') }}" class="-mx-4 flex snap-x snap-mandatory scroll-px-4 gap-4 overflow-x-auto px-4 pb-1.5 md:mx-0 md:grid md:grid-cols-2 md:overflow-visible md:px-0 xl:grid-cols-4 xl:gap-5">
                        @foreach ($categories as $category)
                            <x-client.category-card :category="$category" :url="route('client.category', ['code' => $category->code])" class="md:w-auto" />
                        @endforeach
                    </div>
                    <div class="flex flex-col items-start gap-3 xl:flex-row xl:items-center xl:justify-between">
                        <p class="text-caption text-muted">{{ $bookable ? __('Prix indicatifs hors taxes en basse saison ; le prix exact s\'affiche dans votre devis.') : __('Prix indicatifs hors taxes en basse saison ; l\'agence vous donne le prix exact.') }}</p>
                        @if ($fleetUrl !== null)
                            <a href="{{ $fleetUrl }}" class="flex h-11 items-center gap-2 rounded-md border border-line-strong bg-surface px-5 text-body font-semibold text-marine">{{ __('Voir toute la flotte') }}<x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedArrowRight" class="size-4" /></a>
                        @endif
                    </div>
                @endif
            </section>
        @endif

        @if ($offers !== [])
            <section aria-labelledby="offres" class="flex flex-col gap-5">
                <h2 id="offres" class="font-display text-title-1 font-bold text-marine">{{ __('Offres du moment') }}</h2>
                <div class="grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3 xl:gap-5">
                    @foreach ($offers as $offer)
                        <x-client.site-offer :offer="$offer" />
                    @endforeach
                </div>
            </section>
        @endif

        @if ($highlights !== null && $highlights->blocks !== [])
            <section aria-labelledby="atouts" class="flex flex-col gap-5">
                <div class="flex flex-col gap-1">
                    <span class="text-caption font-bold uppercase tracking-widest text-lagon-700">{{ __('Pourquoi Aviator') }}</span>
                    <h2 id="atouts" class="font-display text-title-1 font-bold text-marine">{{ $highlights->title }}</h2>
                    @if ($highlights->intro)
                        <p class="max-w-3xl text-body text-muted">{{ $highlights->intro }}</p>
                    @endif
                </div>
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3 xl:gap-5">
                    @foreach ($highlights->blocks as $block)
                        <article class="flex flex-col gap-2 rounded-xl border border-line bg-surface p-5">
                            <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedSparkles" class="size-7 text-lagon" />
                            <h3 class="text-title-3 font-semibold text-ink">{{ $block['title'] }}</h3>
                            @php($text = \App\Domain\CustomerPortal\Pages\PublicText::parse($block['text']))
                            @if ($text !== null)
                                <x-client.public-text :text="$text" />
                            @endif
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($bookable)
            <section aria-labelledby="etapes" class="flex flex-col gap-5">
                <div class="flex flex-col gap-1 text-center">
                    <span class="text-caption font-bold uppercase tracking-widest text-lagon-700">{{ __('Simple et sans surprise') }}</span>
                    <h2 id="etapes" class="font-display text-title-1 font-bold text-marine">{{ __('Votre voiture en quatre étapes') }}</h2>
                </div>
                <ol class="grid gap-4 md:grid-cols-2 xl:grid-cols-4 xl:gap-5">
                    @foreach ([
                        [\Filament\Support\Icons\Heroicon::OutlinedCalendarDays, __('Choisissez dates et agence'), __('Seules les catégories disponibles s\'affichent.')],
                        [\Filament\Support\Icons\Heroicon::OutlinedDocumentText, __('Recevez votre devis'), __('Prix, options, caution demandée et conditions d\'annulation, avant de réserver.')],
                        [\Filament\Support\Icons\Heroicon::OutlinedCheckCircle, __('Réservez en ligne'), __('L\'agence confirme votre réservation et vous prévient.')],
                        [\Filament\Support\Icons\Heroicon::OutlinedKey, __('Réglez à l\'agence'), __('Location et caution se règlent au départ ; apportez votre permis et votre pièce d\'identité.')],
                    ] as [$icon, $step, $text])
                        <li class="flex flex-col gap-3 rounded-xl border border-line bg-surface p-5">
                            <span class="flex items-center justify-between">
                                <span aria-hidden="true" class="flex size-10 items-center justify-center rounded-pill bg-cuivre-50 text-title-3 font-bold text-cuivre-700">{{ $loop->iteration }}</span>
                                <x-filament::icon :icon="$icon" class="size-7 text-lagon" />
                            </span>
                            <strong class="text-title-3 text-ink">{{ $step }}</strong>
                            <span class="text-body text-muted">{{ $text }}</span>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif
    </div>

    @if ($services !== null && $services->blocks !== [])
        <section aria-labelledby="services" class="bg-surface">
            <div class="mx-auto flex max-w-7xl flex-col gap-5 px-4 py-10 xl:px-10 xl:py-16">
                <div class="flex flex-col gap-3 xl:flex-row xl:items-end xl:justify-between">
                    <div class="flex flex-col gap-1">
                        <span class="text-caption font-bold uppercase tracking-widest text-lagon-700">{{ __('Nos services') }}</span>
                        <h2 id="services" class="font-display text-title-1 font-bold text-marine">{{ $services->title }}</h2>
                    </div>
                    <a href="{{ route('client.services') }}" class="flex min-h-11 w-fit items-center gap-2 text-body font-semibold text-lagon-700">{{ __('Tous nos services') }}<x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedArrowRight" class="size-4" /></a>
                </div>
                <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4 xl:gap-5">
                    @foreach (array_slice($services->blocks, 0, 8) as $block)
                        <li class="flex flex-col gap-1 rounded-xl border border-line p-4 xl:p-5">
                            @if ($block['icon'] !== null)
                                <x-filament::icon :icon="$block['icon']->heroicon()" class="mb-1 size-7 text-lagon" />
                            @endif
                            <strong class="text-title-3 text-ink">{{ $block['title'] }}</strong>
                            <span class="line-clamp-2 text-label text-muted">{{ strtok($block['text'], "\n") }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    <div class="mx-auto flex w-full max-w-7xl flex-col gap-10 px-4 py-8 xl:gap-16 xl:px-10 xl:py-12">
        @if ($siteAgencies !== [])
            <section aria-labelledby="agences" class="flex flex-col gap-5">
                <div class="flex flex-col gap-1">
                    <span class="text-caption font-bold uppercase tracking-widest text-lagon-700">{{ __('Nos agences') }}</span>
                    <h2 id="agences" class="font-display text-title-1 font-bold text-marine">{{ __('Nos agences') }}</h2>
                </div>
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4 xl:gap-5">
                    @foreach ($siteAgencies as $siteAgency)
                        <x-client.agency-card :agency="$siteAgency" :detailed="false" :nested="true" :url="route('client.agency', ['code' => $siteAgency->code])" />
                    @endforeach
                </div>
                <a href="{{ route('client.agencies') }}" class="inline-flex min-h-11 items-center self-start font-semibold text-lagon-700 underline underline-offset-2">{{ __('Voir les horaires des agences') }}</a>
            </section>
        @endif

        @if ($testimonials !== [])
            <section aria-labelledby="avis" class="flex flex-col gap-5">
                <div class="flex flex-col gap-1">
                    <span class="text-caption font-bold uppercase tracking-widest text-lagon-700">{{ __('Ils nous ont fait confiance') }}</span>
                    <h2 id="avis" class="font-display text-title-1 font-bold text-marine">{{ __('Avis de nos clients') }}</h2>
                </div>
                <x-client.testimonials :testimonials="$testimonials" :wide="true" />
            </section>
        @endif

        @if ($faqBlocks !== [])
            <section aria-labelledby="faq" class="grid gap-6 xl:grid-cols-12 xl:gap-10">
                <div class="flex flex-col gap-3 xl:col-span-4">
                    <span class="text-caption font-bold uppercase tracking-widest text-lagon-700">{{ __('Bon à savoir') }}</span>
                    <h2 id="faq" class="font-display text-title-1 font-bold text-marine">{{ __('Questions fréquentes') }}</h2>
                    <a href="{{ route('client.faq') }}" class="flex min-h-11 w-fit items-center gap-2 text-body font-semibold text-lagon-700">{{ __('Toutes les questions') }}<x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedArrowRight" class="size-4" /></a>
                </div>
                <div class="flex flex-col gap-2 xl:col-span-8">
                    @foreach ($faqBlocks as $block)
                        <details class="group rounded-lg border border-line bg-surface">
                            <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 p-4 text-title-3 text-ink [&::-webkit-details-marker]:hidden">
                                {{ $block['title'] }}<x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedChevronDown" class="size-5 shrink-0 text-muted group-open:rotate-180" />
                            </summary>
                            @php($text = \App\Domain\CustomerPortal\Pages\PublicText::parse($block['text']))
                            @if ($text !== null)
                                <div class="px-4 pb-4 text-body text-muted"><x-client.public-text :text="$text" /></div>
                            @endif
                        </details>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($canRegister)
            <section aria-labelledby="compte" class="flex flex-col items-start gap-3 rounded-xl border border-line bg-surface p-5 xl:flex-row xl:items-center xl:justify-between xl:p-6">
                <div class="flex flex-col gap-1">
                    <h2 id="compte" class="font-display text-title-2 font-bold text-marine">{{ __('Créez votre compte') }}</h2>
                    <p class="text-body text-ink-700">{{ __('Retrouvez vos réservations, vos contrats et vos factures au même endroit.') }}</p>
                </div>
                <a href="{{ route('client.register') }}" class="flex h-12 items-center justify-center rounded-lg bg-lagon px-6 text-body font-semibold text-white hover:bg-lagon-700">{{ __('Créer mon compte') }}</a>
            </section>
        @endif

        @if ($bookable || $phone !== null || $whatsapp !== null)
            <section aria-labelledby="partir" class="flex flex-col items-start gap-4 rounded-xl bg-lagon-700 p-6 xl:flex-row xl:items-center xl:justify-between xl:p-10">
                <div class="flex flex-col gap-1">
                    <h2 id="partir" class="font-display text-title-1 font-bold text-white">{{ __('Prêt à partir ?') }}</h2>
                    <p class="text-title-3 font-normal text-lagon-50">{{ $bookable ? __('Réservez en deux minutes, ou parlez à une agence.') : __('Appelez une agence ou écrivez-nous.') }}</p>
                </div>
                <div class="flex w-full flex-col gap-3 sm:w-auto sm:flex-row">
                    @if ($bookable && $agency !== null)
                        <a href="#recherche" class="flex h-12 items-center justify-center rounded-lg bg-surface px-6 text-title-3 font-semibold text-lagon-700">{{ __('Réserver') }}</a>
                    @elseif ($phone !== null)
                        <a href="{{ $phone['href'] }}" class="flex h-12 items-center justify-center rounded-lg bg-surface px-6 text-title-3 font-semibold text-lagon-700 tabular-nums">{{ __('Appeler :phone', ['phone' => $phone['label']]) }}</a>
                    @endif
                    @if ($whatsapp !== null)
                        <a href="{{ $whatsapp['href'] }}" rel="noopener" class="flex h-12 items-center justify-center gap-2 rounded-lg border border-lagon-50 px-6 text-title-3 font-semibold text-white">
                            <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedChatBubbleOvalLeftEllipsis" class="size-5" />{{ __('WhatsApp') }}
                        </a>
                    @endif
                </div>
            </section>
        @endif
    </div>
</x-client.layout>
