{{-- Mot de passe oublié (L-01) : code envoyé par e-mail ; même message, que l'adresse soit
     inscrite ou non. --}}
<x-client.layout :title="__('Mot de passe oublié')">
    <x-client.form-card :title="__('Mot de passe oublié')" :subtitle="__('Saisissez l\'adresse e-mail de votre compte : vous recevrez un code pour choisir un nouveau mot de passe.')">
        <form method="POST" action="{{ route('client.password.email') }}" class="flex flex-col gap-4 rounded-xl border border-line bg-surface p-4" novalidate>
            @csrf
            <x-client.human-check />
            <x-client.field name="email" :label="__('Adresse e-mail')" type="email" autocomplete="email" required />
            <x-av.button type="submit" size="xl" block>{{ __('Recevoir un code') }}</x-av.button>
        </form>
        <p class="text-body text-muted">{{ __('Compte créé avec un numéro de téléphone seulement : adressez-vous à votre agence, qui vérifie votre identité.') }}</p>
        <p class="text-center text-body"><a href="{{ route('client.login') }}" class="inline-flex min-h-11 items-center text-lagon-700 underline underline-offset-2">{{ __('Retour à la connexion') }}</a></p>
    </x-client.form-card>
</x-client.layout>
