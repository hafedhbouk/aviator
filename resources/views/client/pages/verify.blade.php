{{-- C-Connexion, étape 2 (L-01) : code à 6 chiffres reçu par e-mail. --}}
<x-client.layout :title="__('Vérifiez votre e-mail')">
    <x-client.form-card :title="__('Vérifiez votre e-mail')" :subtitle="__('Saisissez le code à 6 chiffres envoyé à :email. Il est valable :minutes minutes.', ['email' => $email, 'minutes' => config('aviator.client.code_ttl_minutes')])">
        <div aria-hidden="true" class="grid grid-cols-3 gap-1.5">
            <span class="h-1 rounded-pill bg-lagon"></span>
            <span class="h-1 rounded-pill bg-lagon"></span>
            <span class="h-1 rounded-pill bg-line"></span>
        </div>
        <form method="POST" action="{{ route('client.verification.verify') }}" class="flex flex-col gap-4 rounded-xl border border-line bg-surface p-4" novalidate>
            @csrf
            <x-client.field name="code" :label="__('Code de vérification')" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required
                            class="text-center font-bold tracking-widest tabular-nums" />
            <x-av.button type="submit" size="xl" block>{{ __('Vérifier') }}</x-av.button>
        </form>
        <form method="POST" action="{{ route('client.verification.resend') }}" class="text-center">
            @csrf
            <x-av.button type="submit" variant="link">{{ __('Renvoyer le code') }}</x-av.button>
        </form>
    </x-client.form-card>
</x-client.layout>
