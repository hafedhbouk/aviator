{{-- « Renouvellement du parc » (avenant « Évolutions du parc », lot E8). Données : FleetRenewalPage,
     qui lit App\Domain\Fleet\Renewal\FleetRenewal ; aucun calcul métier ici. --}}
@use('App\Domain\Fleet\Renewal\RenewalReport')
@use('App\Domain\Fleet\Renewal\ThresholdState')
@use('App\Enums\RenewalRecommendation')
@use('App\Filament\Pages\Settings\StatisticsSettingsPage')
@use('App\Filament\Resources\Vehicles\VehicleResource')
@use('App\Support\Money\Money')
@use('App\Support\Ui\Format')
@use('App\Support\Ui\StatisticsView')
@php
    /** @var \App\Filament\Pages\FleetRenewalPage $this */
    $counts = $this->counts();
    $rows = $this->rows();
    $agencies = $this->agencies();
    $settings = $this->settings();
    $stateClass = fn (?ThresholdState $state): string => match ($state) {
        ThresholdState::Reached => 'font-bold text-danger-700',
        ThresholdState::Near => 'font-bold text-warning-700',
        default => 'text-ink',
    };
@endphp

<x-filament-panels::page>
    <div class="flex flex-col gap-6">
        <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-body text-ink-700">
            <span class="font-semibold text-ink">Seuils de la direction :</span>
            <span>{{ $settings->renewal_age_months !== null ? RenewalReport::ageLabel($settings->renewal_age_months) : 'âge non réglé' }}</span>
            <span aria-hidden="true">·</span>
            <span>{{ $settings->renewal_mileage !== null ? Format::km($settings->renewal_mileage) : 'kilométrage non réglé' }}</span>
            <span aria-hidden="true">·</span>
            <span>{{ filled($settings->renewal_margin_12_months) ? 'marge sur 12 mois < '.Format::money(Money::of($settings->renewal_margin_12_months)) : 'marge non réglée' }}</span>
            @if (StatisticsSettingsPage::canAccess())
                <a href="{{ StatisticsSettingsPage::getUrl() }}" class="text-label font-semibold text-lagon-700 hover:underline">Modifier les seuils</a>
            @endif
        </p>

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div role="tablist" aria-label="Filtrer par recommandation" class="grid flex-1 grid-cols-2 gap-4 lg:grid-cols-4">
                @foreach (RenewalRecommendation::cases() as $case)
                    <button type="button" role="tab" wire:click="filterRecommendation('{{ $case->value }}')"
                            aria-selected="{{ $recommendation === $case->value ? 'true' : 'false' }}"
                            @class([
                                'flex min-h-12 items-center gap-4 rounded-lg px-5 py-4 text-start',
                                'border-2 border-lagon bg-row-selected' => $recommendation === $case->value,
                                'border border-line bg-surface' => $recommendation !== $case->value,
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
                                <th scope="col" class="px-5 py-3 text-start">Âge</th>
                                <th scope="col" class="px-5 py-3 text-end">Kilométrage</th>
                                <th scope="col" class="px-5 py-3 text-end">Marge sur 12 mois</th>
                                <th scope="col" class="px-5 py-3 text-start">Recommandation</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($rows as $report)
                                <tr>
                                    <td class="px-5 py-3">
                                        <a href="{{ VehicleResource::getUrl('renewal', ['record' => $report->vehicle]) }}" class="font-semibold text-ink hover:underline">
                                            {{ trim($report->vehicle->brand.' '.$report->vehicle->model) }}
                                        </a>
                                        <span class="block text-caption text-muted">{{ $report->vehicle->plate_number }}@if ($report->leasing !== null) · leasing @endif</span>
                                    </td>
                                    <td class="px-5 py-3">{{ $report->vehicle->currentAgency?->name ?? '—' }}</td>
                                    <td class="px-5 py-3 {{ $stateClass($report->threshold('age')?->state) }}">{{ RenewalReport::ageLabel($report->ageMonths) }}</td>
                                    <td class="px-5 py-3 text-end tabular {{ $stateClass($report->threshold('mileage')?->state) }}">{{ Format::km($report->mileage) }}</td>
                                    <td class="px-5 py-3 text-end tabular {{ $stateClass($report->threshold('margin')?->state) }}">{{ $report->margin12Months !== null ? StatisticsView::signedMoney($report->margin12Months) : '—' }}</td>
                                    <td class="px-5 py-3">
                                        <span class="flex flex-wrap items-center gap-2">
                                            <x-av.badge :status="$report->recommendation" />
                                            @if ($report->reason() !== '')
                                                <span class="text-caption text-muted">{{ $report->reason() }}</span>
                                            @endif
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-av.card>

        <p class="text-caption text-muted">Recommandation calculée d'après les seuils de la direction et la marge des 12 derniers mois (statistiques) ; la décision reste celle de la direction.</p>
    </div>
</x-filament-panels::page>
