{{-- Colonne « Utilisateur » de BO-Users : initiales dans un cercle, nom, e-mail. --}}
@php
    /** @var \App\Models\User $record */
    $record = $getRecord();
    $initials = collect(preg_split('/\s+/u', trim($record->name)) ?: [])
        ->filter()->take(2)->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
@endphp
<div class="flex items-center gap-3 px-3 py-2">
    <span aria-hidden="true" class="inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-marine text-caption font-semibold text-white">{{ $initials }}</span>
    <span class="min-w-0">
        <span class="block font-semibold text-ink">{{ $record->name }}</span>
        <span class="block break-all text-caption text-muted">{{ $record->email }}</span>
    </span>
</div>
