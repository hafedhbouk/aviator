{{-- « ★ Donner mon avis » depuis une location passée (C-Locations, L-19) : même carte que
     C-Messages, en page. --}}
<x-client.layout :title="__('Donner mon avis')" :back="['url' => route('client.rentals', ['onglet' => \App\Domain\CustomerPortal\Rentals\MyRentals::TAB_PAST]), 'label' => __('Mes locations')]">
    <section class="flex flex-col gap-3.5 px-4 py-4">
        <h1 class="font-display text-title-1 font-extrabold text-marine">{{ __('Donner mon avis') }}</h1>
        <x-client.review-form :card="$card" retour="locations" />
    </section>
</x-client.layout>
