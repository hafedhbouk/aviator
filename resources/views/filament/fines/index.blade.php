{{-- Registre des amendes (lot E6) avec le tableau de l'année (complément « Évolutions du parc », lot C4, scénario 4) :
     chiffres de l'année dans la portée de l'utilisateur, par agence ; clients récidivistes au siège seulement, et seulement
     si le paramètre est activé (Q149). Aucun calcul ici : FineYearBoard, préparé par la page. --}}
@php
    /** @var \App\Filament\Resources\Fines\Pages\ListFines $this */
    $board = $this->board();
    $select = 'h-9 rounded-md border border-line-strong bg-surface px-3 text-body text-ink';
@endphp

<x-filament-panels::page>
    <section aria-labelledby="fines-year" class="av-card flex min-w-0 flex-col gap-4 rounded-lg border border-line bg-surface px-5 py-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="fines-year" class="text-title-3 font-semibold text-ink">{{ $board['title'] }}</h2>
            <label class="inline-flex items-center gap-2 text-label font-semibold text-ink-700">Année
                <select wire:model.live="year" class="{{ $select }}">
                    @foreach ($this->yearOptions() as $option)
                        <option value="{{ $option }}">{{ $option }}</option>
                    @endforeach
                </select>
            </label>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($board['tiles'] as $tile)
                <x-av.kpi-tile :label="$tile['label']" :value="$tile['value']" :tone="$tile['tone']" />
            @endforeach
        </div>

        @if ($board['agencies'] !== [])
            <div class="overflow-x-auto">
                <table class="w-full text-body">
                    <caption class="sr-only">Amendes de l’année par agence</caption>
                    <thead>
                        <tr class="bg-bg text-start text-label text-ink-700">
                            <th scope="col" class="px-3 py-2 text-start font-semibold">Agence</th>
                            <th scope="col" class="px-3 py-2 text-end font-semibold">Amendes</th>
                            <th scope="col" class="px-3 py-2 text-end font-semibold">À traiter</th>
                            <th scope="col" class="px-3 py-2 text-end font-semibold">Échéance proche</th>
                            <th scope="col" class="px-3 py-2 text-end font-semibold">À la charge d’Aviator</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($board['agencies'] as $row)
                            <tr class="border-t border-line-soft">
                                <th scope="row" class="px-3 py-2 text-start font-semibold text-ink">{{ $row['agency'] }}</th>
                                <td class="px-3 py-2 text-end tabular">{{ $row['count'] }}</td>
                                <td class="px-3 py-2 text-end tabular">{{ $row['pending'] }}</td>
                                <td class="px-3 py-2 text-end tabular">{{ $row['due_soon'] }}</td>
                                <td class="px-3 py-2 text-end tabular">{{ $row['charged'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-av.state>Aucune amende cette année.</x-av.state>
        @endif

        @if ($board['repeat_offenders'] !== null)
            <div class="flex flex-col gap-2">
                <h3 class="text-label font-semibold text-ink">Clients récidivistes signalés</h3>
                <p class="text-caption text-ink-700">Information seulement : aucune conséquence sur les locations.</p>
                @if ($board['repeat_offenders'] === [])
                    <p class="text-caption text-ink-700">Aucun client signalé.</p>
                @else
                    <ul class="flex flex-col gap-1 text-body">
                        @foreach ($board['repeat_offenders'] as $offender)
                            <li class="flex flex-wrap gap-x-2">
                                <span class="font-semibold text-ink">{{ $offender['customer'] }}</span>
                                <span class="tabular text-ink-700">{{ $offender['count'] }} amendes · {{ implode(', ', $offender['fines']) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif
    </section>

    {{ $this->table }}
</x-filament-panels::page>
