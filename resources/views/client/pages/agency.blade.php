{{-- Page d'une agence (D122, lot S3), sans maquette : coordonnées, lieux et horaires (A-02),
     catégories proposées avec leur prix « à partir de » (PublicCatalogue). Aucune carte (D123). --}}
<x-client.layout :title="__('Location de voitures à :city', ['city' => $agency->city])" :canonical="route('client.agency', ['code' => $agency->code])"
                 :description="__('Louer une voiture à :city : adresse, horaires, téléphone et catégories de l\'agence Aviator Rent Car.', ['city' => $agency->city])"
                 :structured="\App\Http\Client\StructuredData::agency($agency)">
    <div class="flex flex-col gap-4 px-4 py-4">
        <a href="{{ route('client.agencies') }}" class="inline-flex min-h-11 items-center self-start font-semibold text-lagon-700 underline underline-offset-2">{{ __('Toutes nos agences') }}</a>
        <h1 class="font-display text-title-1 font-extrabold text-marine">{{ __('Location de voitures à :city', ['city' => $agency->city]) }}</h1>
        <x-client.agency-card :agency="$agency" />
        @if ($bookable)
            <a href="{{ route('client.home', ['agence' => $agency->code]) }}" class="flex h-13 items-center justify-center rounded-lg bg-lagon text-title-3 font-semibold text-white hover:bg-lagon-700">{{ __('Réserver à :city', ['city' => $agency->city]) }}</a>
        @elseif ($agency->phoneHref !== null)
            <a href="{{ $agency->phoneHref }}" class="flex h-13 items-center justify-center rounded-lg bg-lagon text-title-3 font-semibold text-white tabular-nums hover:bg-lagon-700">{{ __('Appeler :phone', ['phone' => $agency->phone]) }}</a>
        @endif

        <section aria-labelledby="categories" class="flex flex-col gap-3 pt-2">
            <h2 id="categories" class="font-display text-title-2 font-bold text-marine">{{ __('Nos catégories à :city', ['city' => $agency->city]) }}</h2>
            @if ($categories === [])
                <p class="rounded-xl border border-line bg-surface p-4 text-body text-muted">{{ __('Aucune catégorie n\'est présentée pour l\'instant dans cette agence. Contactez l\'agence pour connaître ses véhicules.') }}</p>
            @else
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ($categories as $category)
                        <x-client.category-card :category="$category" :url="route('client.category', ['code' => $category->code])" class="w-full" />
                    @endforeach
                </div>
                <p class="text-caption text-muted">{{ $bookable ? __('Prix indicatifs hors taxes en basse saison ; le prix exact s\'affiche dans votre devis.') : __('Prix indicatifs hors taxes en basse saison ; l\'agence vous donne le prix exact.') }}</p>
            @endif
        </section>
    </div>
</x-client.layout>
