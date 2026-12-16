{{-- C-Connexion, étape 3 « Déjà client d'une agence ? » (docs/ui/ecrans/18-espace-client.md, L-02).
     Même message qu'une fiche corresponde ou non (D112, écart à la maquette noté dans
     docs/espace_client/contenus_et_ecarts.md) ; règles : App\Domain\CustomerPortal\Accounts\AccountLinks. --}}
@php
    $onboarding = request()->query('etape') === '3';
    $status = $account->link_status;
@endphp
<x-client.layout :title="__('Déjà client d\'une agence ?')">
    <x-client.form-card :title="__('Déjà client d\'une agence ?')" :subtitle="$onboarding ? __('Étape 3 sur 3 · facultatif') : __('Facultatif')">
        @if ($onboarding)
            <div aria-hidden="true" class="grid grid-cols-3 gap-1.5">
                <span class="h-1 rounded-pill bg-lagon"></span>
                <span class="h-1 rounded-pill bg-lagon"></span>
                <span class="h-1 rounded-pill bg-lagon"></span>
            </div>
        @endif

        <div class="flex flex-col gap-4 rounded-xl border border-line bg-surface p-4">
            @if ($account->customer_id !== null)
                <x-av.alert tone="success" glyph="✓">
                    @if ($status === \App\Enums\CustomerLinkStatus::Verified)
                        <strong>{{ __('Votre compte est rattaché à votre fiche client.') }}</strong> {{ __('Vos locations et factures de l\'agence apparaissent dans votre espace.') }}
                    @else
                        <strong>{{ __('Votre compte est relié à votre fiche client') }}</strong>{{ __(', créée lors de votre première réservation en ligne.') }}
                    @endif
                </x-av.alert>
                <a href="{{ route('client.rentals') }}" class="flex h-13 items-center justify-center rounded-lg bg-lagon px-5 text-title-3 font-semibold text-white hover:bg-lagon-700">{{ __('Voir mes locations') }}</a>
            @elseif ($canRequest)
                <p class="text-body text-ink-700">{{ __('Vous avez déjà loué chez Aviator ? Indiquez votre pièce d\'identité ou votre permis pour retrouver vos locations et factures.') }}</p>
                @if ($status === \App\Enums\CustomerLinkStatus::Refused)
                    <x-av.alert tone="warning">{{ __('L\'agence n\'a pas pu rattacher votre compte. Vérifiez le numéro, ou présentez-vous à l\'agence avec votre pièce d\'identité.') }}</x-av.alert>
                @endif
                <form method="POST" action="{{ route('client.link.store', $onboarding ? ['etape' => 3] : []) }}" class="flex flex-col gap-4" novalidate>
                    @csrf
                    <x-client.field :name="\App\Domain\CustomerPortal\Accounts\AccountLinks::FIELD" :label="__('Numéro de CIN, passeport ou permis')"
                                    autocomplete="off" maxlength="64" required class="tabular-nums" />
                    <x-av.button type="submit" size="xl" block>{{ __('Retrouver mes locations') }}</x-av.button>
                </form>
            @else
                <p class="text-body text-ink-700">{{ __('Vous avez déjà loué chez Aviator ? Indiquez votre pièce d\'identité ou votre permis pour retrouver vos locations et factures.') }}</p>
                <x-av.alert tone="info" glyph="◆">
                    {{ __('Si une fiche correspond, l\'agence vérifie qu\'il s\'agit bien de vous avant de rattacher vos locations. Vous serez prévenu dans votre espace.') }}
                </x-av.alert>
                <x-av.button type="button" size="xl" block disabled>{{ __('✓ Demande de rattachement envoyée') }}</x-av.button>
            @endif
        </div>

        <a href="{{ route('client.account') }}" class="flex min-h-11 items-center justify-center text-body font-semibold text-lagon-700 underline underline-offset-2">
            {{ $canRequest ? __('Passer cette étape') : __('Accéder à mon espace') }}
        </a>
    </x-client.form-card>
</x-client.layout>
