{{-- « Aujourd'hui » : BO-Dashboard-Agence (ordinateur) et R-Agence-Tablette (tablette, smartphone).
     docs/ui/ecrans/10-tableaux-de-bord.md. Données : App\Filament\Pages\Today\TodayBoard (lecture seule).
     Carte « Activité de l'agence » du mois (phase 9, L8) : DailyMovements::agencyActivity(). --}}
@php
    /** @var \App\Filament\Pages\DailyMovements $this */
    $board = $this->board();
    $departures = $board->departures();
    $returns = $board->returns();
    $tiles = $board->tiles($departures, $returns);
    $late = array_values(array_filter($returns, fn ($row) => $row->late));
    $all = collect([...$departures, ...$returns])->sortBy(fn ($row) => [! $row->late, $row->at->getTimestamp()])->values();
    $requests = $board->myRequests();
    $onlineRequests = $board->onlineRequests();
    $extensionRequests = $board->extensionRequests();
    $changeRequests = $board->reservationChangeRequests();
    $linkRequests = $board->linkRequests();
    $documentsToVerify = $board->documentsToVerify();
    $deposits = $board->depositsToRefund();
    $elsewhere = $board->availableElsewhere();
    $activity = $this->agencyActivity();
    $activityTitle = 'Activité de l’agence · '.now()->locale('fr')->monthName;
@endphp

<x-filament-panels::page>
    <div x-data="{ filter: 'all' }" class="flex flex-col gap-6">
        @if ($late !== [])
            <x-av.alert tone="danger" :title="count($late) === 1 ? '1 retour en retard' : count($late).' retours en retard'">
                {{ $late[0]->vehicleLabel }} · {{ $late[0]->customer }} · prévu le {{ \App\Support\Ui\Format::dateTime($late[0]->at) }}
                <x-slot:action>
                    <a href="{{ $late[0]->url }}" class="font-semibold text-danger-700 underline">Voir le contrat</a>
                </x-slot:action>
            </x-av.alert>
        @endif

        {{-- Tuiles : indicateurs sur ordinateur, filtres de la liste sur tablette et smartphone. --}}
        <div role="tablist" aria-label="Filtrer les mouvements" class="grid grid-cols-2 gap-4 md:grid-cols-4">
            @foreach ([
                ['key' => 'departure', 'value' => $tiles['departures'], 'label' => 'Départs', 'note' => 'dont '.$tiles['departed'].' déjà parti'.($tiles['departed'] > 1 ? 's' : ''), 'box' => 'bg-lagon-50 text-lagon-700'],
                ['key' => 'return', 'value' => $tiles['returns'], 'label' => 'Retours', 'note' => 'dont '.$tiles['returned'].' rentré'.($tiles['returned'] > 1 ? 's' : ''), 'box' => 'bg-marine text-white'],
                ['key' => 'late', 'value' => $tiles['late'], 'label' => 'Retard', 'note' => $tiles['lateSince'] === null ? 'aucun' : 'depuis le '.$tiles['lateSince'], 'box' => 'bg-danger-50 text-danger-700'],
                ['key' => 'all', 'value' => $tiles['available'], 'label' => 'Disponibles', 'note' => 'sur '.$tiles['fleet'].' véhicules', 'box' => 'bg-success-50 text-success-700'],
            ] as $tile)
                <button type="button" role="tab"
                        x-on:click="filter = filter === '{{ $tile['key'] }}' ? 'all' : '{{ $tile['key'] }}'"
                        x-bind:aria-selected="filter === '{{ $tile['key'] }}' ? 'true' : 'false'"
                        x-bind:class="filter === '{{ $tile['key'] }}' && '{{ $tile['key'] }}' !== 'all' ? 'border-2 border-lagon bg-row-selected xl:border xl:border-line xl:bg-surface' : 'border border-line bg-surface'"
                        class="flex min-h-12 items-center gap-4 rounded-lg px-5 py-4 text-start">
                    <span class="{{ $tile['box'] }} flex size-11 shrink-0 items-center justify-center rounded-md text-title-2 font-bold tabular">{{ $tile['value'] }}</span>
                    <span class="flex min-w-0 flex-col">
                        <span class="text-body font-semibold text-ink">{{ $tile['label'] }}</span>
                        <span class="text-caption text-muted">{{ $tile['note'] }}</span>
                    </span>
                </button>
            @endforeach
        </div>

        {{-- Ordinateur : deux colonnes. --}}
        <div class="hidden gap-4 xl:grid xl:grid-cols-2">
            @foreach (['Départs du jour' => $departures, 'Retours du jour' => $returns] as $title => $rows)
                <x-av.card :title="$title" flush>
                    <x-slot:aside><span class="tabular">{{ count($rows) }}</span></x-slot:aside>
                    @forelse ($rows as $row)
                        @include('filament.pages.partials.today-row', ['row' => $row, 'compact' => false])
                    @empty
                        <x-av.state kind="empty" :title="$title === 'Départs du jour' ? 'Aucun départ aujourd’hui' : 'Aucun retour aujourd’hui'" />
                    @endforelse
                </x-av.card>
            @endforeach
        </div>

        {{-- Tablette et smartphone : une seule liste, retards en tête, filtrée par les tuiles. --}}
        <x-av.card title="Tous les mouvements" flush class="xl:hidden">
            @forelse ($all as $row)
                <div x-show="filter === 'all' || filter === '{{ $row->kind }}' || (filter === 'late' && {{ $row->late ? 'true' : 'false' }})">
                    @include('filament.pages.partials.today-row', ['row' => $row, 'compact' => true])
                </div>
            @empty
                <x-av.state kind="empty" title="Aucun mouvement aujourd’hui" />
            @endforelse
        </x-av.card>

        @if ($onlineRequests !== [])
            {{-- Demandes de l'espace client en attente (D114) : confirmer ou refuser depuis la réservation. --}}
            <x-av.card title="Demandes de réservation en ligne">
                <x-slot:aside><span class="tabular">{{ count($onlineRequests) }}</span></x-slot:aside>
                @foreach ($onlineRequests as $online)
                    <a href="{{ $online['url'] }}" class="flex items-start justify-between gap-3 border-b border-line-soft py-2 last:border-0 hover:bg-bg">
                        <span class="min-w-0">
                            <span class="block text-label font-semibold text-ink">{{ $online['number'] }} · {{ $online['customer'] }}</span>
                            <span class="block text-caption text-muted tabular">{{ $online['meta'] }}</span>
                        </span>
                        <span class="shrink-0 text-caption font-semibold text-warning tabular">{{ $online['expires'] }}</span>
                    </a>
                @endforeach
            </x-av.card>
        @endif

        @if ($extensionRequests !== [])
            {{-- Prolongations demandées depuis l'espace client (L-15) : accepter ou refuser depuis le contrat. --}}
            <x-av.card title="Prolongations demandées en ligne">
                <x-slot:aside><span class="tabular">{{ count($extensionRequests) }}</span></x-slot:aside>
                @foreach ($extensionRequests as $extension)
                    <a href="{{ $extension['url'] }}" class="flex flex-col border-b border-line-soft py-2 last:border-0 hover:bg-bg">
                        <span class="text-label font-semibold text-ink">{{ $extension['number'] }} · {{ $extension['customer'] }}</span>
                        <span class="text-caption text-muted tabular">{{ $extension['meta'] }}</span>
                    </a>
                @endforeach
            </x-av.card>
        @endif

        @if ($changeRequests !== [])
            {{-- Modifications et annulations demandées en ligne après le délai (L-11) : décider depuis la réservation. --}}
            <x-av.card title="Modifications et annulations demandées en ligne">
                <x-slot:aside><span class="tabular">{{ count($changeRequests) }}</span></x-slot:aside>
                @foreach ($changeRequests as $change)
                    <a href="{{ $change['url'] }}" class="flex flex-col border-b border-line-soft py-2 last:border-0 hover:bg-bg">
                        <span class="text-label font-semibold text-ink">{{ $change['number'] }} · {{ $change['customer'] }}</span>
                        <span class="text-caption text-muted tabular">{{ $change['meta'] }}</span>
                    </a>
                @endforeach
            </x-av.card>
        @endif

        @if ($linkRequests > 0)
            {{-- Rattachements de comptes en ligne (L-02, D112) : à vérifier puis valider ou refuser. --}}
            <x-av.card title="Rattachements de comptes en ligne">
                <x-slot:aside><span class="tabular">{{ $linkRequests }}</span></x-slot:aside>
                <a href="{{ \App\Filament\Pages\CustomerLinkRequestsPage::getUrl() }}" class="text-label font-semibold text-lagon-700 underline">
                    {{ $linkRequests > 1 ? 'Des clients demandent' : 'Un client demande' }} à retrouver ses locations dans l'espace en ligne · vérifier et décider
                </a>
            </x-av.card>
        @endif

        @if ($documentsToVerify > 0)
            {{-- Pièces envoyées en ligne (L-04, D118) : à vérifier avant le départ. --}}
            <x-av.card title="Pièces envoyées en ligne">
                <x-slot:aside><span class="tabular">{{ $documentsToVerify }}</span></x-slot:aside>
                <a href="{{ \App\Filament\Pages\CustomerDocumentsPage::getUrl() }}" class="text-label font-semibold text-lagon-700 underline">
                    {{ $documentsToVerify > 1 ? 'Des pièces envoyées par vos clients attendent' : 'Une pièce envoyée par un client attend' }} votre vérification · à faire avant le départ
                </a>
            </x-av.card>
        @endif

        <div class="grid gap-4 xl:grid-cols-3">
            <x-av.card title="Mes demandes au super admin">
                @forelse ($requests as $request)
                    <div class="flex items-start justify-between gap-3 border-b border-line-soft py-2 last:border-0">
                        <div class="min-w-0">
                            <p class="text-label font-semibold text-ink">
                                @if ($request['url'])
                                    <a href="{{ $request['url'] }}" class="hover:underline">{{ $request['title'] }}</a>
                                @else
                                    {{ $request['title'] }}
                                @endif
                            </p>
                            <p class="text-caption text-muted tabular">{{ $request['meta'] }}</p>
                        </div>
                        <x-av.badge :status="$request['status']" />
                    </div>
                @empty
                    <p class="text-body text-muted">Aucune demande ces 7 derniers jours.</p>
                @endforelse
            </x-av.card>

            <x-av.card title="Cautions à restituer">
                <x-slot:aside><span class="tabular">{{ count($deposits) }}</span></x-slot:aside>
                @forelse ($deposits as $deposit)
                    <a href="{{ $deposit['url'] }}" class="flex items-start justify-between gap-3 border-b border-line-soft py-2 last:border-0 hover:bg-bg">
                        <span class="min-w-0">
                            <span class="block text-label font-semibold text-ink">{{ $deposit['customer'] }}</span>
                            <span class="block text-caption text-muted">{{ $deposit['meta'] }}</span>
                        </span>
                        <span class="text-label font-semibold text-ink tabular">{{ $deposit['amount'] }}</span>
                    </a>
                @empty
                    <p class="text-body text-muted">Aucune caution à restituer.</p>
                @endforelse
            </x-av.card>

            @if ($activity === null)
                @include('filament.pages.dashboard-error', ['title' => $activityTitle])
            @elseif ($activity !== false)
                <x-av.card :title="$activityTitle" class="av-agency-activity">
                    <dl class="flex flex-col text-body">
                        @foreach ([
                            ['CA HT', \App\Support\Ui\Format::money($activity['revenue']), false],
                            ['Contrats', (string) $activity['contracts'], false],
                            ['Taux d’utilisation', \App\Support\Ui\Format::percent($activity['utilisation']), false],
                            ['Impayés', \App\Support\Ui\Format::money($activity['unpaid']), $activity['unpaid']->isPositive()],
                        ] as [$label, $value, $alert])
                            <div class="flex justify-between gap-3 border-b border-line-soft py-2 last:border-0">
                                <dt class="text-ink-700">{{ $label }}</dt>
                                <dd @class(['font-semibold whitespace-nowrap tabular', 'text-danger-700' => $alert, 'text-ink' => ! $alert])>{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    @if ($this->statisticsUrl() !== null)
                        <x-slot:footer>
                            <a href="{{ $this->statisticsUrl() }}" class="font-semibold text-lagon-700 hover:underline">Statistiques</a>
                        </x-slot:footer>
                    @endif
                </x-av.card>
            @endif

            @if ($elsewhere['agencies'] !== [])
                <x-av.card title="Disponible ailleurs aujourd’hui">
                    <x-slot:aside>lecture seule</x-slot:aside>
                    @if ($elsewhere['rows'] === [])
                        <p class="text-body text-muted">Aucun véhicule disponible dans les autres agences.</p>
                    @else
                        <table class="w-full text-body">
                            <caption class="sr-only">Véhicules disponibles dans les autres agences, par catégorie</caption>
                            <thead>
                                <tr class="text-caption text-muted">
                                    <th scope="col" class="py-1 text-start font-normal"><span class="sr-only">Catégorie</span></th>
                                    @foreach ($elsewhere['agencies'] as $agency)
                                        <th scope="col" class="py-1 text-end font-normal">{{ $agency }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($elsewhere['rows'] as $line)
                                    <tr class="border-t border-line-soft">
                                        <th scope="row" class="py-2 text-start font-normal">{{ $line['category'] }}</th>
                                        @foreach ($line['counts'] as $count)
                                            <td class="py-2 text-end font-semibold tabular">{{ $count }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </x-av.card>
            @endif
        </div>
    </div>
</x-filament-panels::page>
