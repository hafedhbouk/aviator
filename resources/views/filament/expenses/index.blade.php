{{-- Dépenses et fournisseurs (BO-Depenses, docs/ui/ecrans/16) : barre de période (mois, trimestre, année), agence,
     fournisseur et total HT ; dépenses de la période (tableau Filament, annulation motivée) ; fournisseurs (G-05).
     Synthèses par nature et par véhicule (G-08) et export : lot L7. Points de rupture md et xl seulement (C35). --}}
@php
    /** @var \App\Filament\Resources\Expenses\Pages\ListExpenses $this */
    $summary = $this->summary();
    $suppliers = $this->supplierRows();
    $select = 'h-9 rounded-md border border-line-strong bg-surface px-3 text-body text-ink';
@endphp

<x-filament-panels::page>
    <section aria-label="Période et filtres" class="flex flex-wrap items-center gap-3 rounded-lg border border-line bg-surface px-4 py-3">
        <div role="tablist" aria-label="Période" class="inline-flex overflow-hidden rounded-md border border-line-strong">
            @foreach ($summary['segments'] as $kind => $label)
                <button type="button" role="tab" wire:click="setPeriod('{{ $kind }}')"
                        aria-selected="{{ $this->period === $kind ? 'true' : 'false' }}"
                        @class([
                            'inline-flex h-9 items-center px-4 text-label font-semibold',
                            'bg-marine text-white' => $this->period === $kind,
                            'bg-surface text-ink hover:bg-bg' => $this->period !== $kind,
                        ])>{{ $label }}</button>
            @endforeach
        </div>
        <label class="inline-flex items-center gap-2 text-label font-semibold text-ink-700">Mois
            <input type="month" wire:model.live="month" class="{{ $select }}">
        </label>
        <label class="inline-flex items-center gap-2 text-label font-semibold text-ink-700">Agence
            <select wire:model.live="agency" class="{{ $select }}">
                <option value="">Toutes</option>
                @foreach ($this->agencyOptions() as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <label class="inline-flex items-center gap-2 text-label font-semibold text-ink-700">Fournisseur
            <select wire:model.live="supplier" class="{{ $select }}">
                <option value="">Tous</option>
                @foreach ($this->supplierOptions() as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <p class="ms-auto text-body font-semibold text-ink tabular">
            Total HT · {{ $summary['label'] }} <span class="ms-1">{{ $summary['total'] }}</span>
        </p>
    </section>

    {{ $this->table }}

    <section class="av-card min-w-0 rounded-lg border border-line bg-surface">
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4">
            <h2 class="text-title-3 font-semibold text-ink">Fournisseurs (G-05)</h2>
            {{ $this->createSupplierAction }}
        </header>
        @forelse ($suppliers as $row)
            <div @class(['grid items-center gap-x-4 gap-y-1 px-5 py-3 md:grid-cols-[2fr_2fr_3fr_2fr_auto]', 'border-t border-line' => ! $loop->first])>
                <button type="button" wire:click="mountAction('editSupplier', @js(['supplier' => $row['id']]))"
                        class="text-start text-body font-semibold text-ink hover:underline">
                    {{ $row['name'] }}@unless ($row['active']) <span class="text-caption font-normal text-muted">(inactif)</span>@endunless
                </button>
                <span class="text-label text-ink-700 tabular">{{ $row['tax_id'] }}</span>
                <span class="text-label text-ink-700">{{ $row['contact'] }}</span>
                <span class="text-label text-muted">{{ $row['type'] }}</span>
                <strong class="text-body font-semibold text-ink tabular md:text-end">{{ $row['total'] }}</strong>
            </div>
        @empty
            <p class="px-5 py-4 text-body text-muted">Aucun fournisseur.</p>
        @endforelse
        <footer class="border-t border-line px-5 py-3 text-caption text-muted">Total HT des dépenses enregistrées sur la période · chaque dépense est rattachée à un seul mois (RG-17)</footer>
    </section>
</x-filament-panels::page>
