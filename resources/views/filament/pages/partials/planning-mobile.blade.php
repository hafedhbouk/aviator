{{-- Planning sur smartphone (R-Planning-Mobile) : consultation seulement. Vue Agenda (7 jours, mouvements
     du jour lus comme « Aujourd'hui », agence de l'en-tête) ; vue Véhicules (7 cases par véhicule, blocs
     projetés selon le lecteur, Q38, filtres de la page). Points de rupture : md seulement (C35). --}}
@php
    $days = $this->agendaDays();
    $edge = [
        'success' => 'border-s-success', 'info' => 'border-s-lagon', 'brand' => 'border-s-lagon', 'warning' => 'border-s-warning',
        'danger' => 'border-s-danger', 'approval' => 'border-s-approval', 'neutral' => 'border-s-line-strong', 'dark' => 'border-s-marine',
    ];
@endphp
<section aria-label="Planning sur smartphone" class="flex flex-col gap-3 md:hidden">
    <div role="tablist" aria-label="Vue du planning" class="grid grid-cols-2 gap-1 rounded-md bg-neutral-50 p-1">
        @foreach (['agenda' => 'Agenda', 'vehicles' => 'Véhicules'] as $view => $label)
            <button type="button" role="tab" wire:click="$set('mobileView', '{{ $view }}')" aria-selected="{{ $mobileView === $view ? 'true' : 'false' }}"
                @class(['min-h-11 rounded-sm text-label font-semibold', 'bg-surface text-ink shadow-sm' => $mobileView === $view, 'text-ink-700' => $mobileView !== $view])>{{ $label }}</button>
        @endforeach
    </div>

    @if ($mobileView === 'agenda')
        <div role="tablist" aria-label="Jour" class="grid grid-cols-7 gap-1">
            @foreach ($days as $index => $day)
                <button type="button" role="tab" wire:click="$set('dayOffset', {{ $index }})" aria-selected="{{ $dayOffset === $index ? 'true' : 'false' }}"
                    @class([
                        'flex min-h-14 flex-col items-center justify-center rounded-md text-caption',
                        'bg-marine text-white' => $dayOffset === $index,
                        'border border-line bg-surface text-ink' => $dayOffset !== $index,
                    ])>
                    <span>{{ \Illuminate\Support\Str::before(\App\Support\Ui\Format::shortDay($day), ' ') }}</span>
                    <span class="text-title-3 font-bold tabular">{{ $day->day }}</span>
                </button>
            @endforeach
        </div>

        @php($movements = $this->agenda())
        <h2 class="text-title-3 font-semibold text-ink">
            {{ ucfirst(\App\Support\Ui\Format::longDay($days[$dayOffset])) }} · {{ count($movements) }} mouvement{{ count($movements) > 1 ? 's' : '' }}
        </h2>
        @forelse ($movements as $row)
            <a href="{{ $row->url }}" wire:key="agenda-{{ $row->kind }}-{{ $row->number }}"
                @class(['flex items-start gap-3 rounded-lg border border-line border-s-4 bg-surface px-4 py-3', $edge[$row->status->tone()->value] ?? 'border-s-line-strong'])>
                <span class="flex w-14 shrink-0 flex-col">
                    <span @class(['text-title-3 font-bold tabular', 'text-danger' => $row->late, 'text-ink' => ! $row->late])>{{ $row->time }}</span>
                    <span class="text-caption font-semibold uppercase text-ink-700">{{ $row->kind === \App\Filament\Pages\Today\TodayMovement::DEPARTURE ? 'Départ' : 'Retour' }}</span>
                </span>
                <span class="flex min-w-0 flex-col gap-1">
                    <span class="font-semibold text-ink">{{ $row->customer }} · {{ $row->number }}</span>
                    <span class="text-label text-ink-700">{{ $row->vehicleLabel }}</span>
                    <span class="flex flex-wrap gap-1">
                        <x-av.badge :status="$row->status" />
                        @foreach ($row->notes as $note)
                            <x-av.badge :status="$note" />
                        @endforeach
                    </span>
                </span>
            </a>
        @empty
            <x-av.state kind="empty" title="Aucun mouvement ce jour" />
        @endforelse
    @else
        <ul aria-label="Légende" class="flex flex-wrap gap-x-3 gap-y-1 text-caption text-ink-700">
            <li>▶ Contrat</li><li>◆ Réservation</li><li>▲ Maintenance</li><li>■ Immobilisation</li><li>○ Occupé</li><li>· Libre</li>
        </ul>
        <div class="flex flex-col gap-2">
            <div aria-hidden="true" class="grid grid-cols-[minmax(0,1fr)_repeat(7,1.75rem)] gap-1 text-center text-caption text-muted">
                <span></span>
                @foreach ($days as $day)
                    <span>{{ $day->day }}</span>
                @endforeach
            </div>
            @foreach ($this->vehicleWeek() as $row)
                <div wire:key="week-{{ $row['vehicle']->id }}" class="grid grid-cols-[minmax(0,1fr)_repeat(7,1.75rem)] items-center gap-1">
                    <span class="truncate text-label text-ink">{{ $row['vehicle']->plate_number }} · {{ $row['vehicle']->model }}</span>
                    @foreach ($row['days'] as $index => $entry)
                        @php([$glyph, $class] = $entry === null ? ['·', ''] : \App\Filament\Planning\PlanningCalendar::STYLES[$entry->detailed ? $entry->type->value : 'occupied'])
                        <span @class(['flex h-7 items-center justify-center rounded-sm text-caption', $class, 'border border-line bg-surface text-muted' => $entry === null])
                            title="{{ \App\Support\Ui\Format::shortDay($days[$index]) }} {{ $days[$index]->day }} : {{ $entry?->label ?? 'libre' }}">
                            <span aria-hidden="true">{{ $glyph }}</span>
                            <span class="sr-only">{{ \App\Support\Ui\Format::shortDay($days[$index]) }} {{ $days[$index]->day }} : {{ $entry?->label ?? 'libre' }}</span>
                        </span>
                    @endforeach
                </div>
            @endforeach
        </div>
    @endif

    <p class="text-caption text-muted">Pour déplacer une réservation, ouvrez-la ou passez sur tablette ou ordinateur.</p>
</section>
