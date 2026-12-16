{{-- C-Compte, « Conducteurs supplémentaires » › Ajouter ou Modifier (L-03) : contrôles du
     comptoir (âge, ancienneté et validité du permis) par App\Domain\CustomerPortal\Profile\MyDrivers.
     Le numéro de permis n'est jamais réaffiché : vide en modification = inchangé. --}}
@php
    /** @var \App\Domain\CustomerPortal\Profile\DriverForm $form */
    $editing = $form->publicId !== null;
    $title = $editing ? __('Modifier le conducteur') : __('Ajouter un conducteur');
@endphp
<x-client.layout :title="$title" :back="['url' => route('client.account'), 'label' => __('Mon compte')]">
    <x-client.form-card :title="$title" :subtitle="__('Le conducteur doit avoir :min_driver_age ans au moins et un permis de :min_license_years an(s) au moins. L\'agence vérifie le permis avant le départ.', ['min_driver_age' => $settings->min_driver_age, 'min_license_years' => $settings->min_license_years])">
        <form method="POST" action="{{ $editing ? route('client.account.drivers.update', ['driver' => $form->publicId]) : route('client.account.drivers.store') }}"
              class="flex flex-col gap-4 rounded-xl border border-line bg-surface p-4" novalidate>
            @csrf
            @if ($editing)
                @method('PUT')
            @endif
            <x-client.field name="first_name" :label="__('Prénom')" autocomplete="off" :value="$form->values['first_name']" maxlength="100" required />
            <x-client.field name="last_name" :label="__('Nom')" autocomplete="off" :value="$form->values['last_name']" maxlength="100" required />
            <x-client.field name="birth_date" :label="__('Date de naissance')" type="date" :value="$form->values['birth_date']" required />
            <x-client.field name="license_number" :label="__('Numéro de permis')" autocomplete="off" maxlength="64" class="tabular-nums"
                            :hint="$editing ? __('Laissez vide pour garder le numéro enregistré.') : null" :required="! $editing" />
            <x-client.field name="license_issued_on" :label="__('Date d\'obtention du permis')" type="date" :value="$form->values['license_issued_on']" required />
            <x-client.field name="license_expires_on" :label="__('Fin de validité du permis')" type="date" :value="$form->values['license_expires_on']" :hint="__('Facultatif pour un ancien permis sans échéance')" />
            <x-client.field name="license_country" :label="__('Pays du permis')" :value="$form->values['license_country']" maxlength="2" :hint="__('Deux lettres, par exemple TN')" class="uppercase" />
            <x-av.button type="submit" size="xl" block>{{ $editing ? __('Enregistrer') : __('Ajouter le conducteur') }}</x-av.button>
        </form>
        @if ($editing)
            <form method="POST" action="{{ route('client.account.drivers.destroy', ['driver' => $form->publicId]) }}" class="text-center">
                @csrf
                @method('DELETE')
                <x-av.button type="submit" variant="link" class="text-danger-700">{{ __('Retirer ce conducteur') }}</x-av.button>
            </form>
        @endif
        <p class="text-center text-body"><a href="{{ route('client.account') }}" class="inline-flex min-h-11 items-center text-lagon-700 underline underline-offset-2">{{ __('Annuler') }}</a></p>
    </x-client.form-card>
</x-client.layout>
