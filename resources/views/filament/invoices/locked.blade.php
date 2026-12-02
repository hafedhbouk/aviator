{{-- Bandeau de la facture validée (BO-Facture-Detail, zone 2, RG-06). --}}
@php
    /** @var \App\Models\Invoice $record */
    $record = $getRecord();
@endphp
@if ($record->status->isLocked())
    <x-av.alert tone="neutral" glyph="▣" :title="$record->type->label().' validée, verrouillée.'">
        Elle ne peut être ni modifiée ni supprimée ; toute correction passe par un avoir lié (RG-06).
    </x-av.alert>
@else
    <x-av.alert tone="info" title="Brouillon sans numéro définitif.">
        Le numéro, la TVA et le timbre sont attribués à la validation, dans la série continue et sans trou (RG-07).
    </x-av.alert>
@endif
