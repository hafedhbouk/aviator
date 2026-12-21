{{-- Tarifs du site public (lot R4, plan docs/plans/site_public_refonte.md §3). Prix « dès » de chaque
     catégorie dans chaque agence, lus dans les grilles par PublicCatalogue::priceTable (StartingPrice),
     jamais calculés ici : plus bas prix journalier hors taxes des saisons à venir, toutes durées ;
     le devis donne le prix exact (RG-18). Case vide : catégorie non proposée dans l'agence. --}}
@php
    $f = \App\Support\Ui\Format::class;
    $icons = \Filament\Support\Icons\Heroicon::class;
@endphp
<x-client.layout :title="__('Tarifs de location')" :wide="true" :canonical="route('client.prices')"
                 :description="__('Tarifs de location de voitures Aviator Rent Car : prix par jour de chaque catégorie, dans chaque agence.')">
    <x-slot:banner>
        <section class="border-b border-line bg-surface">
            <div class="mx-auto flex max-w-7xl flex-col gap-3 px-4 py-6 xl:px-10 xl:py-10">
                <nav aria-label="{{ __('Fil d\'Ariane') }}" class="flex items-center gap-2 text-label text-muted">
                    <a href="{{ route('client.home') }}" class="inline-flex min-h-11 items-center text-lagon-700">{{ __('Accueil') }}</a>
                    <span aria-hidden="true">›</span>
                    <span aria-current="page">{{ __('Tarifs') }}</span>
                </nav>
                <h1 class="font-display text-title-1 font-extrabold text-marine xl:text-kpi">{{ __('Tarifs de location') }}</h1>
                <p class="max-w-3xl text-body text-ink-700">{{ __('Prix par jour hors taxes, à partir de : le plus bas des saisons à venir, pour la durée de location la plus avantageuse. Votre devis donne le prix exact de vos dates, options et taxes comprises.') }}</p>
            </div>
        </section>
    </x-slot:banner>

    <div class="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-6 xl:px-10 xl:py-10">
        @if ($rows === [])
            <p class="rounded-xl border border-line bg-surface p-5 text-body text-ink-700">{{ __('Aucun tarif n\'est publié pour l\'instant. Contactez une agence pour connaître ses prix.') }}</p>
        @else
            {{-- Téléphone : une carte par catégorie ; tablette et ordinateur : le tableau, qui défile au clavier
                 s'il dépasse (zone atteinte par Tab, puis flèches). --}}
            <ul class="flex flex-col gap-3 md:hidden">
                @foreach ($rows as ['category' => $category, 'prices' => $prices])
                    <li class="rounded-xl border border-line bg-surface p-4">
                        <a href="{{ route('client.category', ['code' => $category->code]) }}" class="inline-flex min-h-11 flex-col justify-center">
                            <span class="font-semibold text-marine underline underline-offset-2">{{ $category->name }}</span>
                            @if ($category->exampleModels)
                                <span class="text-caption text-muted">{{ __(':example_models ou similaire', ['example_models' => $category->exampleModels]) }}</span>
                            @endif
                        </a>
                        <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-2 border-t border-line-soft pt-3">
                            @foreach ($agencies as $agency)
                                <div class="flex flex-col">
                                    <dt class="text-caption text-muted">{{ $agency->city }}</dt>
                                    <dd class="text-body tabular-nums">
                                        @if (isset($prices[$agency->code]))
                                            {{ __('dès') }} <strong class="font-extrabold text-marine">{{ $f::money($prices[$agency->code]) }}</strong>
                                        @else
                                            {{ __('Non proposée') }}
                                        @endif
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    </li>
                @endforeach
            </ul>
            <div tabindex="0" role="region" aria-labelledby="tarifs" class="relative hidden overflow-x-auto rounded-xl border border-line bg-surface md:block">
                <table class="w-full min-w-max text-body">
                    <caption id="tarifs" class="sr-only">{{ __('Prix par jour hors taxes, à partir de, par catégorie et par agence') }}</caption>
                    <thead>
                        <tr class="border-b border-line bg-bg text-left">
                            <th scope="col" class="px-4 py-3 text-label font-semibold text-ink-700">{{ __('Catégorie') }}</th>
                            @foreach ($agencies as $agency)
                                <th scope="col" class="px-4 py-3 text-right text-label font-semibold text-ink-700">
                                    <a href="{{ route('client.agency', ['code' => $agency->code]) }}" class="inline-flex min-h-11 items-center text-lagon-700 underline underline-offset-2">{{ $agency->city }}</a>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line-soft">
                        @foreach ($rows as ['category' => $category, 'prices' => $prices])
                            <tr>
                                <th scope="row" class="px-4 py-3 text-left font-normal">
                                    <a href="{{ route('client.category', ['code' => $category->code]) }}" class="inline-flex min-h-11 flex-col justify-center">
                                        <span class="font-semibold text-marine underline underline-offset-2">{{ $category->name }}</span>
                                        @if ($category->exampleModels)
                                            <span class="text-caption text-muted">{{ __(':example_models ou similaire', ['example_models' => $category->exampleModels]) }}</span>
                                        @endif
                                    </a>
                                </th>
                                @foreach ($agencies as $agency)
                                    <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap">
                                        @if (isset($prices[$agency->code]))
                                            <span class="text-caption text-muted">{{ __('dès') }}</span>
                                            <strong class="font-extrabold text-marine">{{ $f::money($prices[$agency->code]) }}</strong>
                                        @else
                                            <span class="text-muted" aria-hidden="true">—</span><span class="sr-only">{{ __('Non proposée dans cette agence') }}</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <ul class="flex flex-col gap-2 text-label text-muted">
                <li class="flex items-start gap-2"><x-filament::icon :icon="$icons::OutlinedInformationCircle" class="mt-0.5 size-4 shrink-0" />{{ __('Le prix par jour peut varier selon la durée de location et la saison : le prix affiché est le plus bas.') }}</li>
                <li class="flex items-start gap-2"><x-filament::icon :icon="$icons::OutlinedInformationCircle" class="mt-0.5 size-4 shrink-0" />{{ __('Les options et les taxes s\'ajoutent dans le devis ; la caution y est indiquée à part.') }}</li>
                <li class="flex items-start gap-2"><x-filament::icon :icon="$icons::OutlinedInformationCircle" class="mt-0.5 size-4 shrink-0" />{{ __('Aucun paiement en ligne : tout se règle à l\'agence au départ.') }}</li>
            </ul>
        @endif

        <div class="flex flex-col items-start gap-3 rounded-xl bg-lagon-700 p-6 xl:flex-row xl:items-center xl:justify-between">
            <div class="flex flex-col gap-1">
                <strong class="font-display text-title-2 text-white">{{ $bookable ? __('Le prix exact pour vos dates') : __('Un prix pour vos dates ?') }}</strong>
                <p class="text-body text-lagon-50">{{ $bookable ? __('Choisissez l\'agence et les dates : le devis s\'affiche avant de réserver.') : __('Appelez l\'agence de votre choix : elle vous donne le prix exact.') }}</p>
            </div>
            <a href="{{ $bookable ? route('client.home').'#recherche' : route('client.agencies') }}" class="flex h-12 shrink-0 items-center rounded-lg bg-surface px-6 text-body font-semibold text-lagon-700">{{ $bookable ? __('Obtenir un devis') : __('Voir les agences') }}</a>
        </div>
    </div>
</x-client.layout>
