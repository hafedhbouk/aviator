{{-- Dépenses et fournisseurs (BO-Depenses, docs/ui/ecrans/16) : barre de période (mois, trimestre, année), agence,
     fournisseur et total HT ; par nature et par véhicule (G-08, CostReport) ; dépenses de la période (tableau
     Filament, annulation motivée) ; fournisseurs (G-05). Points de rupture md et xl seulement (C35). --}}
@php
    /** @var \App\Filament\Resources\Expenses\Pages\ListExpenses $this */
    $summary = $this->summary();
    $natures = $this->natureRows();
    $vehicles = $this->vehicleRows();
    $unassigned = $this->unassignedTotal();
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

    <section aria-labelledby="by-nature" class="av-card min-w-0 rounded-lg border border-line bg-surface px-5 py-4">
        <h2 id="by-nature" class="mb-3 text-title-3 font-semibold text-ink">Par nature · {{ $summary['label'] }}</h2>
        <div class="flex flex-col gap-2">
            @foreach ($natures as $row)
                <div class="grid grid-cols-[1fr_auto_3rem] items-center gap-x-4 gap-y-1 md:grid-cols-[13rem_1fr_9rem_3rem]">
                    <span class="text-label text-ink-700">{{ $row['label'] }}</span>
                    <x-av.progress :segments="[['value' => $row['width'], 'class' => 'bg-marine']]" class="order-last col-span-3 md:order-none md:col-span-1" />
                    <strong class="text-label font-semibold text-ink tabular md:text-end">{{ $row['amount'] }}</strong>
                    <span class="text-label text-muted tabular text-end">{{ $row['percent'] }}</span>
                </div>
            @endforeach
        </div>
        @if ($unassigned !== null)
            <p class="mt-3 text-caption text-muted">dont {{ $unassigned }} de frais d'agence sans véhicule</p>
        @endif
    </section>

    <section aria-labelledby="by-vehicle" class="av-card min-w-0 rounded-lg border border-line bg-surface">
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4">
            <h2 id="by-vehicle" class="text-title-3 font-semibold text-ink">Par véhicule · coût total (G-08)</h2>
            <p class="text-label text-muted">trié du plus coûteux au moins coûteux</p>
        </header>
        <div class="overflow-x-auto">
            <table class="w-full min-w-4xl text-label">
                <thead class="bg-bg text-caption font-semibold text-ink-700">
                    <tr>
                        <th scope="col" class="px-5 py-2.5 text-start">Véhicule</th>
                        <th scope="col" class="px-3 py-2.5 text-end">Leasing / crédit</th>
                        <th scope="col" class="px-3 py-2.5 text-end">Entretiens</th>
                        <th scope="col" class="px-3 py-2.5 text-end">Réparations</th>
                        <th scope="col" class="px-3 py-2.5 text-end">Assurance</th>
                        <th scope="col" class="px-3 py-2.5 text-end">Autres</th>
                        <th scope="col" class="px-3 py-2.5 text-end">Immob.</th>
                        <th scope="col" class="px-5 py-2.5 text-end">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($vehicles as $row)
                        <tr class="border-t border-line">
                            <td class="px-5 py-2.5">
                                <span class="flex items-center gap-3">
                                    <x-av.vehicle-image :kind="$row['image']['kind']" :color="$row['image']['color']" :alt="$row['image']['alt']" format="planning" class="bg-bg" />
                                    <span class="flex flex-col">
                                        <a href="{{ $row['url'] }}" class="font-semibold text-ink hover:underline">{{ $row['label'] }}</a>
                                        <span class="text-caption text-muted">{{ $row['meta'] }}</span>
                                    </span>
                                </span>
                            </td>
                            <td class="px-3 py-2.5 text-end tabular">{{ $row['financing'] }}</td>
                            <td class="px-3 py-2.5 text-end tabular">{{ $row['maintenance'] }}</td>
                            <td @class(['px-3 py-2.5 text-end tabular', 'font-semibold text-warning-700' => $row['alert']])>
                                @if ($row['alert'])<span aria-hidden="true">▲</span><span class="sr-only">Au-dessus du seuil :</span>@endif {{ $row['repairs'] }}
                            </td>
                            <td class="px-3 py-2.5 text-end tabular">{{ $row['insurance'] }}</td>
                            <td class="px-3 py-2.5 text-end tabular">{{ $row['other'] }}</td>
                            <td class="px-3 py-2.5 text-end tabular">{{ $row['days'] }}</td>
                            <td class="px-5 py-2.5 text-end font-semibold text-ink tabular">{{ $row['total'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-5 py-4 text-body text-muted">Aucune charge sur la période.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <footer class="border-t border-line px-5 py-3 text-caption text-muted">
            @if ($this->repairAlertEnabled())▲ réparations au-dessus du seuil de 12 mois paramétré (I-10) · @endif
            leasing HT et intérêts de crédit au mois de l'échéance (scénario 15) · chaque dépense est rattachée à un seul mois (RG-17)
        </footer>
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
