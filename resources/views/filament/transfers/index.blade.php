{{-- Transferts entre agences (lot E7) avec le tableau du mois (complément « Évolutions du parc », lot C5f, scénario 5) :
     transferts partis dans le mois, dans la portée de l'utilisateur, par agence ; frais du trajet au siège seulement (D70,
     TODO(Q158)). Aucun calcul ici : TransferMonthBoard, préparé par la page. --}}
@php
    /** @var \App\Filament\Resources\Transfers\Pages\ListTransfers $this */
    $board = $this->board();
    $select = 'h-9 rounded-md border border-line-strong bg-surface px-3 text-body text-ink';
@endphp

<x-filament-panels::page>
    <section aria-labelledby="transfers-month" class="av-card flex min-w-0 flex-col gap-4 rounded-lg border border-line bg-surface px-5 py-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="transfers-month" class="text-title-3 font-semibold text-ink">{{ $board['title'] }}</h2>
            <label class="inline-flex items-center gap-2 text-label font-semibold text-ink-700">Mois
                <select wire:model.live="month" class="{{ $select }}">
                    @foreach ($this->monthOptions() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        </div>

        <div @class(['grid gap-3 sm:grid-cols-2', 'xl:grid-cols-4' => $board['shows_costs'], 'xl:grid-cols-3' => ! $board['shows_costs']])>
            @foreach ($board['tiles'] as $tile)
                <x-av.kpi-tile :label="$tile['label']" :value="$tile['value']" :tone="$tile['tone']" />
            @endforeach
        </div>

        @if ($board['note'])
            <p class="text-caption text-ink-700">{{ $board['note'] }}</p>
        @endif

        @if ($board['agencies'] !== [])
            <div class="overflow-x-auto">
                <table class="w-full text-body">
                    <caption class="sr-only">Transferts du mois par agence</caption>
                    <thead>
                        <tr class="bg-bg text-start text-label text-ink-700">
                            <th scope="col" class="px-3 py-2 text-start font-semibold">Agence</th>
                            <th scope="col" class="px-3 py-2 text-end font-semibold">Départs</th>
                            <th scope="col" class="px-3 py-2 text-end font-semibold">Arrivées</th>
                            <th scope="col" class="px-3 py-2 text-end font-semibold">Kilomètres</th>
                            @if ($board['shows_costs'])
                                <th scope="col" class="px-3 py-2 text-end font-semibold">Frais à sa charge (HT)</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($board['agencies'] as $row)
                            <tr class="border-t border-line-soft">
                                <th scope="row" class="px-3 py-2 text-start font-semibold text-ink">{{ $row['agency'] }}</th>
                                <td class="px-3 py-2 text-end tabular">{{ $row['departures'] }}</td>
                                <td class="px-3 py-2 text-end tabular">{{ $row['arrivals'] }}</td>
                                <td class="px-3 py-2 text-end tabular">{{ $row['kilometres'] }}</td>
                                @if ($board['shows_costs'])
                                    <td class="px-3 py-2 text-end tabular">{{ $row['costs'] }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="text-caption text-ink-700">Un transfert compte dans la ligne de son agence de départ et dans celle de son agence d’arrivée.</p>
        @else
            <x-av.state>Aucun transfert parti ce mois-ci.</x-av.state>
        @endif
    </section>

    {{ $this->table }}
</x-filament-panels::page>
