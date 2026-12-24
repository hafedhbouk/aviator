{{-- Planning (BO-Planning) : pastilles d'agence, catégorie, frise de 14 jours par véhicule (guava/calendar 3.2.2
     figé, D35), légende sous la frise. Glisser-déposer : non (D38, décision C3). Encart des réservations par
     catégorie à affecter, avec l'action existante AssignVehicle (C-05). --}}
<x-filament-panels::page>
    <style>
        /* Blocs d'une autre agence ou sans lien : « Occupé », non cliquables (contournement 2, D35). */
        .planning-occupied { pointer-events: none; opacity: .85; }
    </style>

    <div class="flex flex-wrap items-center gap-3 rounded-lg border border-line bg-surface px-4 py-3">
        <div role="tablist" aria-label="Agence" class="flex flex-wrap gap-2">
            <button type="button" role="tab" wire:click="$set('agencyId', null)"
                aria-selected="{{ $this->agencyFilter() === null ? 'true' : 'false' }}"
                @class([
                    'h-9 rounded-pill px-4 text-label font-semibold',
                    'bg-marine text-white' => $this->agencyFilter() === null,
                    'border border-line-strong bg-surface text-ink hover:bg-bg' => $this->agencyFilter() !== null,
                ])>Toutes</button>
            @foreach ($this->agencyPills() as $agency)
                <button type="button" role="tab" wire:click="$set('agencyId', {{ $agency['id'] }})"
                    aria-selected="{{ $this->agencyFilter() === $agency['id'] ? 'true' : 'false' }}"
                    @class([
                        'inline-flex h-9 items-center gap-2 rounded-pill px-4 text-label font-semibold',
                        'bg-marine text-white' => $this->agencyFilter() === $agency['id'],
                        'border border-line-strong bg-surface text-ink hover:bg-bg' => $this->agencyFilter() !== $agency['id'],
                    ])>
                    <span class="{{ $agency['dot'] }} size-2 rounded-pill" aria-hidden="true"></span>{{ $agency['name'] }}
                </button>
            @endforeach
        </div>
        <label class="ms-auto inline-flex items-center gap-2 text-label font-semibold text-ink-700">Catégorie
            <select wire:model.live="categoryId" class="h-9 rounded-md border border-line-strong bg-surface px-3 text-body text-ink">
                <option value="">Toutes</option>
                @foreach ($this->categories() as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </label>
    </div>

    @include('filament.pages.partials.planning-mobile')

    @php($toAssign = $this->toAssign())
    @if ($toAssign !== [])
        @php($agencyNames = $this->agencies())
        <section aria-labelledby="to-assign" class="rounded-lg border border-info-200 bg-info-50 px-4 py-3">
            <h2 id="to-assign" class="text-body font-semibold text-ink">
                <span aria-hidden="true" class="text-info">◆</span>
                {{ count($toAssign) }} réservation{{ count($toAssign) > 1 ? 's' : '' }} par catégorie à affecter à un véhicule
            </h2>
            <ul class="mt-2 flex flex-col divide-y divide-info-200">
                @foreach ($toAssign as $reservation)
                    @php($minutes = (int) now()->diffInMinutes($reservation->starts_at, false))
                    <li wire:key="assign-{{ $reservation->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 py-2 text-body">
                        <a href="{{ \App\Filament\Resources\Reservations\ReservationResource::getUrl('view', ['record' => $reservation]) }}" class="font-semibold text-lagon-700 underline tabular">{{ $reservation->number }}</a>
                        <span class="text-ink">{{ $reservation->customer->displayName() }}</span>
                        <span class="text-ink-700">{{ $reservation->category->name ?? '—' }}</span>
                        <span class="text-ink-700 tabular">départ {{ \App\Support\Ui\Format::dateTime($reservation->starts_at) }}</span>
                        <span class="text-ink-700">{{ $agencyNames[$reservation->agency_id] ?? '' }}</span>
                        @if ($minutes < 0)
                            <x-av.badge tone="danger" glyph="!" label="départ dépassé" />
                        @elseif ($minutes < 24 * 60)
                            <x-av.badge tone="warning" glyph="▲" :label="$minutes < 60 ? 'départ dans moins d’1 h' : 'départ dans '.intdiv($minutes, 60).' h'" />
                        @endif
                        <span class="ms-auto">{{ ($this->assignAction)(['reservation' => $reservation->id]) }}</span>
                    </li>
                @endforeach
            </ul>
            <p class="mt-1 text-caption text-ink-700">Affectation au plus tard au départ.</p>
        </section>
    @endif

    <div class="flex flex-col gap-6 max-md:hidden">
    @livewire(\App\Filament\Planning\PlanningCalendar::class, ['agencyId' => $this->agencyFilter(), 'categoryId' => $this->categoryFilter()], key('planning-'.($this->agencyFilter() ?? 'all').'-'.($this->categoryFilter() ?? 'all').'-'.$this->revision))

    <ul aria-label="Légende du planning" class="flex flex-wrap gap-x-5 gap-y-2 text-caption text-ink-700">
        <li class="inline-flex items-center gap-2"><span class="av-plan-contract inline-block h-3 w-5 rounded-sm" aria-hidden="true"></span>▶ Contrat en cours</li>
        <li class="inline-flex items-center gap-2"><span class="av-plan-reservation inline-block h-3 w-5 rounded-sm" aria-hidden="true"></span>◆ Réservation confirmée</li>
        <li class="inline-flex items-center gap-2"><span class="av-plan-maintenance inline-block h-3 w-5 rounded-sm" aria-hidden="true"></span>▲ Maintenance</li>
        <li class="inline-flex items-center gap-2"><span class="av-plan-unavailability inline-block h-3 w-5 rounded-sm" aria-hidden="true"></span>■ Immobilisation</li>
        <li class="inline-flex items-center gap-2"><span class="av-plan-occupied inline-block h-3 w-5 rounded-sm" aria-hidden="true"></span>⇄ Transfert entre agences</li>
        <li class="inline-flex items-center gap-2"><span class="av-plan-hatch inline-block h-3 w-5 rounded-sm" aria-hidden="true"></span>Délai de préparation</li>
        <li class="inline-flex items-center gap-2"><span class="planning-late inline-block h-3 w-5 rounded-sm" aria-hidden="true"></span>! Retard</li>
        <li class="inline-flex items-center gap-2"><span class="av-plan-occupied inline-block h-3 w-5 rounded-sm" aria-hidden="true"></span>○ Occupé (autre agence)</li>
    </ul>
    <p class="text-caption text-muted">Heure de Tunis. Clic sur une case libre : nouvelle réservation préremplie.</p>
    </div>
</x-filament-panels::page>
