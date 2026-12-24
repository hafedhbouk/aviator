{{-- « Santé du parc » (avenant « Évolutions du parc », lot E3). Données : FleetHealthPage, qui
     lit App\Domain\Fleet\Health\VehicleHealth ; aucun calcul métier ici. --}}
@use('App\Enums\VehicleHealthLevel')
@use('App\Filament\Resources\Vehicles\VehicleResource')
@use('App\Support\Ui\Format')
@php
    /** @var \App\Filament\Pages\FleetHealthPage $this */
    $counts = $this->counts();
    $rows = $this->rows();
    $agencies = $this->agencies();
@endphp

<x-filament-panels::page>
    <div class="flex flex-col gap-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div role="tablist" aria-label="Filtrer par état" class="grid flex-1 grid-cols-1 gap-4 sm:grid-cols-3">
                @foreach (VehicleHealthLevel::cases() as $case)
                    <button type="button" role="tab" wire:click="filterLevel('{{ $case->value }}')"
                            aria-selected="{{ $level === $case->value ? 'true' : 'false' }}"
                            @class([
                                'flex min-h-12 items-center gap-4 rounded-lg px-5 py-4 text-start',
                                'border-2 border-lagon bg-row-selected' => $level === $case->value,
                                'border border-line bg-surface' => $level !== $case->value,
                            ])>
                        <span class="text-title-2 font-bold tabular text-ink">{{ $counts[$case->value] }}</span>
                        <x-av.badge :status="$case" />
                    </button>
                @endforeach
            </div>

            @if ($agencies !== [])
                <label class="flex flex-col gap-1 text-label text-ink-700">
                    Agence
                    <select wire:model.live="agency" class="rounded-md border border-line bg-surface px-3 py-2 text-body text-ink">
                        <option value="">Toutes les agences</option>
                        @foreach ($agencies as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
        </div>

        <x-av.card :title="count($rows) === 1 ? '1 véhicule' : count($rows).' véhicules'" flush>
            @if ($rows === [])
                <p class="px-5 py-4 text-body text-muted">Aucun véhicule dans cette sélection.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-start text-body">
                        <thead class="bg-bg text-caption font-semibold text-ink-700">
                            <tr>
                                <th scope="col" class="px-5 py-3 text-start">Véhicule</th>
                                <th scope="col" class="px-5 py-3 text-start">Agence</th>
                                <th scope="col" class="px-5 py-3 text-end">Kilométrage</th>
                                <th scope="col" class="px-5 py-3 text-start">Prochaine échéance</th>
                                <th scope="col" class="px-5 py-3 text-end">Alertes</th>
                                <th scope="col" class="px-5 py-3 text-start">État</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($rows as $report)
                                @php($urgent = $report->mostUrgent())
                                <tr>
                                    <td class="px-5 py-3">
                                        <a href="{{ VehicleResource::getUrl('view', ['record' => $report->vehicle]) }}" class="font-semibold text-ink hover:underline">
                                            {{ trim($report->vehicle->brand.' '.$report->vehicle->model) }}
                                        </a>
                                        <span class="block text-caption text-muted">{{ $report->vehicle->plate_number }}</span>
                                    </td>
                                    <td class="px-5 py-3">{{ $report->vehicle->currentAgency?->name ?? '—' }}</td>
                                    <td class="px-5 py-3 text-end tabular">{{ Format::km($report->vehicle->mileage) }}</td>
                                    <td class="px-5 py-3">{{ $urgent?->sentence() ?? '—' }}</td>
                                    <td class="px-5 py-3 text-end tabular">{{ count($report->alerts()) }}</td>
                                    <td class="px-5 py-3"><x-av.badge :status="$report->level()" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-av.card>
    </div>
</x-filament-panels::page>
