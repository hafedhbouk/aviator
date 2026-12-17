{{-- Page d'une catégorie (D122, lot S3), sans maquette : composants et tokens de l'espace client.
     Contenus saisis par le siège (D121), conditions effectives (A-03), prix « à partir de » de
     chaque agence lus dans les grilles (StartingPrice), jamais calculés ici.
     TODO(Q43, Q45) : kilométrage et franchise affichés seulement s'ils sont saisis. --}}
@php
    $category = $sheet->category;
    $rules = $sheet->rules;
    $f = \App\Support\Ui\Format::class;
@endphp
<x-client.layout :title="__('Location :name', ['name' => $category->name])" :canonical="route('client.category', ['code' => $category->code])" :image="$category->photoUrl"
                 :description="__('Location :name chez Aviator Rent Car : modèles, équipements, conditions et prix par agence.', ['name' => $category->name])">
    <article class="flex flex-col gap-5 px-4 py-4">
        <a href="{{ route('client.home') }}#categories" class="inline-flex min-h-11 items-center self-start font-semibold text-lagon-700 underline underline-offset-2">{{ __('Toutes nos catégories') }}</a>

        <div class="overflow-hidden rounded-xl border border-line bg-surface">
            <x-av.vehicle-image :kind="$category->illustration" :photo="$category->photoUrl" format="card" :alt="__('Catégorie :name', ['name' => $category->name])" />
            <div class="flex flex-col gap-2 p-3.5">
                <h1 class="font-display text-title-1 font-extrabold text-marine">{{ $category->name }}</h1>
                @if ($category->exampleModels)
                    <p class="text-body text-muted">{{ __(':example_models ou similaire', ['example_models' => $category->exampleModels]) }}</p>
                @endif
                @if ($category->equipment !== [])
                    <ul class="flex flex-wrap gap-1.5" aria-label="{{ __('Équipements') }}">
                        @foreach ($category->equipment as $item)
                            <li class="rounded-sm bg-bg px-2 py-0.5 text-caption text-ink-700">{{ $item }}</li>
                        @endforeach
                    </ul>
                @endif
                @if ($category->description)
                    <p class="text-body text-ink-700">{{ $category->description }}</p>
                @endif
            </div>
        </div>

        <section aria-labelledby="prix" class="flex flex-col gap-3">
            <h2 id="prix" class="font-display text-title-2 font-bold text-marine">{{ __('Prix par agence') }}</h2>
            <ul class="flex flex-col divide-y divide-line-soft rounded-xl border border-line bg-surface px-3.5">
                @foreach ($sheet->agencies as ['agency' => $agency, 'amount' => $amount])
                    @php($phoneHref = \App\Domain\CustomerPortal\Pages\PublicPages::phoneHref($agency->phone))
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div class="flex min-w-0 flex-col">
                            <a href="{{ route('client.agency', ['code' => $agency->code]) }}" class="inline-flex min-h-11 items-center text-body font-semibold text-lagon-700 underline underline-offset-2">{{ $agency->city }}</a>
                            <span class="text-body">{{ __('à partir de') }}
                                <strong class="font-extrabold whitespace-nowrap text-marine tabular-nums">{{ $f::money($amount) }}</strong>
                                {{ __('/ jour') }}</span>
                        </div>
                        @if ($bookable)
                            <a href="{{ route('client.home', ['agence' => $agency->code]) }}" aria-label="{{ __('Réserver à :city', ['city' => $agency->city]) }}"
                               class="flex h-12 shrink-0 items-center rounded-lg bg-lagon px-5 text-body font-semibold text-white hover:bg-lagon-700">{{ __('Réserver') }}</a>
                        @elseif ($phoneHref !== null)
                            <a href="{{ $phoneHref }}" class="flex h-12 shrink-0 items-center rounded-lg bg-lagon px-5 text-body font-semibold whitespace-nowrap text-white tabular-nums hover:bg-lagon-700">{{ __('Appeler :phone', ['phone' => $agency->phone]) }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
            <p class="text-caption text-muted">{{ $bookable ? __('Prix indicatifs hors taxes en basse saison ; le prix exact s\'affiche dans votre devis.') : __('Prix indicatifs hors taxes en basse saison ; l\'agence vous donne le prix exact.') }}</p>
        </section>

        <section aria-labelledby="conditions" class="flex flex-col gap-3">
            <h2 id="conditions" class="font-display text-title-2 font-bold text-marine">{{ __('Conditions de la catégorie') }}</h2>
            <dl class="flex flex-col divide-y divide-line-soft rounded-xl border border-line bg-surface px-3.5 text-body">
                @foreach (array_filter([
                    __('Âge minimum du conducteur') => __(':count ans', ['count' => $rules->minDriverAge]),
                    __('Ancienneté du permis') => $rules->minLicenseYears > 1 ? __(':count ans minimum', ['count' => $rules->minLicenseYears]) : ($rules->minLicenseYears === 1 ? __('1 an minimum') : null),
                    __('Caution') => $rules->depositAmount === null ? __('Montant fixé par l\'agence au départ') : $f::money($rules->depositAmount),
                    __('Kilométrage inclus') => $rules->includedKmPerDay === null ? null : __(':count km par jour', ['count' => $rules->includedKmPerDay]),
                    __('Kilomètre supplémentaire') => $rules->includedKmPerDay === null || $rules->extraKmAmount === null ? null : $f::money($rules->extraKmAmount),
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
    </article>
</x-client.layout>
