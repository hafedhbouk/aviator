{{-- C-Compte, « Changer mon mot de passe » (L-01). --}}
<x-client.layout title="Changer mon mot de passe">
    <x-client.form-card title="Changer mon mot de passe">
        <form method="POST" action="{{ route('client.account.password.update') }}" class="flex flex-col gap-4 rounded-xl border border-line bg-surface p-4" novalidate>
            @csrf
            @method('PUT')
            <x-client.password name="current_password" label="Mot de passe actuel" />
            <x-client.password label="Nouveau mot de passe" autocomplete="new-password" :hint="config('aviator.client.password_min_length').' caractères ou plus'" />
            <x-client.password name="password_confirmation" label="Confirmez le mot de passe" autocomplete="new-password" />
            <x-av.button type="submit" size="xl" block>Changer le mot de passe</x-av.button>
        </form>
        <p class="text-center text-body"><a href="{{ route('client.account') }}" class="text-lagon-700 underline underline-offset-2">Retour à mon compte</a></p>
    </x-client.form-card>
</x-client.layout>
