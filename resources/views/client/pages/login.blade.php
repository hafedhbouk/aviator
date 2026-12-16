{{-- C-Connexion, connexion (L-01) : e-mail ou téléphone et mot de passe ; message unique en
     cas d'échec ; verrouillage après échecs. --}}
<x-client.layout :title="__('Connexion')">
    <x-client.form-card :title="__('Connexion')" :subtitle="__('Pour réserver et suivre vos locations.')">
        <form method="POST" action="{{ route('client.login.store') }}" class="flex flex-col gap-4 rounded-xl border border-line bg-surface p-4" novalidate>
            @csrf
            <x-client.human-check />
            <x-client.field name="login" :label="__('Adresse e-mail ou téléphone')" autocomplete="username" required />
            <x-client.password />
            <x-av.button type="submit" size="xl" block>{{ __('Se connecter') }}</x-av.button>
        </form>
        <p class="text-center text-body text-ink-700">
            <a href="{{ route('client.password.request') }}" class="inline-flex min-h-11 items-center text-lagon-700 underline underline-offset-2">{{ __('Mot de passe oublié') }}</a>
            {{ __('· Pas encore de compte ?') }} <a href="{{ route('client.register') }}" class="inline-flex min-h-11 items-center font-semibold text-lagon-700 underline underline-offset-2">{{ __('Créer mon compte') }}</a>
        </p>
    </x-client.form-card>
</x-client.layout>
