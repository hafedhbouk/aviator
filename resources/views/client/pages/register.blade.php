{{-- C-Connexion, étape 1 (L-01) : création du compte par e-mail ou téléphone.
     Fermée tant que les conditions et la confidentialité ne sont pas publiées (Q23, D121).
     Liens vers les textes publiés (L-23, lot L16), ouverts dans un nouvel onglet pour garder la saisie. --}}
<x-client.layout :title="__('Créer mon compte')">
    <x-client.form-card :title="__('Créer mon compte')" :subtitle="__('Pour réserver et suivre vos locations.')">
        @if (! $open)
            <x-av.state kind="empty" :title="__('Création de compte bientôt ouverte')">
                {{ __('La création de compte en ligne ouvre prochainement. En attendant, nos agences vous accueillent et prennent vos réservations par téléphone.') }}
            </x-av.state>
        @else
            <div aria-hidden="true" class="grid grid-cols-3 gap-1.5">
                <span class="h-1 rounded-pill bg-lagon"></span>
                <span class="h-1 rounded-pill bg-line"></span>
                <span class="h-1 rounded-pill bg-line"></span>
            </div>

            <nav aria-label="{{ __('Identifiant') }}" class="grid grid-cols-2 rounded-lg bg-disabled p-0.75">
                @foreach ([false => [__('E-mail'), route('client.register')], true => [__('Téléphone'), route('client.register', ['mode' => 'telephone'])]] as $isPhone => [$label, $url])
                    <a href="{{ $url }}" @if ($phone === (bool) $isPhone) aria-current="page" @endif
                       @class([
                           'flex h-11 items-center justify-center rounded-md text-body font-semibold',
                           'bg-surface text-ink shadow-sm' => $phone === (bool) $isPhone,
                           'text-ink-700' => $phone !== (bool) $isPhone,
                       ])>{{ $label }}</a>
                @endforeach
            </nav>

            <form method="POST" action="{{ route('client.register.store') }}" class="flex flex-col gap-4 rounded-xl border border-line bg-surface p-4" novalidate>
                @csrf
                <x-client.human-check />
                @if ($phone)
                    <input type="hidden" name="mode" value="telephone">
                @endif
                <x-client.field name="name" :label="__('Nom et prénom')" autocomplete="name" required />
                @if ($phone)
                    <x-client.field name="phone" :label="__('Téléphone')" type="tel" autocomplete="tel" inputmode="tel" required
                                    :hint="__('Aviator n\'envoie pas de SMS : votre numéro sera confirmé par l\'agence lors de votre premier passage. L\'inscription par e-mail est recommandée.')" />
                @else
                    <x-client.field name="email" :label="__('Adresse e-mail')" type="email" autocomplete="email" required />
                @endif
                <x-client.password autocomplete="new-password" :hint="__(':count caractères ou plus', ['count' => config('aviator.client.password_min_length')])" />

                <div class="flex flex-col gap-1">
                    <label class="flex items-start gap-3 text-body text-ink">
                        <input type="checkbox" name="terms" value="1" @checked(old('terms')) class="mt-0.5 size-6 shrink-0 rounded-sm accent-lagon">
                        <span>{{ __('J\'accepte les conditions de réservation en ligne et la politique de confidentialité') }}</span>
                    </label>
                    <span class="pl-9 text-label">
                        <a href="{{ route('client.terms') }}" target="_blank" class="inline-flex min-h-11 items-center text-lagon-700 underline underline-offset-2">{{ __('Lire les conditions') }}</a>
                        · <a href="{{ route('client.privacy') }}" target="_blank" class="inline-flex min-h-11 items-center text-lagon-700 underline underline-offset-2">{{ __('Lire la politique de confidentialité') }}</a>
                    </span>
                    @error('terms')
                        <span class="text-caption font-semibold text-danger-700">{{ $message }}</span>
                    @enderror
                </div>

                <x-av.button type="submit" size="xl" block>{{ __('Créer mon compte') }}</x-av.button>
            </form>
        @endif
        <p class="text-center text-body text-ink-700">
            {{ __('Déjà un compte ?') }} <a href="{{ route('client.login') }}" class="inline-flex min-h-11 items-center font-semibold text-lagon-700 underline underline-offset-2">{{ __('Se connecter') }}</a>
            · <a href="{{ route('client.password.request') }}" class="inline-flex min-h-11 items-center text-lagon-700 underline underline-offset-2">{{ __('Mot de passe oublié') }}</a>
        </p>
    </x-client.form-card>
</x-client.layout>
