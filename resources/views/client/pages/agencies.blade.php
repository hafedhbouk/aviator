{{-- Agences et horaires (L-23, lot L16) : agences actives du paramétrage (A-02), lieux de départ
     et de retour, horaires. Aucune carte ni service étranger intégré (D123). --}}
<x-client.layout :title="__('Agences et horaires')" :description="__('Adresses, téléphones et horaires des agences Aviator Rent Car.')">
    <section class="flex flex-col gap-3.5 px-4 py-4">
        <h1 class="font-display text-title-1 font-extrabold text-marine">{{ __('Agences et horaires') }}</h1>
        @forelse ($agencies as $agency)
            <x-client.agency-card :agency="$agency" :url="$siteOpen ? route('client.agency', ['code' => $agency->code]) : null" />
        @empty
            <x-av.state kind="empty" :title="__('Aucune agence pour le moment')" class="rounded-xl border border-line bg-surface" />
        @endforelse
    </section>
</x-client.layout>
