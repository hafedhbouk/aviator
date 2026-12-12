{{-- « Reprise des données de l'ancien système » (phase 10, J-07, D95), dans « Import et sauvegarde », super admin
     (`data.migrate`). Un type à la fois, dans l'ordre d'import : choix du type (dernier état de chaque type),
     prérequis manquants, fichier contrôlé, rapport en 3 tuiles, tableau des anomalies, import par paquets
     (un paquet par rafraîchissement). Même déroulé que l'import des clients ; règles : App\Domain\Migration\Migrator. --}}
@use('App\Enums\MigrationRowOutcome')
@use('App\Enums\MigrationRunStatus')
@use('App\Support\Ui\Tone')
@php
    /** @var \App\Filament\Pages\ToolsPage $this */

    $type = $this->currentMigrationType();
    $types = $this->migrationTypes();
    $available = collect($types)->firstWhere('type', $type)['available'] ?? false;
    $missing = $available ? $this->migrationPrerequisites() : [];
    $run = $this->currentMigrationRun();
    $status = $run?->status;
    $done = $status === MigrationRunStatus::Imported;
    $columns = $run !== null ? $this->migrationColumns() : null;
    $anomalies = $run !== null && $status !== MigrationRunStatus::Importing ? $this->migrationAnomalies() : [];
    $fmt = fn (int $value): string => number_format($value, 0, ',', "\u{202F}");
    $tiles = $run === null ? [] : [
        [Tone::Success, $run->ready_count, $done ? 'lignes importées' : 'lignes prêtes à importer'],
        [Tone::Warning, $run->skipped_count, 'déjà présentes, ignorées (jamais écrasées)'],
        [Tone::Danger, $run->rejected_count, 'lignes rejetées (anomalies)'],
    ];
    $fileMeta = $run === null ? '' : collect([
        $fmt($run->total_rows).' lignes',
        $columns !== null ? $columns['recognized'].' colonnes reconnues sur '.$columns['total'] : null,
        $done ? 'importé le '.\App\Support\Ui\Format::date($run->imported_at) : 'contrôlé le '.\App\Support\Ui\Format::date($run->simulated_at),
    ])->filter()->implode(' · ');
@endphp

<x-av.card>
    <div class="flex flex-col gap-4">
        <div class="flex flex-col gap-1">
            <h2 class="text-title-3 font-semibold text-ink">Reprise des données de l'ancien système</h2>
            <p class="text-caption text-muted">
                Dans l'ordre : paramétrage et clients d'abord, puis chaque type ci-dessous. Chaque ligne porte sa référence d'origine :
                un fichier relancé n'importe jamais deux fois le même objet. Modèles de colonnes : docs/reprise/modeles_fichiers.md.
            </p>
        </div>

        <div class="flex flex-wrap gap-2" role="tablist" aria-label="Type de données à reprendre">
            @foreach ($types as $entry)
                @php($selected = $entry['type'] === $type)
                <button type="button" role="tab" aria-selected="{{ $selected ? 'true' : 'false' }}"
                        wire:click="selectMigrationType('{{ $entry['type']->value }}')"
                        @class([
                            'inline-flex min-h-9 items-center gap-2 rounded-pill border px-3 py-1 text-label font-semibold',
                            'border-marine bg-marine text-white' => $selected,
                            'border-line-strong bg-surface text-ink hover:bg-bg' => ! $selected,
                        ])>
                    <span class="tabular">{{ $entry['type']->position() }}.</span>
                    <span>{{ $entry['type']->label() }}</span>
                    @if (! $entry['available'])
                        <x-av.badge tone="neutral" glyph="○" label="À venir" />
                    @elseif ($entry['latest'] !== null)
                        <x-av.badge :status="$entry['latest']->status" />
                    @endif
                </button>
            @endforeach
        </div>

        @if (! $available)
            <x-av.state kind="empty" title="Reprise pas encore disponible" class="rounded-lg border border-dashed border-line-strong">
                La reprise « {{ $type->label() }} » arrive dans un prochain lot de la phase 10. Préparez le fichier « {{ $type->fileName() }} » au format du modèle de colonnes.
            </x-av.state>
        @else
            @if ($missing !== [])
                <x-av.alert tone="warning" title="Import impossible pour l'instant">
                    {{ implode(' ; ', $missing) }}.
                </x-av.alert>
            @endif

            @if ($run === null)
                <x-av.state kind="empty" title="Aucun fichier contrôlé" class="rounded-lg border border-dashed border-line-strong">
                    Fichier « {{ $type->fileName() }} » (Excel ou CSV) au format du modèle de colonnes. Le contrôle lit le fichier sans rien écrire :
                    lignes déjà présentes et anomalies sont listées avant l'import.
                    <x-slot:action>
                        {{ $this->migrationUploadAction }}
                    </x-slot:action>
                </x-av.state>
            @else
                <div class="flex flex-col gap-2 rounded-lg border border-line px-4 py-3 md:flex-row md:items-center md:justify-between">
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="rounded-sm border border-success-200 bg-success-50 px-1.5 py-0.5 text-caption font-bold text-success-700">
                            {{ mb_strtoupper(pathinfo($run->file_path, PATHINFO_EXTENSION)) }}
                        </span>
                        <div class="min-w-0">
                            <p class="truncate text-body font-semibold text-ink">{{ $run->original_name }}</p>
                            <p class="text-caption text-muted tabular">{{ $fileMeta }}</p>
                        </div>
                        <x-av.badge :status="$run->status" />
                    </div>
                    @if ($columns !== null && $columns['ignored'] !== [])
                        <p class="text-caption text-muted">{{ (count($columns['ignored']) > 1 ? 'Colonnes ignorées' : 'Colonne ignorée').' : '.collect($columns['ignored'])->map(fn ($c) => '« '.$c.' »')->implode(', ') }}</p>
                    @endif
                </div>

                @if ($status === MigrationRunStatus::Importing)
                    <div wire:poll.750ms="migrationStep" class="flex flex-col gap-3 rounded-lg border border-line px-4 py-4" aria-live="polite">
                        <p class="text-body font-semibold text-ink">Import en cours : gardez cette page ouverte.</p>
                        <x-av.progress :value="$run->total_rows > 0 ? intdiv($this->migrationProcessed() * 100, $run->total_rows) : 0"
                                       :legend="$fmt($this->migrationProcessed()).' / '.$fmt($run->total_rows).' lignes traitées, par paquets de '.\App\Domain\Migration\Migrator::BATCH.' ; reprise automatique là où il s\'est arrêté'" />
                    </div>
                @else
                    @if ($done)
                        <x-av.alert tone="success">
                            {{ \App\Filament\Pages\ToolsPage::lines($run->ready_count) }} importée{{ $run->ready_count > 1 ? 's' : '' }} ; rapport téléchargeable et reprise inscrite au journal d'audit.
                        </x-av.alert>
                    @endif

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        @foreach ($tiles as [$tone, $value, $label])
                            <div class="flex flex-col gap-1 rounded-lg border px-4 py-3 {{ $tone->alertClasses() }}">
                                <span class="text-kpi font-bold tabular">{{ $fmt($value) }}</span>
                                <span class="text-label">{{ $label }}</span>
                            </div>
                        @endforeach
                    </div>

                    @if ($anomalies !== [])
                        <div class="overflow-x-auto rounded-lg border border-line">
                            <table class="w-full text-left text-body">
                                <thead class="bg-bg text-label text-ink-700">
                                    <tr>
                                        <th scope="col" class="px-4 py-2 font-semibold">Ligne</th>
                                        <th scope="col" class="px-4 py-2 font-semibold">Référence d'origine</th>
                                        <th scope="col" class="px-4 py-2 font-semibold">Anomalie</th>
                                        <th scope="col" class="hidden px-4 py-2 font-semibold md:table-cell">Traitement</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($anomalies as $row)
                                        @php($rejected = $row['outcome'] === MigrationRowOutcome::Rejected)
                                        <tr class="border-t border-line align-top">
                                            <td class="px-4 py-3 tabular">{{ $row['line'] }}</td>
                                            <td class="px-4 py-3">{{ $row['reference'] ?? '(vide)' }}@if ($row['label'] !== null)<span class="block text-caption text-muted">{{ $row['label'] }}</span>@endif</td>
                                            <td @class(['px-4 py-3', 'text-danger-700' => $rejected, 'text-warning-700' => ! $rejected])>
                                                <span aria-hidden="true">{{ $row['outcome']->glyph() }}</span> {{ $row['message'] ?? $row['outcome']->label() }}
                                            </td>
                                            <td class="hidden px-4 py-3 text-ink-700 md:table-cell">{{ $row['outcome']->treatment() }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if (count($anomalies) >= \App\Domain\Migration\Migrator::PREVIEW)
                            <p class="text-caption text-muted">Les {{ \App\Domain\Migration\Migrator::PREVIEW }} premières lignes sont affichées ; le rapport les contient toutes.</p>
                        @endif
                    @endif

                    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                        <p class="text-caption text-muted">
                            @if ($done)
                                Les lignes déjà présentes et les lignes rejetées n'ont pas été importées ; le rapport reste téléchargeable.
                            @else
                                Rien n'est écrit avant de lancer l'import. Le rapport reste téléchargeable.
                            @endif
                        </p>
                        <div class="flex flex-wrap gap-2">
                            @foreach ([$this->migrationReportAction, $this->migrationUploadAction, $this->migrationImportAction] as $action)
                                @if ($action->isVisible())
                                    {{ $action }}
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endif
            @endif
        @endif

        <section aria-labelledby="reconciliation-title" class="flex flex-col gap-3 border-t border-line pt-4">
            <div class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
                <div>
                    <h3 id="reconciliation-title" class="text-label font-semibold text-ink">Rapprochement (D104)</h3>
                    <p class="text-caption text-muted">À comparer aux totaux de l’ancien système, puis à faire signer par la direction. Un écart non expliqué suspend la bascule.</p>
                </div>
                {{ $this->migrationReconciliationAction }}
            </div>
            <div class="relative min-w-0 max-w-full overflow-x-auto">
                <table class="w-full text-label">
                    <thead>
                        <tr class="border-b border-line text-caption text-ink-700">
                            <th scope="col" class="py-2 pe-3 text-start font-medium">Section</th>
                            <th scope="col" class="px-3 py-2 text-start font-medium">Ligne</th>
                            <th scope="col" class="px-3 py-2 text-end font-medium">Nombre</th>
                            <th scope="col" class="ps-3 py-2 text-end font-medium">Montant</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->reconciliationLines() as [$section, $label, $count, $amount])
                            <tr @class(['border-b border-line last:border-b-0', 'font-semibold' => $label === 'Total'])>
                                <td class="py-2 pe-3 text-ink-700">{{ $section }}</td>
                                <td class="px-3 py-2 text-ink">{{ $label }}</td>
                                <td class="px-3 py-2 text-end text-ink tabular">{{ $count }}</td>
                                <td class="ps-3 py-2 text-end text-ink tabular">{{ $amount === null ? '' : \App\Support\Ui\Format::money($amount) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-av.card>
