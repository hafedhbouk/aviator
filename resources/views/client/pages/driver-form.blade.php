{{-- C-Compte, « Conducteurs supplémentaires » › Ajouter ou Modifier (L-03) : contrôles du
     comptoir (âge, ancienneté et validité du permis) par App\Domain\CustomerPortal\Profile\MyDrivers.
     Le numéro de permis n'est jamais réaffiché : vide en modification = inchangé. --}}
@php
    /** @var \App\Domain\CustomerPortal\Profile\DriverForm $form */
    $editing = $form->publicId !== null;
    $title = $editing ? 'Modifier le conducteur' : 'Ajouter un conducteur';
@endphp
<x-client.layout :title="$title" :back="['url' => route('client.account'), 'label' => 'Mon compte']">
    <x-client.form-card :title="$title" subtitle="Le conducteur doit avoir {{ $settings->min_driver_age }} ans au moins et un permis de {{ $settings->min_license_years }} an(s) au moins. L'agence vérifie le permis avant le départ.">
        <form method="POST" action="{{ $editing ? route('client.account.drivers.update', ['driver' => $form->publicId]) : route('client.account.drivers.store') }}"
              class="flex flex-col gap-4 rounded-xl border border-line bg-surface p-4" novalidate>
            @csrf
            @if ($editing)
                @method('PUT')
            @endif
            <x-client.field name="first_name" label="Prénom" autocomplete="off" :value="$form->values['first_name']" maxlength="100" required />
            <x-client.field name="last_name" label="Nom" autocomplete="off" :value="$form->values['last_name']" maxlength="100" required />
            <x-client.field name="birth_date" label="Date de naissance" type="date" :value="$form->values['birth_date']" required />
            <x-client.field name="license_number" label="Numéro de permis" autocomplete="off" maxlength="64" class="tabular-nums"
                            :hint="$editing ? 'Laissez vide pour garder le numéro enregistré.' : null" :required="! $editing" />
            <x-client.field name="license_issued_on" label="Date d'obtention du permis" type="date" :value="$form->values['license_issued_on']" required />
            <x-client.field name="license_expires_on" label="Fin de validité du permis" type="date" :value="$form->values['license_expires_on']" hint="Facultatif pour un ancien permis sans échéance" />
            <x-client.field name="license_country" label="Pays du permis" :value="$form->values['license_country']" maxlength="2" hint="Deux lettres, par exemple TN" class="uppercase" />
            <x-av.button type="submit" size="xl" block>{{ $editing ? 'Enregistrer' : 'Ajouter le conducteur' }}</x-av.button>
        </form>
        @if ($editing)
            <form method="POST" action="{{ route('client.account.drivers.destroy', ['driver' => $form->publicId]) }}" class="text-center">
                @csrf
                @method('DELETE')
                <x-av.button type="submit" variant="link" class="text-danger-700">Retirer ce conducteur</x-av.button>
            </form>
        @endif
        <p class="text-center text-body"><a href="{{ route('client.account') }}" class="text-lagon-700 underline underline-offset-2">Annuler</a></p>
    </x-client.form-card>
</x-client.layout>
