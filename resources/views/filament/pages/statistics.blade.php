{{-- « Statistiques » : coque commune (fiche UI 17) : onglets, barre de filtres (Période, Agence,
     Catégorie, Véhicule, Financement, « Comparer à N-1 »), « Calculé le … » et « Recalculer » (D79),
     puis l'onglet. Données : App\Domain\Statistics\StatisticsBoard ; mise en forme :
     App\Support\Ui\StatisticsView. Utilisateur d'agence : « Activité et agences » seul (D83). --}}
@php
    /** @var \App\Filament\Pages\StatisticsPage $this */
    $current = $this->currentTab();
    $data = $this->data();
    $period = $this->statisticsPeriod();
    $computedAt = $this->computedAt();
    $select = 'h-10 min-w-0 flex-1 sm:flex-none rounded-md border border-line-strong bg-surface px-3 text-body text-ink';
@endphp

<x-filament-panels::page>
    <div role="tablist" aria-label="Onglets des statistiques" class="-mt-2 flex gap-1 overflow-x-auto border-b border-line">
        @foreach ($this->tabs() as $tab)
            <button type="button" role="tab" wire:click="$set('tab', '{{ $tab->value }}')"
                aria-selected="{{ $tab === $current ? 'true' : 'false' }}"
                @class([
                    'shrink-0 border-b-2 px-3.5 py-2.5 text-body transition duration-150 ease-out focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-lagon',
                    'border-lagon font-semibold text-lagon-700' => $tab === $current,
                    'border-transparent text-ink-700 hover:text-ink' => $tab !== $current,
                ])>{{ $tab->label() }}</button>
        @endforeach
    </div>

    <section aria-label="Filtres" class="av-stats-filters flex flex-wrap items-center gap-2 rounded-lg border border-line bg-surface px-4 py-3">
        <label class="flex w-full min-w-0 items-center gap-1.5 text-label text-ink-700 sm:w-auto">Période
            <select wire:model.live="period" class="{{ $select }} sm:max-w-56 font-semibold">
                @foreach ($this->periodOptions() as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex w-full min-w-0 items-center gap-1.5 text-label text-ink-700 sm:w-auto">Agence
            <select wire:model.live="agency" class="{{ $select }} sm:max-w-36">
                <option value="">{{ auth()->user()?->canActOnAllAgencies() ? 'Toutes' : 'Mes agences' }}</option>
                @foreach ($this->agencyOptions() as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex w-full min-w-0 items-center gap-1.5 text-label text-ink-700 sm:w-auto">Catégorie
            <select wire:model.live="category" class="{{ $select }} sm:max-w-36">
                <option value="">Toutes</option>
                @foreach ($this->categoryOptions() as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex w-full min-w-0 items-center gap-1.5 text-label text-ink-700 sm:w-auto">Véhicule
            <select wire:model.live="vehicle" class="{{ $select }} sm:max-w-36">
                <option value="">Tous</option>
                @foreach ($this->vehicleOptions() as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex w-full min-w-0 items-center gap-1.5 text-label text-ink-700 sm:w-auto">Financement
            <select wire:model.live="financing" class="{{ $select }} sm:max-w-36">
                <option value="">Tous</option>
                @foreach ($this->financingOptions() as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="inline-flex min-h-10 items-center gap-2 px-1 text-body text-ink">
            <input type="checkbox" wire:model.live="compare" class="size-4.5 rounded-sm border-line-strong text-lagon-700">
            Comparer à N-1
        </label>
    </section>

    <div class="-mt-3 flex flex-wrap items-center justify-end gap-2 text-caption text-muted">
        <span class="av-computed-at min-w-0 text-right">{{ $computedAt !== null ? 'Calculé le '.\App\Support\Ui\Format::dateTime($computedAt) : 'Pas encore calculé' }} · recalcul chaque nuit à 02:30</span>
        @if ($this->canRecompute())
            <x-av.button variant="link" size="sm" class="h-auto px-0" wire:click="recompute" wire:loading.attr="disabled" wire:target="recompute">Recalculer</x-av.button>
        @endif
    </div>

    <div wire:loading.class="opacity-60" wire:target="tab,period,agency,category,vehicle,financing,compare,sort,metric" class="flex flex-col gap-6">
        @include('filament.pages.statistics.'.$current->value, ['data' => $data, 'period' => $period, 'compare' => $this->compare])
    </div>
</x-filament-panels::page>
