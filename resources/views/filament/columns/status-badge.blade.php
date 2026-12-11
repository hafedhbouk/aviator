{{-- Colonne de tableau : pastille d'un statut (App\Support\Ui\PresentsStatus), glyphe + libellé. --}}
@php($status = $getState())
@if ($status instanceof \App\Support\Ui\PresentsStatus)
    <div class="px-3 py-2"><x-av.badge :status="$status" /></div>
@endif
