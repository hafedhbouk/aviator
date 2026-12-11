{{-- Journal d'audit (BO-Audit, docs/ui/ecrans/17, D92) : pastilles de type, utilisateur, jour ; liste à
     gauche (chaque ligne est un bouton), détail de la ligne choisie à droite. Lecture seule. --}}
@php
    /** @var \App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs $this */
    $entries = $this->entries();
    $detail = $this->detail();
    $select = 'h-9 rounded-md border border-line-strong bg-surface px-3 text-body text-ink';
@endphp

<x-filament-panels::page>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div role="group" aria-label="Type d'opération" class="flex flex-wrap gap-1.5">
            @foreach ($this->filters() as $filter)
                <button type="button" wire:click="filterCategory(@js($filter['value']))"
                        aria-pressed="{{ $filter['active'] ? 'true' : 'false' }}"
                        @class([
                            'inline-flex h-9 items-center rounded-pill border px-3 text-label font-semibold',
                            'border-marine bg-marine text-white' => $filter['active'],
                            'border-line-strong bg-surface text-ink hover:bg-bg' => ! $filter['active'],
                        ])>{{ $filter['label'] }}</button>
            @endforeach
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <label class="inline-flex items-center gap-2 text-label font-semibold text-ink-700">Utilisateur
                <select wire:model.live="causer" class="{{ $select }}">
                    <option value="">Tous</option>
                    @foreach ($this->causerOptions() as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="inline-flex items-center gap-2 text-label font-semibold text-ink-700">Jour
                <input type="date" wire:model.live="day" class="{{ $select }}">
            </label>
        </div>
    </div>

    <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <section aria-label="Entrées du journal" class="av-card min-w-0 overflow-hidden rounded-lg border border-line bg-surface">
            <div class="overflow-x-auto">
                <table class="w-full min-w-2xl text-label">
                    <thead class="bg-bg text-caption font-semibold text-ink-700">
                        <tr>
                            <th scope="col" class="px-4 py-2.5 text-start">Heure</th>
                            <th scope="col" class="px-4 py-2.5 text-start">Utilisateur</th>
                            <th scope="col" class="px-4 py-2.5 text-start">Opération</th>
                            <th scope="col" class="px-4 py-2.5 text-start">Type</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($entries['rows'] as $row)
                            <tr wire:key="entry-{{ $row['id'] }}" @class(['border-t border-line', 'bg-lagon-50' => $row['selected']])>
                                <td class="px-4 py-2.5 whitespace-nowrap tabular">{{ $row['time'] }}</td>
                                <td class="px-4 py-2.5">{{ $row['user'] }}</td>
                                <td class="px-4 py-2.5">
                                    <button type="button" wire:click="select({{ $row['id'] }})" aria-pressed="{{ $row['selected'] ? 'true' : 'false' }}" class="text-start">
                                        <span class="block font-semibold text-ink">{{ $row['operation'] }}</span>
                                        @if ($row['object'] !== null)
                                            <span class="block text-caption text-muted">{{ $row['object'] }}</span>
                                        @endif
                                    </button>
                                </td>
                                <td class="px-4 py-2.5"><x-av.badge :status="$row['category']" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-4 text-body text-muted">Aucune entrée pour ces filtres.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($entries['more'])
                <footer class="border-t border-line px-4 py-3">
                    <x-av.button variant="secondary" size="sm" wire:click="more">Afficher plus</x-av.button>
                </footer>
            @endif
        </section>

        <aside aria-label="Détail de l'entrée" class="av-card min-w-0 rounded-lg border border-line bg-surface px-5 py-4">
            @if ($detail === null)
                <p class="text-body text-muted">Choisissez une ligne pour voir son détail.</p>
            @else
                <div class="mb-1 flex items-start justify-between gap-2">
                    <h2 class="text-title-3 font-semibold text-ink">{{ $detail['title'] }}</h2>
                    <x-av.badge :status="$detail['category']" />
                </div>
                <p class="mb-3 text-caption text-muted">{{ $detail['meta'] }}</p>
                @if ($detail['changes'] !== [])
                    <x-av.diff-table :rows="$detail['changes']" class="mb-3" />
                @endif
                @if ($detail['context'] !== [])
                    <dl class="mb-3 grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1 text-label">
                        @foreach ($detail['context'] as $item)
                            <dt class="text-muted">{{ $item['key'] }}</dt>
                            <dd class="break-all text-ink">{{ $item['value'] }}</dd>
                        @endforeach
                    </dl>
                @endif
                <p class="text-caption text-muted">Adresse IP · appareil : {{ $detail['origin'] }}</p>
            @endif
        </aside>
    </div>
</x-filament-panels::page>
