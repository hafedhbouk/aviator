{{-- Filtres du tableau de bord (fiche UI 10, zone 1) : Mois, Année, Catégorie, Comparer à N-1.
     Pas de filtre d'agence : l'en-tête global affiche « Toutes agences » (décision C2).
     Smartphone : trois colonnes, libellé au-dessus de la liste ; à partir de sm, une ligne alignée à droite. --}}
@php
    /** @var \App\Filament\Pages\Dashboard $this */
    $label = 'flex min-w-0 flex-col gap-1 text-label text-ink-700 sm:flex-row sm:items-center sm:gap-1.5';
    $select = 'h-10 w-full min-w-0 rounded-md border border-line-strong bg-surface px-3 text-body font-semibold text-ink sm:w-auto';
@endphp
<section aria-label="Filtres" class="av-dashboard-filters -mt-4 grid grid-cols-3 items-end gap-2 sm:flex sm:flex-wrap sm:items-center sm:justify-end">
    <label class="{{ $label }}">Mois
        <select wire:model.live="month" class="{{ $select }}">
            @foreach ($this->monthOptions() as $value => $name)
                <option value="{{ $value }}">{{ $name }}</option>
            @endforeach
        </select>
    </label>
    <label class="{{ $label }}">Année
        <select wire:model.live="year" class="{{ $select }}">
            @foreach ($this->yearOptions() as $year)
                <option value="{{ $year }}">{{ $year }}</option>
            @endforeach
        </select>
    </label>
    <label class="{{ $label }}">Catégorie
        <select wire:model.live="category" class="{{ $select }} sm:max-w-40">
            <option value="">Toutes</option>
            @foreach ($this->categoryOptions() as $id => $name)
                <option value="{{ $id }}">{{ $name }}</option>
            @endforeach
        </select>
    </label>
    <label class="col-span-3 inline-flex min-h-10 items-center gap-2 px-1 text-body text-ink">
        <input type="checkbox" wire:model.live="compare" class="size-4.5 rounded-sm border-line-strong text-lagon-700">
        Comparer à N-1
    </label>
</section>
