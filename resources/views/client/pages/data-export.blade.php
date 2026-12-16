{{-- C-Compte, « Télécharger mes données » (L-05, D119, lot L17) : mot de passe saisi de nouveau,
     fichier téléchargé tout de suite (aucun lien par e-mail). --}}
<x-client.layout :title="__('Télécharger mes données')" :back="['url' => route('client.account'), 'label' => __('Mon compte')]">
    <x-client.form-card :title="__('Télécharger mes données')"
                        :subtitle="__('Votre compte, votre fiche client, vos conducteurs, réservations, contrats, factures, cautions, messages et avis. Fichier à conserver en lieu sûr.')">
        <form method="POST" action="{{ route('client.data.export') }}" class="flex flex-col gap-4 rounded-xl border border-line bg-surface p-4" novalidate>
            @csrf
            <x-client.password :label="__('Votre mot de passe')" :hint="__('Pour vérifier qu\'il s\'agit bien de vous.')" />
            <x-av.button type="submit" name="format" value="pdf" size="xl" block>{{ __('Télécharger en PDF') }}</x-av.button>
            <x-av.button type="submit" name="format" value="json" variant="secondary" size="xl" block>{{ __('Télécharger en JSON') }}</x-av.button>
        </form>
        <p class="text-center text-body"><a href="{{ route('client.account') }}" class="inline-flex min-h-11 items-center text-lagon-700 underline underline-offset-2">{{ __('Retour à mon compte') }}</a></p>
    </x-client.form-card>
</x-client.layout>
