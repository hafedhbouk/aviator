{{-- Fiche de décision « Quand céder » (avenant « Évolutions du parc », lot E8, D145). Données :
     VehicleRenewal, qui lit App\Domain\Fleet\Renewal\FleetRenewal et RenewalDecision ; longueurs
     des barres par ChartScale ; aucun calcul métier ici. --}}
@use('App\Domain\Fleet\Renewal\RenewalDecision')
@use('App\Domain\Fleet\Renewal\RenewalReport')
@use('App\Domain\Fleet\Renewal\ThresholdState')
@use('App\Support\Ui\ChartScale')
@use('App\Support\Ui\Format')
@use('App\Support\Ui\StatisticsView')
@php
    /** @var \App\Filament\Resources\Vehicles\Pages\VehicleRenewal $this */
    $vehicle = $this->vehicle();
    $report = $this->report();
    $trend = $this->trend();
    $keep = $this->keepOrSell();
    $lease = $this->leaseEnd();
    $stateClass = fn (ThresholdState $state): string => match ($state) {
        ThresholdState::Reached => 'text-danger-700',
        ThresholdState::Near => 'text-warning-700',
        ThresholdState::Clear => 'text-success-700',
        ThresholdState::Unknown => 'text-muted',
    };
    $glyph = fn (ThresholdState $state): string => match ($state) {
        ThresholdState::Reached, ThresholdState::Near => '▲ ',
        ThresholdState::Clear => '● ',
        ThresholdState::Unknown => '',
    };
    $years = $trend['years'];
    $costWidths = ChartScale::widths(array_map(fn (array $year) => $year['cost_per_km'], $years));
    $immoWidths = ChartScale::widths(array_map(fn (array $year) => $year['immobilised_days'], $years));
    $age = $report->threshold('age');
    $mileage = $report->threshold('mileage');
    $margin = $report->threshold('margin');
@endphp

