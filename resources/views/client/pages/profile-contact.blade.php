{{-- C-Compte, « Coordonnées » › Modifier (L-03) : téléphone, adresse et ville de la fiche,
     enregistrés par App\Domain\CustomerPortal\Profile\MyProfile. L'e-mail du compte, identifiant
     de connexion vérifié, ne se change pas ici. --}}
<x-client.layout :title="__('Mes coordonnées')" :back="['url' => route('client.account'), 'label' => __('Mon compte')]">
    <x-client.form-card :title="__('Mes coordonnées')">
        <form method="POST" action="{{ route('client.account.contact.update') }}" class="flex flex-col gap-4 rounded-xl border border-line bg-surface p-4" novalidate>
            @csrf
            @method('PUT')
            @if ($email !== null)
                <p class="flex flex-col gap-0.5 text-body"><span class="text-label font-semibold text-ink-700">{{ __('Adresse e-mail') }}</span>
                    <span class="text-ink">{{ $email }}</span>
                    <span class="text-caption text-muted">{{ __('Votre identifiant de connexion ; pour la changer, adressez-vous à l\'agence.') }}</span></p>
            @endif
            <x-client.field name="phone" :label="__('Téléphone')" type="tel" inputmode="tel" autocomplete="tel" :value="$form['phone']" :hint="__('Par exemple 98 412 305')" required />
            <x-client.field name="address" :label="__('Adresse')" autocomplete="street-address" :value="$form['address']" maxlength="255" />
            <x-client.field name="city" :label="__('Ville')" autocomplete="address-level2" :value="$form['city']" maxlength="100" />
            <x-av.button type="submit" size="xl" block>{{ __('Enregistrer') }}</x-av.button>
        </form>
        <p class="text-center text-body"><a href="{{ route('client.account') }}" class="inline-flex min-h-11 items-center text-lagon-700 underline underline-offset-2">{{ __('Annuler') }}</a></p>
    </x-client.form-card>
</x-client.layout>
