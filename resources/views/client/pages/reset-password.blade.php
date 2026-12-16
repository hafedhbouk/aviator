{{-- Mot de passe oublié, étape 2 (L-01) : code reçu et nouveau mot de passe. --}}
<x-client.layout :title="__('Nouveau mot de passe')">
    <x-client.form-card :title="__('Nouveau mot de passe')" :subtitle="__('Code envoyé à :email, valable :minutes minutes.', ['email' => $email, 'minutes' => config('aviator.client.code_ttl_minutes')])">
        <form method="POST" action="{{ route('client.password.update') }}" class="flex flex-col gap-4 rounded-xl border border-line bg-surface p-4" novalidate>
            @csrf
            <x-client.field name="code" :label="__('Code reçu par e-mail')" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required
                            class="text-center font-bold tracking-widest tabular-nums" />
            <x-client.password :label="__('Nouveau mot de passe')" autocomplete="new-password" :hint="__(':count caractères ou plus', ['count' => config('aviator.client.password_min_length')])" />
            <x-client.password name="password_confirmation" :label="__('Confirmez le mot de passe')" autocomplete="new-password" />
            <x-av.button type="submit" size="xl" block>{{ __('Changer le mot de passe') }}</x-av.button>
        </form>
        <p class="text-center text-body"><a href="{{ route('client.password.request') }}" class="inline-flex min-h-11 items-center text-lagon-700 underline underline-offset-2">{{ __('Demander un nouveau code') }}</a></p>
    </x-client.form-card>
</x-client.layout>
