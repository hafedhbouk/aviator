{{-- Mot de passe de l'espace client (maquette C-Connexion) : bouton « Afficher » dans le champ
     (resources/js/client.js), aide sous le champ. --}}
@props(['name' => 'password', 'label' => __('Mot de passe'), 'hint' => null, 'autocomplete' => 'current-password'])
@php
    $id = 'champ-'.$name;
    $error = $errors->first($name);
    $describedBy = trim(($hint ? $id.'-aide ' : '').($error ? $id.'-erreur' : ''));
@endphp
<div class="flex flex-col gap-1.5">
    <label for="{{ $id }}" class="text-label font-semibold text-ink-700">{{ $label }}</label>
    <div class="relative">
        <input id="{{ $id }}" name="{{ $name }}" type="password" autocomplete="{{ $autocomplete }}" required
               @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
               @if ($error) aria-invalid="true" @endif
               @class([
                   'h-12.5 w-full rounded-lg border bg-surface pr-24 pl-3 text-input text-ink',
                   'focus:outline-2 focus:outline-offset-0 focus:outline-lagon',
                   'border-danger' => $error,
                   'border-line-strong' => ! $error,
               ])>
        <button type="button" data-toggle-password="{{ $id }}" aria-pressed="false" aria-controls="{{ $id }}"
                class="absolute inset-y-0 right-0 px-3 text-label font-semibold text-lagon-700">{{ __('Afficher') }}</button>
    </div>
    @if ($hint)
        <span id="{{ $id }}-aide" class="text-caption text-success-700">● {{ $hint }}</span>
    @endif
    @if ($error)
        <span id="{{ $id }}-erreur" class="text-caption font-semibold text-danger-700">{{ $error }}</span>
    @endif
</div>
