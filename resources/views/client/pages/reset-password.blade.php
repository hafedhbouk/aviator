{{-- Mot de passe oublié, étape 2 (L-01) : code reçu et nouveau mot de passe. --}}
<x-client.layout title="Nouveau mot de passe">
    <x-client.form-card title="Nouveau mot de passe" :subtitle="'Code envoyé à '.$email.', valable '.config('aviator.client.code_ttl_minutes').' minutes.'">
        <form method="POST" action="{{ route('client.password.update') }}" class="flex flex-col gap-4 rounded-xl border border-line bg-surface p-4" novalidate>
            @csrf
            <x-client.field name="code" label="Code reçu par e-mail" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required
                            class="text-center font-bold tracking-widest tabular-nums" />
            <x-client.password label="Nouveau mot de passe" autocomplete="new-password" :hint="config('aviator.client.password_min_length').' caractères ou plus'" />
            <x-client.password name="password_confirmation" label="Confirmez le mot de passe" autocomplete="new-password" />
            <x-av.button type="submit" size="xl" block>Changer le mot de passe</x-av.button>
        </form>
        <p class="text-center text-body"><a href="{{ route('client.password.request') }}" class="text-lagon-700 underline underline-offset-2">Demander un nouveau code</a></p>
    </x-client.form-card>
</x-client.layout>