<x-filament-panels::page>
    <div class="flex flex-col gap-6">
        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <x-av.card>
                <p class="text-caption font-semibold text-muted">Âge{{ $vehicle->acquired_on !== null ? ' · acheté le '.Format::date($vehicle->acquired_on) : '' }}</p>
                <p class="text-title-2 font-bold tabular text-ink">{{ RenewalReport::ageLabel($report->ageMonths) }}</p>
                <p class="text-caption font-semibold {{ $stateClass($age->state) }}">{{ $glyph($age->state) }}{{ $age->sentence }}</p>
            </x-av.card>
            <x-av.card>
                <p class="text-caption font-semibold text-muted">Kilométrage</p>
                <p class="text-title-2 font-bold tabular text-ink">{{ Format::km($report->mileage) }}</p>
                <p class="text-caption font-semibold {{ $stateClass($mileage->state) }}">{{ $glyph($mileage->state) }}{{ $mileage->sentence }}</p>
            </x-av.card>
            <x-av.card>
                <p class="text-caption font-semibold text-muted">Marge sur 12 mois</p>
                <p class="text-title-2 font-bold tabular text-ink">{{ $report->margin12Months !== null ? StatisticsView::signedMoney($report->margin12Months) : '—' }}</p>
                <p class="text-caption font-semibold {{ $stateClass($margin->state) }}">
                    {{ $glyph($margin->state) }}{{ $margin->sentence }}@if ($trend['previous_12'] !== null) · {{ StatisticsView::signedMoney($trend['previous_12']) }} les 12 mois précédents @endif
                </p>
            </x-av.card>
        </div>

        <x-av.card title="Tendance" flush>
            <div class="grid grid-cols-1 gap-4 pb-4 pr-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]">
                <div>
                    @include('filament.vehicles.profitability-months', ['months' => $trend['months']])
                    @if ($trend['months'] === [])
                        <p class="px-4 pt-4 text-body text-muted">Aucun chiffre calculé sur les 24 derniers mois.</p>
                    @endif
                </div>
                <x-av.chart type="bars" label="Coût au kilomètre par année" caption="Coût au kilomètre" :head="['Année', 'Coût au km']" class="px-4 pt-4"
                    :items="array_map(fn (array $year, string $width) => ['label' => (string) $year['year'], 'value' => $year['cost_per_km'] !== null ? Format::money($year['cost_per_km']) : '—', 'width' => $width], $years, $costWidths)">
                </x-av.chart>
                <x-av.chart type="bars" label="Jours d'immobilisation par année" caption="Jours d'immobilisation" :head="['Année', 'Jours']" class="px-4 pt-4"
                    :items="array_map(fn (array $year, string $width) => ['label' => (string) $year['year'], 'value' => $year['immobilised_days'].' j', 'width' => $width, 'fill' => 'fill-warning'], $years, $immoWidths)">
                </x-av.chart>
            </div>
        </x-av.card>

        <x-av.alert :tone="$report->recommendation->tone()->value">
            <span class="flex flex-wrap items-center gap-2">
                <x-av.badge :status="$report->recommendation" />
                {{ $report->sentence($trend['falling']) }}
            </span>
        </x-av.alert>

        @if ($keep !== null)
            <x-av.card title="Garder un an de plus, ou céder maintenant ?">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <section class="flex flex-col gap-2 rounded-lg border border-line p-4">
                        <h3 class="text-label font-semibold text-ink">Garder {{ RenewalDecision::HORIZON_MONTHS }} mois de plus</h3>
                        <dl class="flex flex-col gap-1 text-body">
                            <div class="flex justify-between gap-4"><dt class="text-ink-700">Chiffre d'affaires HT attendu</dt><dd class="tabular">{{ Format::money($keep['revenue']) }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-ink-700">Charges attendues</dt><dd class="tabular">{{ $keep['charges'] !== null ? '− '.Format::money($keep['charges']) : '—' }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-ink-700">Revente estimée dans 12 mois</dt><dd class="tabular">{{ Format::money($keep['estimate']?->in_twelve_months_amount) }}</dd></div>
                            <div class="mt-1 flex justify-between gap-4 border-t-2 border-line pt-2 font-bold"><dt>Total</dt><dd class="tabular">{{ Format::money($keep['keep_total']) }}</dd></div>
                        </dl>
                    </section>
                    <section class="flex flex-col gap-2 rounded-lg border border-line p-4">
                        <h3 class="text-label font-semibold text-ink">Céder maintenant</h3>
                        <dl class="flex flex-col gap-1 text-body">
                            <div class="flex justify-between gap-4"><dt class="text-ink-700">Revente estimée aujourd'hui</dt><dd class="tabular">{{ Format::money($keep['estimate']?->now_amount) }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-ink-700">Réservations à venir du véhicule</dt><dd class="tabular">{{ $keep['reservations'] }}{{ $keep['reservations'] > 0 ? ' · à réaffecter' : '' }}</dd></div>
                            <div class="mt-1 flex justify-between gap-4 border-t-2 border-line pt-2 font-bold"><dt>Total</dt><dd class="tabular">{{ Format::money($keep['sell_total']) }}</dd></div>
                        </dl>
                    </section>
                </div>

                @if ($keep['verdict'] === 'sell')
                    <x-av.alert tone="info" class="mt-4">Céder maintenant rapporte {{ Format::money($keep['gap']) }} de plus que garder la voiture un an.</x-av.alert>
                @elseif ($keep['verdict'] === 'keep')
                    <x-av.alert tone="info" class="mt-4">Garder la voiture un an rapporte {{ Format::money($keep['gap']) }} de plus que la céder maintenant.</x-av.alert>
                @elseif ($keep['verdict'] === 'equal')
                    <x-av.alert tone="info" class="mt-4">Garder un an ou céder maintenant reviennent au même.</x-av.alert>
                @elseif ($keep['estimate'] === null)
                    <x-av.alert tone="warning" class="mt-4">Prix de revente à saisir par le super admin pour comparer.</x-av.alert>
                @else
                    <x-av.alert tone="warning" class="mt-4">Aucun chiffre sur les 12 derniers mois : comparaison impossible.</x-av.alert>
                @endif

                <p class="mt-3 text-caption text-muted">
                    Prévisions calculées sur la moyenne des 12 derniers mois ({{ $keep['months_used'] }} mois de chiffres) ; charges réelles seulement, prix d'achat déjà réparti exclu.
                    @if ($keep['estimate'] !== null) Prix de revente saisis le {{ Format::date($keep['estimate']->created_at) }}. @endif
                    Fiscalité de la cession hors de ces calculs : à voir avec le cabinet. La sortie du parc s'enregistre sur la fiche du véhicule.
                </p>
            </x-av.card>
        @endif

        @if ($lease !== null)
            <x-av.card title="Fin du leasing" :aside="'le '.Format::date($lease['option_on']).($lease['days'] >= 0 ? ' · dans '.$lease['days'].' jours' : ' · date dépassée')">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <section class="flex flex-col gap-2 rounded-lg border border-line p-4">
                        <h3 class="text-label font-semibold text-ink">Lever l'option</h3>
                        <dl class="flex flex-col gap-1 text-body">
                            <div class="flex justify-between gap-4"><dt class="text-ink-700">Valeur résiduelle à payer</dt><dd class="tabular">{{ Format::money($lease['residual']) }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-ink-700">Marge attendue sur 12 mois, sans loyer</dt><dd class="tabular">{{ $lease['margin_without_rent'] !== null ? StatisticsView::signedMoney($lease['margin_without_rent']) : '—' }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-ink-700">Option remboursée par la marge</dt><dd class="tabular">{{ $lease['payback_months'] !== null ? 'en '.$lease['payback_months'].' mois environ' : '—' }}</dd></div>
                        </dl>
                    </section>
                    <section class="flex flex-col gap-2 rounded-lg border border-line p-4">
                        <h3 class="text-label font-semibold text-ink">Restituer le véhicule</h3>
                        <dl class="flex flex-col gap-1 text-body">
                            <div class="flex justify-between gap-4"><dt class="text-ink-700">{{ $vehicle->category?->name ?? 'Catégorie' }} à {{ $vehicle->currentAgency?->name ?? 'l\'agence' }}</dt><dd class="tabular">{{ $lease['same_category'] }} → {{ $lease['same_category_after'] }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-ink-700">Occupation de la catégorie sur 12 mois</dt><dd class="tabular">{{ Format::percent($lease['occupancy']) }}</dd></div>
                        </dl>
                    </section>
                </div>

                @if ($lease['recommendation'] !== null)
                    <x-av.alert tone="info" class="mt-4">
                        <span class="flex flex-wrap items-center gap-2"><x-av.badge :status="$lease['recommendation']" /> Recommandation d'après le remboursement de l'option en {{ RenewalDecision::HORIZON_MONTHS }} mois au plus.</span>
                    </x-av.alert>
                @else
                    <x-av.alert tone="warning" class="mt-4">Valeur résiduelle ou chiffres des 12 derniers mois manquants : pas de recommandation.</x-av.alert>
                @endif

                <p class="mt-3 text-caption text-muted">
                    Calcul de gestion sur la moyenne des 12 derniers mois ({{ $lease['months_used'] }} mois de chiffres), hors fiscalité de la levée d'option (cabinet). La décision reste celle de la direction et s'enregistre sur le financement.
                    @if ($this->financingUrl() !== null) <a href="{{ $this->financingUrl() }}" class="font-semibold text-lagon-700 hover:underline">Ouvrir le financement</a> @endif
                </p>
            </x-av.card>
        @endif
    </div>
</x-filament-panels::page>
