{{-- Page d'une agence (D122, lot S3 ; refaite en pleine largeur au lot R5) : bandeau avec adresse,
     « Réserver » ou téléphone, lieux de remise et horaires (A-02), catégories proposées avec leur
     prix « à partir de » (PublicCatalogue, jamais calculé ici). Aucune carte (D123). --}}
<x-client.layout :title="__('Location de voitures à :city', ['city' => $agency->city])" :wide="true" :canonical="route('client.agency', ['code' => $agency->code])"
                 :description="__('Louer une voiture à :city : adresse, horaires, téléphone et catégories de l\'agence Aviator Rent Car.', ['city' => $agency->city])"
                 :structured="\App\Http\Client\StructuredData::agency($agency)">
    <x-slot:banner>
        <section class="border-b border-line bg-surface">
            <div class="mx-auto flex max-w-7xl flex-col gap-3 px-4 py-6 xl:px-10 xl:py-10">
                <nav aria-label="{{ __('Fil d\'Ariane') }}" class="flex flex-wrap items-center gap-2 text-label text-muted">
                    <a href="{{ route('client.home') }}" class="inline-flex min-h-11 items-center text-lagon-700">{{ __('Accueil') }}</a>
                    <span aria-hidden="true">›</span>
                    <a href="{{ route('client.agencies') }}" class="inline-flex min-h-11 items-center text-lagon-700">{{ __('Nos agences') }}</a>
                    <span aria-hidden="true">›</span>
                    <span aria-current="page">{{ $agency->city }}</span>
                </nav>
                <h1 class="font-display text-title-1 font-extrabold text-marine xl:text-kpi">{{ __('Location de voitures à :city', ['city' => $agency->city]) }}</h1>
                @if ($agency->address)
                    <p class="flex items-start gap-2 text-body text-ink-700">
                        <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedMapPin" class="mt-0.5 size-5 shrink-0 text-lagon" />{{ $agency->address }}
                    </p>
                @endif
                <div class="flex flex-col gap-3 pt-1 sm:flex-row">
                    @if ($bookable)
                        <a href="{{ route('client.home', ['agence' => $agency->code]) }}" class="flex h-12 items-center justify-center rounded-lg bg-lagon px-6 text-title-3 font-semibold text-white hover:bg-lagon-700">{{ __('Réserver à :city', ['city' => $agency->city]) }}</a>
                    @endif
                    @if ($agency->phoneHref !== null)
                        <a href="{{ $agency->phoneHref }}" @class(['flex h-12 items-center justify-center gap-2 rounded-lg px-6 text-title-3 font-semibold tabular-nums', 'border border-line-strong bg-surface text-marine' => $bookable, 'bg-lagon text-white hover:bg-lagon-700' => ! $bookable])>
                            <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedPhone" class="size-5" />{{ __('Appeler :phone', ['phone' => $agency->phone]) }}
                        </a>
                    @endif
                </div>
            </div>
        </section>
    </x-slot:banner>

    <div class="mx-auto grid w-full max-w-7xl gap-8 px-4 py-8 xl:grid-cols-[minmax(0,1fr)_22rem] xl:gap-10 xl:px-10 xl:py-12">
        <aside aria-labelledby="horaires" class="flex min-w-0 flex-col gap-3 xl:order-2">
            <h2 id="horaires" class="flex min-h-11 items-center font-display text-title-2 font-bold text-marine">{{ __('Lieux et horaires') }}</h2>
            <x-client.agency-card :agency="$agency" :nested="true" />
        </aside>

        <section aria-labelledby="categories" class="flex min-w-0 flex-col gap-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <h2 id="categories" class="flex min-h-11 items-center font-display text-title-2 font-bold text-marine">{{ __('Nos catégories à :city', ['city' => $agency->city]) }}</h2>
                @if ($categories !== [])
                    <a href="{{ route('client.vehicles', ['agence' => $agency->code]) }}" class="flex min-h-11 w-fit items-center gap-2 text-body font-semibold text-lagon-700">{{ __('Comparer les véhicules') }}<x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedArrowRight" class="size-4" /></a>
                @endif
            </div>
            @if ($categories === [])
                <p class="rounded-xl border border-line bg-surface p-5 text-body text-muted">{{ __('Aucune catégorie n\'est présentée pour l\'instant dans cette agence. Contactez l\'agence pour connaître ses véhicules.') }}</p>
            @else
                <div class="grid gap-4 md:grid-cols-2 xl:gap-5">
                    @foreach ($categories as $category)
                        <x-client.category-card :category="$category" :url="route('client.category', ['code' => $category->code])" :cta="$bookable ? __('Réserver') : __('Voir')" class="w-full" />
                    @endforeach
                </div>
                <p class="text-caption text-muted">{{ $bookable ? __('Prix indicatifs hors taxes en basse saison ; le prix exact s\'affiche dans votre devis.') : __('Prix indicatifs hors taxes en basse saison ; l\'agence vous donne le prix exact.') }}</p>
            @endif
        </section>
    </div>
</x-client.layout>
