{{-- Après la demande de suppression (L-05, lot L17) : compte fermé, session terminée. --}}
<x-client.layout :title="__('Compte fermé')">
    <section class="flex flex-col gap-3.5 px-4 py-6">
        <x-av.state page kind="success" :title="__('Votre compte est fermé')" class="rounded-xl border border-line bg-surface">
            {{ __('Votre demande de suppression est enregistrée. Aviator efface vos données dans les :days jours ; vos factures et contrats sont conservés pendant la durée légale.', ['days' => $days]) }}
        </x-av.state>
        <a href="{{ route('client.home') }}" class="inline-flex min-h-11 items-center self-center font-semibold text-lagon-700 underline underline-offset-2">{{ __('Retour à l\'accueil') }}</a>
    </section>
</x-client.layout>
