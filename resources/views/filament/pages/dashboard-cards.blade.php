{{-- Cartes du tableau de bord (fiche UI 10) : « À traiter au siège » pour l'admin (BO-Dashboard-Admin,
     zone 2), tuiles du mois, « Chiffre d'affaires HT par mois » et « Comparaison des agences » (ordinateur)
     ou « CA HT par agence » (smartphone, J-09), « Parc aujourd'hui », « Rentabilité par véhicule »,
     « Retards et échéances » (I-22). Chaque carte est lue à part ($page->card()) : null = erreur. --}}
@use('App\Domain\Statistics\StatisticsTab')
@use('App\Support\Ui\DashboardView')
@use('App\Support\Ui\Format')
@use('App\Support\Ui\StatisticsView')
@php
    /** @var \App\Filament\Pages\Dashboard $page */
    $month = $page->selectedMonth()->locale('fr');
    $summary = $page->card('summary');
    $agencies = $page->card('agencies');
    $deadlines = $page->card('deadlines');
@endphp
<div wire:loading.class="opacity-60" wire:target="month,year,category,compare,retry" class="flex flex-col gap-6">
    @if ($headOffice)
        <section aria-labelledby="head-office-title" class="flex flex-col gap-3">
            <h2 id="head-office-title" class="text-title-3 font-semibold text-ink">À traiter au siège</h2>
            <div class="grid gap-4 lg:grid-cols-3">
                @php($exports = $page->card('exports'))
                @if ($exports === null)
                    @include('filament.pages.dashboard-error', ['title' => 'Exports pour l’expert-comptable'])
                @else
                    @php($exportMonth = ucfirst((string) $exports['month']->locale('fr')->monthName))
                    <x-av.card title="Exports pour l’expert-comptable">
                        <x-slot:aside>
                            @if ($exports['status'] === \App\Enums\ExportPeriodStatus::Open)
                                <x-av.badge tone="warning" glyph="▲" :label="$exportMonth.' à préparer'" />
                            @else
                                <x-av.badge :status="$exports['status']" />
                            @endif
                        </x-slot:aside>
                        <div class="flex flex-col text-body">
                            <p class="flex items-center justify-between gap-3 border-b border-line-soft py-2">
                                <span class="text-ink-700">{{ ucfirst($exports['previous']->locale('fr')->isoFormat('MMMM YYYY')) }}</span>
                                <x-av.badge :status="$exports['previous_status']" />
                            </p>
                            <p class="flex justify-between border-b border-line-soft py-2"><span class="text-ink-700">Factures et avoirs de {{ mb_strtolower($exportMonth) }}</span><span class="font-semibold tabular">{{ $exports['documents'] }}</span></p>
                            <p class="flex justify-between py-2"><span class="text-ink-700">Encaissements de {{ mb_strtolower($exportMonth) }}</span><span class="font-semibold tabular">{{ $exports['payments'] }}</span></p>
                        </div>
                        <x-slot:footer>
                            <a href="{{ \App\Filament\Pages\AccountingExportPage::getUrl(['mois' => $exports['month']->format('Y-m')]) }}" class="font-semibold text-lagon-700 hover:underline">Préparer l’export de {{ mb_strtolower($exportMonth) }}</a>
                        </x-slot:footer>
                    </x-av.card>
                @endif

                @php($installments = $page->card('installments'))
                @if ($installments === null)
                    @include('filament.pages.dashboard-error', ['title' => 'Loyers de leasing du mois'])
                @else
                    <x-av.card title="Loyers de leasing du mois">
                        <x-slot:aside>
                            <x-av.badge tone="info" glyph="◆" :label="$installments['toPoint'].' à pointer'" />
                        </x-slot:aside>
                        <div class="flex flex-col text-body">
                            <p class="flex justify-between border-b border-line-soft py-2"><span class="text-ink-700">Loyers du mois</span><span class="font-semibold tabular">{{ $installments['count'] }}</span></p>
                            <p class="flex justify-between border-b border-line-soft py-2"><span class="text-ink-700">Pointés comme payés</span><span class="font-semibold tabular">{{ $installments['paid'] }}</span></p>
                            <p class="flex justify-between py-2"><span class="text-ink-700">Total des loyers HT</span><span class="font-semibold whitespace-nowrap tabular">{{ $installments['total'] }}</span></p>
                        </div>
                        <x-slot:footer>
                            <a href="{{ \App\Filament\Resources\VehicleFinancings\VehicleFinancingResource::getUrl() }}" class="font-semibold text-lagon-700 hover:underline">Ouvrir les échéanciers</a>
                        </x-slot:footer>
                    </x-av.card>
                @endif

                @php($unpaid = $page->card('unpaid'))
                @if ($unpaid === null)
                    @include('filament.pages.dashboard-error', ['title' => 'Impayés à relancer'])
                @else
                    @php($overdue = array_sum(array_column($unpaid, 'overdue')))
                    <x-av.card title="Impayés à relancer">
                        @if ($overdue > 0)
                            <x-slot:aside>
                                <x-av.badge tone="danger" glyph="!" :label="$overdue.' > 30 jours'" />
                            </x-slot:aside>
                        @endif
                        @forelse ($unpaid as $row)
                            <p class="flex items-center justify-between gap-3 border-b border-line-soft py-2 text-body last:border-0">
                                <span class="text-ink-700">{{ $row['agency'] }}</span>
                                <span class="font-semibold whitespace-nowrap tabular">{{ $row['amount'] }}</span>
                            </p>
                        @empty
                            <p class="text-body text-muted">Aucun impayé.</p>
                        @endforelse
                        <x-slot:footer>
                            <a href="{{ \App\Filament\Resources\Invoices\InvoiceResource::getUrl('index', ['filters' => ['unpaid' => ['isActive' => true]]]) }}" class="font-semibold text-lagon-700 hover:underline">Voir les relances</a>
                        </x-slot:footer>
                    </x-av.card>
                @endif
            </div>
        </section>
    @endif

    {{-- Tuiles du mois : 5 sur une ligne (ordinateur), 3 + 2 (tablette), 2 × 2 sans les cautions (smartphone). --}}
    @if ($summary === null)
        @include('filament.pages.dashboard-error', ['title' => 'Indicateurs du mois'])
    @else
        @php($tiles = DashboardView::tiles($summary, $month->subYear()->isoFormat('MMM YYYY')))
        @php($links = [StatisticsTab::Profitability, StatisticsTab::Profitability, StatisticsTab::Activity, StatisticsTab::Customers, null])
        <div class="av-dashboard-tiles grid grid-cols-2 gap-3 md:grid-cols-3 md:gap-4 xl:grid-cols-5">
            @foreach ($tiles as $index => $tile)
                <div @class(['min-w-0', 'hidden md:block' => $index === 4])>
                    <x-av.kpi-tile class="h-full" :label="$tile['label']" :value="$tile['value']" :info="$tile['info']" :tone="$tile['tone']"
                        :href="$links[$index] !== null ? $page->statisticsUrl($links[$index]) : null"
                        :variation="($page->compare || $tile['always']) ? $tile['variation'] : null" :variation-tone="$tile['variationTone']" :note="$tile['note']" />
                </div>
            @endforeach
        </div>
    @endif

    {{-- Ordinateur et tablette : courbe 12 mois et comparaison des agences. --}}
    <div class="hidden gap-4 md:grid lg:grid-cols-2">
        @php($revenue = $page->card('revenue'))
        @if ($revenue === null)
            @include('filament.pages.dashboard-error', ['title' => 'Chiffre d’affaires HT par mois'])
        @else
            @php($line = DashboardView::revenueLine($revenue))
            <x-av.card title="Chiffre d’affaires HT par mois">
                <x-av.chart type="line" :series="$line" :items="$line['items']" label="Chiffre d’affaires HT des douze derniers mois"
                    :head="['Mois', $line['legend']['current'], $line['legend']['previous']]" />
            </x-av.card>
        @endif

        @if ($agencies === null)
            @include('filament.pages.dashboard-error', ['title' => 'Comparaison des agences'])
        @else
            <x-av.card :title="count($agencies) > 1 ? 'Comparaison des '.count($agencies).' agences' : 'Activité par agence'" :aside="$month->isoFormat('MMMM YYYY')" flush>
                <div class="overflow-x-auto">
                    <table class="av-agencies w-full text-label">
                        <thead>
                            <tr class="bg-bg text-left text-ink-700">
                                <th scope="col" class="px-5 py-2.5 font-semibold">Agence</th>
                                <th scope="col" class="px-3 py-2.5 text-right font-semibold">CA HT</th>
                                <th scope="col" class="px-3 py-2.5 text-right font-semibold">Marge estimée</th>
                                <th scope="col" class="px-3 py-2.5 text-right font-semibold">Utilisation</th>
                                <th scope="col" class="px-3 py-2.5 text-right font-semibold">Contrats</th>
                                <th scope="col" class="px-5 py-2.5 text-right font-semibold">Impayés</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($agencies as $row)
                                @php($url = $page->statisticsUrl(StatisticsTab::Activity, ['agency' => $row['agency']->id]))
                                <tr class="border-b border-line-soft">
                                    <th scope="row" class="px-5 py-3 text-left font-semibold text-ink">
                                        <span class="flex items-center gap-2">
                                            <span aria-hidden="true" class="{{ \App\Support\Ui\AgencyColor::dotClass($row['agency']->code) }} size-2 shrink-0 rounded-pill"></span>
                                            @if ($url !== null)
                                                <a href="{{ $url }}" class="hover:underline">{{ $row['agency']->name }}</a>
                                            @else
                                                {{ $row['agency']->name }}
                                            @endif
                                        </span>
                                    </th>
                                    <td class="px-3 py-3 text-right tabular">{{ Format::money($row['revenue']) }}</td>
                                    <td class="px-3 py-3 text-right tabular">{{ Format::money($row['margin']) }}</td>
                                    <td class="px-3 py-3 text-right tabular">{{ Format::percent($row['utilisation']) }}</td>
                                    <td class="px-3 py-3 text-right tabular">{{ $row['contracts'] }}</td>
                                    <td @class(['px-5 py-3 text-right font-semibold tabular', 'text-danger-700' => $row['unpaid']->isPositive()])>{{ Format::money($row['unpaid']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-5 py-6 text-center text-muted">Aucune agence.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($agencies !== [])
                    <div class="flex flex-col gap-2 px-5 py-4">
                        <p class="text-caption text-ink-700">Part du CA du mois</p>
                        <x-av.chart type="split" :items="DashboardView::agencyShare($agencies)" label="Part du chiffre d’affaires du mois par agence" :head="['Agence', 'CA HT', 'Part']" />
                    </div>
                @endif
            </x-av.card>
        @endif
    </div>

    {{-- Smartphone (J-09) : CA HT par agence en barres horizontales. --}}
    <div class="md:hidden">
        @if ($agencies === null)
            @include('filament.pages.dashboard-error', ['title' => 'CA HT par agence'])
        @else
            <x-av.card title="CA HT par agence">
                <x-av.chart type="bars" :items="DashboardView::agencyRevenueBars($agencies)" label="Chiffre d’affaires HT du mois par agence" :head="['Agence', 'CA HT']" />
            </x-av.card>
        @endif
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        {{-- Parc aujourd'hui (ordinateur et tablette). --}}
        <div class="hidden md:block">
            @php($fleet = $page->card('fleet'))
            @if ($fleet === null)
                @include('filament.pages.dashboard-error', ['title' => 'Parc aujourd’hui'])
            @else
                @php($statuses = DashboardView::fleet($fleet))
                <x-av.card title="Parc aujourd’hui" :aside="StatisticsView::plural($fleet['total'], 'véhicule', 'véhicules')" class="h-full">
                    <div class="flex flex-col gap-3">
                        <div class="flex h-3 w-full gap-0.5 overflow-hidden rounded-pill bg-chart-track" aria-hidden="true">
                            @foreach ($statuses as $row)
                                @if (\App\Support\Ui\ChartScale::visible($row['width']))
                                    <span class="{{ $row['swatch'] }} h-full" style="width: {{ $row['width'] }}%"></span>
                                @endif
                            @endforeach
                        </div>
                        <ul class="flex flex-col gap-2" role="list">
                            @foreach ($statuses as $row)
                                <li class="flex items-center justify-between gap-3">
                                    <x-av.badge :status="$row['status']" />
                                    <span class="font-semibold text-ink tabular">{{ $row['count'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                    <x-slot:footer>
                        <a href="{{ \App\Filament\Pages\Planning::getUrl() }}" class="font-semibold text-lagon-700 hover:underline">Ouvrir le planning</a>
                    </x-slot:footer>
                </x-av.card>
            @endif
        </div>

        {{-- Rentabilité par véhicule (12 mois glissants finissant au mois choisi, I-08, I-10, Q19). --}}
        @php($profitability = $page->card('profitability'))
        @if ($profitability === null)
            @include('filament.pages.dashboard-error', ['title' => 'Rentabilité par véhicule'])
        @else
            @php($rankingUrl = $page->statisticsUrl(StatisticsTab::Profitability, ['period' => '12m:'.$page->selectedMonth()->format('Y-m')]))
            <x-av.card title="Rentabilité par véhicule" class="av-dashboard-profitability h-full">
                <x-slot:aside>
                    <span class="hidden md:inline">12 derniers mois</span>
                    @if ($rankingUrl !== null)
                        <a href="{{ $rankingUrl }}" class="font-semibold text-lagon-700 underline md:hidden">Classement</a>
                    @endif
                </x-slot:aside>
                <div class="flex flex-col gap-3">
                    @if ($profitability['best'] === [] && $profitability['review'] === [])
                        <p class="text-body text-muted">Aucun véhicule rentable ni à revoir sur les 12 derniers mois.</p>
                    @endif
                    @if ($profitability['best'] !== [])
                        <div class="flex flex-col gap-2">
                            <p class="text-caption text-ink-700">Plus rentables</p>
                            @foreach ($profitability['best'] as $row)
                                <div class="flex items-start justify-between gap-3">
                                    <span class="flex min-w-0 flex-col">
                                        <span class="truncate font-semibold text-ink">{{ $row->vehicle->brand }} {{ $row->vehicle->model }}</span>
                                        <span class="text-caption text-muted">{{ $row->vehicle->plate_number }} · {{ $row->vehicle->agency->name ?? '—' }}</span>
                                    </span>
                                    <span class="flex shrink-0 flex-col items-end">
                                        <span class="font-semibold text-success-700 tabular">{{ Format::percent($row->profitability, signed: true) }}</span>
                                        <span class="text-caption whitespace-nowrap text-muted tabular">marge {{ Format::money($row->margin) }}</span>
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    @if ($profitability['review'] !== [])
                        <div class="flex flex-col gap-2 border-t border-line pt-3">
                            <p class="text-caption text-ink-700">À revoir (I-10)</p>
                            @foreach ($profitability['review'] as $row)
                                <div class="flex items-start justify-between gap-3 rounded-md bg-warning-50 px-3 py-2 text-warning-700">
                                    <span class="flex min-w-0 flex-col">
                                        <span class="truncate font-semibold">▲ {{ $row->vehicle->brand }} {{ $row->vehicle->model }} · {{ $row->vehicle->plate_number }}</span>
                                        <span class="text-caption">{{ $row->negativeMargin ? 'Marge négative sur 12 mois' : 'Réparations au-dessus du seuil' }} · {{ $row->vehicle->agency->name ?? '—' }}</span>
                                    </span>
                                    <span class="shrink-0 font-semibold tabular">{{ Format::percent($row->profitability, signed: true) }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    <p class="text-caption text-muted">Estimation de gestion, pas un résultat comptable · méthode de répartition de l’apport à valider (Q19)</p>
                </div>
            </x-av.card>
        @endif

        @if ($deadlines === null)
            @include('filament.pages.dashboard-error', ['title' => 'Retards et échéances'])
        @else
            <x-av.card title="Retards et échéances" class="h-full">
                @forelse ($deadlines as $item)
                    <a href="{{ $item['url'] }}" class="flex items-center justify-between gap-3 border-b border-line-soft py-2 last:border-0 hover:bg-bg">
                        <span class="min-w-0">
                            <span class="block truncate text-label font-semibold text-ink">{{ $item['label'] }}</span>
                            <span class="block truncate text-caption text-muted tabular">{{ $item['detail'] }}</span>
                        </span>
                        <x-av.badge :status="$item['delay']" class="shrink-0" />
                    </a>
                @empty
                    <x-av.state kind="empty" title="Aucun retard ni échéance dans les 30 jours" />
                @endforelse
            </x-av.card>
        @endif
    </div>
</div>
