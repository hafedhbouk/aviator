{{-- Onglet « Santé » de la fiche du véhicule (avenant « Évolutions du parc », lot E3) : lu dans
     App\Domain\Fleet\Health\HealthReport ; hauteurs des barres par ChartScale ; aucun calcul métier ici. --}}
@use('App\Support\Ui\ChartScale')
@use('App\Support\Ui\Format')
@php
    /** @var \App\Domain\Fleet\Health\HealthReport $report */
    $level = $report->level();
    $alerts = $report->alerts();
    $heights = ChartScale::widths(array_map(fn (array $row) => $row['km'], $report->monthlyKm));
@endphp

<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center gap-3">
        <x-av.badge :status="$level" />
        <span class="text-label text-muted">
            {{ count($alerts) === 0 ? 'Aucune alerte' : (count($alerts) === 1 ? '1 alerte' : count($alerts).' alertes') }}
            · situation au {{ Format::date(now()) }}
        </span>
    </div>

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
        <x-av.card title="Échéances">
            <dl class="flex flex-col divide-y divide-line">
                @foreach ($report->deadlines as $point)
                    <div class="flex items-start justify-between gap-3 py-2">
                        <div class="min-w-0">
                            <dt class="text-body font-semibold text-ink">{{ $point->label }}</dt>
                            <dd class="text-caption text-muted">{{ $point->detail }}</dd>
                        </div>
                        <x-av.badge :tone="$point->level->tone()" :glyph="$point->level->glyph()" :label="$point->status" />
                    </div>
                @endforeach
                <div class="flex items-start justify-between gap-3 py-2">
                    <dt class="text-body font-semibold text-ink">Départ en location</dt>
                    @if ($report->canDepart())
                        <x-av.badge tone="success" glyph="●" label="Autorisé" />
                    @else
                        <x-av.badge tone="danger" glyph="!" label="Bloqué" />
                    @endif
                </div>
            </dl>
        </x-av.card>

        <x-av.card title="Entretien">
            @if ($report->maintenance === [])
                <p class="text-body text-muted">Aucun plan d'entretien actif. Ajoutez-en un dans l'onglet « Plans d'entretien ».</p>
            @else
                <dl class="flex flex-col divide-y divide-line">
                    @foreach ($report->maintenance as $point)
                        <div class="flex items-start justify-between gap-3 py-2">
                            <div class="min-w-0">
                                <dt class="text-body font-semibold text-ink">{{ $point->label }}</dt>
                                <dd class="text-caption text-muted">{{ $point->detail }}</dd>
                            </div>
                            <x-av.badge :tone="$point->level->tone()" :glyph="$point->level->glyph()" :label="$point->status" />
                        </div>
                    @endforeach
                </dl>
                <p class="mt-2 text-caption text-muted">Date estimée d'après le kilométrage des derniers mois : indication, pas un engagement.</p>
            @endif
        </x-av.card>

        <x-av.card title="État mécanique">
            @if ($report->mechanical === [])
                <p class="text-body text-muted">Aucune check-list mécanique au retour pour l'instant.</p>
            @else
                <p class="text-caption text-muted">Dernier {{ $report->mechanicalSource }}</p>
                <dl class="mt-1 flex flex-col divide-y divide-line">
                    @foreach ($report->mechanical as $point)
                        <div class="flex items-start justify-between gap-3 py-2">
                            <div class="min-w-0">
                                <dt class="text-body font-semibold text-ink">{{ $point->label }}</dt>
                                @if (filled($point->detail))
                                    <dd class="text-caption text-muted">{{ $point->detail }}</dd>
                                @endif
                            </div>
                            <x-av.badge :tone="$point->level->tone()" :glyph="$point->level->glyph()" :label="$point->status" />
                        </div>
                    @endforeach
                </dl>
            @endif
        </x-av.card>

        <x-av.card title="Kilométrage">
            <p class="text-title-3 font-semibold text-ink tabular">{{ Format::km($report->vehicle->mileage) }}</p>
            <p class="text-caption text-muted">{{ Format::km($report->kmLast12Months) }} sur 12 mois</p>
            <figure class="mt-3" aria-label="Kilomètres par mois">
                <div class="flex h-20 items-end gap-1" aria-hidden="true">
                    @foreach ($report->monthlyKm as $index => $row)
                        <div class="flex h-full flex-1 items-end">
                            <div class="w-full rounded-t-sm bg-lagon" style="height: {{ $heights[$index] }}%"></div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-1 flex gap-1 text-caption text-muted" aria-hidden="true">
                    @foreach ($report->monthlyKm as $row)
                        <span class="flex-1 text-center">{{ mb_strtoupper(mb_substr($row['month']->locale('fr')->isoFormat('MMM'), 0, 1)) }}</span>
                    @endforeach
                </div>
                <table class="sr-only">
                    <caption>Kilomètres parcourus par mois</caption>
                    <tbody>
                        @foreach ($report->monthlyKm as $row)
                            <tr><th scope="row">{{ $row['month']->locale('fr')->isoFormat('MMMM YYYY') }}</th><td>{{ Format::km($row['km']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </figure>
        </x-av.card>

        <x-av.card title="Immobilisations et sinistres">
            <p class="text-body text-ink"><span class="font-semibold tabular">{{ Format::days($report->immobilisedDays12Months) }}</span> d'immobilisation sur 12 mois</p>
            @if ($report->other === [])
                <p class="mt-2 text-caption text-muted">Aucune immobilisation en cours, aucun sinistre ni dommage ouvert.</p>
            @else
                <dl class="mt-2 flex flex-col divide-y divide-line">
                    @foreach ($report->other as $point)
                        <div class="flex items-start justify-between gap-3 py-2">
                            <div class="min-w-0">
                                <dt class="text-body font-semibold text-ink">{{ $point->label }}</dt>
                                <dd class="text-caption text-muted">{{ $point->detail }}</dd>
                            </div>
                            <x-av.badge :tone="$point->level->tone()" :glyph="$point->level->glyph()" :label="$point->status" />
                        </div>
                    @endforeach
                </dl>
            @endif
        </x-av.card>

        <x-av.card title="Alertes">
            @if ($alerts === [])
                <p class="text-body text-muted">Rien à signaler.</p>
            @else
                <ul class="flex flex-col gap-2">
                    @foreach ($alerts as $point)
                        <li class="flex items-start gap-2 text-body text-ink">
                            <x-av.badge :tone="$point->level->tone()" :glyph="$point->level->glyph()" :label="$point->level->label()" />
                            <span>{{ $point->sentence() }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-av.card>
    </div>
</div>
