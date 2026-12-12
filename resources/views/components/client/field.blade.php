{{-- Champ de formulaire de l'espace client (maquette C-Connexion) : libellé, champ de 50 px,
     aide et erreur annoncées au lecteur d'écran. --}}
@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null])
@php
    $id = 'champ-'.$name;
    $error = $errors->first($name);
    $describedBy = trim(($hint ? $id.'-aide ' : '').($error ? $id.'-erreur' : ''));
@endphp
<div class="flex flex-col gap-1.5">
    <label for="{{ $id }}" class="text-label font-semibold text-ink-700">{{ $label }}</label>
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
           @if ($type !== 'password') value="{{ old($name, $value) }}" @endif
           @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
           @if ($error) aria-invalid="true" @endif
           {{ $attributes->class([
               'h-12.5 w-full rounded-lg border bg-surface px-3 text-input text-ink',
               'focus:outline-2 focus:outline-offset-0 focus:outline-lagon',
               'border-danger' => $error,
               'border-line-strong' => ! $error,
           ]) }}>
    @if ($hint)
        <span id="{{ $id }}-aide" class="text-caption text-muted">{{ $hint }}</span>
    @endif
    @if ($error)
        <span id="{{ $id }}-erreur" class="text-caption font-semibold text-danger-700">{{ $error }}</span>
    @endif
</div>
