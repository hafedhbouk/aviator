{{-- Maintenance et sinistres (BO-Maintenance, docs/ui/ecrans/16) : tuiles, véhicules immobilisés (G-07), entretiens
     planifiés (G-01), interventions et sinistres avec pastilles. Données mises en forme par ListMaintenanceOrders,
     lues par MaintenanceOverview dans la portée de l'utilisateur. Points de rupture md et xl seulement (C35). --}}
@php
    /** @var \App\Filament\Resources\MaintenanceOrders\Pages\ListMaintenanceOrders $this */
    $immobilised = $this->immobilisedRows();
    $plans = $this->planRows();
    $operations = $this->operationRows();
    $pills = ['all' => 'Tout', 'repair' => 'Réparations', 'maintenance' => 'Entretiens', 'incident' => 'Sinistres'];
@endphp

<x-filament-panels::page>
    <section aria-label="Indicateurs" class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
        @foreach ($this->tiles() as $tile)
            <div class="flex min-w-0 items-center gap-3 rounded-lg border border-line bg-surface px-4 py-3.5">
                <span class="{{ $tile['tone']->softCircleClasses() }} flex size-11 shrink-0 items-center justify-center rounded-lg text-title-3 font-bold tabular">{{ $tile['value'] }}</span>
                <span class="flex min-w-0 flex-col gap-0.5">
                    <span class="text-body font-semibold text-ink">{{ $tile['label'] }}</span>
                    <span class="text-caption text-muted">{{ $tile['note'] }}</span>
                </span>
            </div>
        @endforeach
    </section>

    <x-av.card title="Véhicules immobilisés (G-07)" aside="jours comptés dans le taux d'utilisation et les statistiques (I-15)" flush>
        @forelse ($immobilised as $row)
            <div @class(['flex flex-wrap items-center gap-4 px-5 py-3', 'border-t border-line' => ! $loop->first])>
                <x-av.vehicle-image :kind="$row['image']['kind']" :color="$row['image']['color']" :alt="$row['image']['alt']" format="planning" class="bg-bg" />
                <span class="flex min-w-0 flex-1 basis-60 flex-col gap-0.5">
                    @if ($row['url'])
                        <a href="{{ $row['url'] }}" class="text-body font-semibold text-ink hover:underline">{{ $row['label'] }}</a>
                    @else
                        <strong class="text-body font-semibold text-ink">{{ $row['label'] }}</strong>
                    @endif
                    <span class="text-caption text-muted">{{ $row['meta'] }}</span>
                </span>
                <x-av.badge :status="$row['status']" />
                <span class="flex min-w-28 flex-col items-end gap-0.5">
                    <strong class="text-title-3 font-bold text-ink tabular">{{ $row['days'] }}</strong>
                    <span class="text-caption text-muted">{{ $row['until'] }}</span>
                </span>
            </div>
        @empty
            <p class="px-5 py-4 text-body text-muted">Aucun véhicule immobilisé.</p>
        @endforelse
    </x-av.card>

    <div class="grid items-start gap-4 xl:grid-cols-2">
        <x-av.card title="Entretiens planifiés (G-01)" aside="par kilométrage ou par date" flush>
            @forelse ($plans as $row)
                <div @class(['flex flex-col gap-1.5 px-5 py-3', 'border-t border-line' => ! $loop->first])>
                    <div class="flex justify-between gap-3 text-label">
                        <strong class="text-ink">{{ $row['title'] }}</strong>
                        <span class="{{ $row['tone']->textClass() }} whitespace-nowrap font-semibold tabular">{{ $row['due'] }}</span>
                    </div>
                    <x-av.progress :segments="[['value' => $row['percent'], 'class' => $row['bar']]]" />
                    <span class="text-caption text-muted tabular">{{ $row['meta'] }}</span>
                </div>
            @empty
                <p class="px-5 py-4 text-body text-muted">Aucun plan d'entretien : ajoutez-en depuis la fiche d'un véhicule.</p>
            @endforelse
        </x-av.card>

        <section class="av-card min-w-0 rounded-lg border border-line bg-surface">
            <header class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4">
                <h2 class="text-title-3 font-semibold text-ink">Interventions et sinistres</h2>
                <div role="tablist" aria-label="Filtrer" class="flex flex-wrap gap-1">
                    @foreach ($pills as $value => $label)
                        <button type="button" role="tab" wire:click="setKind('{{ $value }}')"
                                aria-selected="{{ $this->kind === $value ? 'true' : 'false' }}"
                                @class([
                                    'inline-flex h-8 items-center rounded-pill px-3 text-caption font-semibold',
                                    'bg-marine text-white' => $this->kind === $value,
                                    'border border-line-strong bg-surface text-ink hover:bg-bg' => $this->kind !== $value,
                                ])>{{ $label }}</button>
                    @endforeach
                </div>
            </header>
            @forelse ($operations as $row)
                <a href="{{ $row['url'] }}" @class(['grid grid-cols-[auto_1fr_auto] items-center gap-3 px-5 py-3 text-ink hover:bg-bg', 'border-t border-line' => ! $loop->first])>
                    <span class="text-caption text-ink-700 tabular">{{ $row['date'] }}</span>
                    <span class="flex min-w-0 flex-col gap-0.5">
                        <strong class="text-label font-semibold">{{ $row['title'] }}</strong>
                        <span class="text-caption text-muted">{{ $row['meta'] }}</span>
                    </span>
                    <span class="flex flex-col items-end gap-1">
                        <strong class="text-label font-semibold tabular">{{ $row['amount'] }}</strong>
                        <x-av.badge :status="$row['status']" />
                    </span>
                </a>
            @empty
                <p class="px-5 py-4 text-body text-muted">Aucune intervention ni aucun sinistre.</p>
            @endforelse
        </section>
    </div>
</x-filament-panels::page>
