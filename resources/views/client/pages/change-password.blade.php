{{-- C-Compte, « Changer mon mot de passe » (L-01). --}}
<x-client.layout :title="__('Changer mon mot de passe')">
    <x-client.form-card :title="__('Changer mon mot de passe')">
        <form method="POST" action="{{ route('client.account.password.update') }}" class="flex flex-col gap-4 rounded-xl border border-line bg-surface p-4" novalidate>
            @csrf
            @method('PUT')
            <x-client.password name="current_password" :label="__('Mot de passe actuel')" />
            <x-client.password :label="__('Nouveau mot de passe')" autocomplete="new-password" :hint="__(':count caractères ou plus', ['count' => config('aviator.client.password_min_length')])" />
            <x-client.password name="password_confirmation" :label="__('Confirmez le mot de passe')" autocomplete="new-password" />
            <x-av.button type="submit" size="xl" block>{{ __('Changer le mot de passe') }}</x-av.button>
        </form>
        <p class="text-center text-body"><a href="{{ route('client.account') }}" class="inline-flex min-h-11 items-center text-lagon-700 underline underline-offset-2">{{ __('Retour à mon compte') }}</a></p>
    </x-client.form-card>
</x-client.layout>
