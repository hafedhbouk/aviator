{{-- « Import et sauvegarde » : BO-Outils (docs/ui/ecrans/17-statistiques-administration.md).
     Bloc « Import des clients depuis Excel » seul : étapes en pastilles, fichier contrôlé, rapport en 4 tuiles,
     tableau des anomalies, import par paquets (un paquet par rafraîchissement). Puis « Reprise des données »
     (phase 10, D95, partials/data-migration). Puis « Sauvegardes » (D101, partials/backups) et « Mes notifications »
     (J-13, phase 9), côte à côte comme sur la maquette. --}}
@use('App\Enums\CustomerImportOutcome')
@use('App\Enums\CustomerImportStatus')
@use('App\Support\Ui\Tone')
@php
    /** @var \App\Filament\Pages\ToolsPage $this */

    $import = $this->currentImport();
    $status = $import?->status;
    $columns = $import !== null ? $this->columns() : null;
    $anomalies = $import !== null && $status !== CustomerImportStatus::Importing ? $this->anomalies() : [];
    $done = $status === CustomerImportStatus::Imported;
    $steps = [
        ['1. Fichier', $import !== null],
        ['2. Colonnes', $import !== null],
        ['3. Contrôle', $import !== null],
        ['4. Import', $done],
    ];
    $tiles = $import === null ? [] : [
        [Tone::Success, $import->readyCount(), $done ? 'clients importés, prêts à louer' : 'clients prêts à importer'],
        [Tone::Info, $import->duplicate_count, 'doublons non importés (même pièce, permis ou téléphone)'],
        [Tone::Warning, $import->incomplete_count, $done ? 'sans pièce ni permis : importés, à compléter en agence' : 'sans pièce ni permis : à compléter en agence'],
        [Tone::Danger, $import->anomaly_count, 'lignes rejetées (anomalies)'],
    ];
    $fmt = fn (int $value): string => number_format($value, 0, ',', "\u{202F}");
    $fileMeta = $import === null ? '' : collect([
        $fmt($import->total_rows).' lignes',
        $columns !== null ? $columns['recognized'].' colonnes reconnues sur '.$columns['total'] : null,
        'format du modèle, fichier réel à confirmer (Q18)',
        $done ? 'importé le '.\App\Support\Ui\Format::date($import->imported_at) : 'contrôlé le '.\App\Support\Ui\Format::date($import->simulated_at),
    ])->filter()->implode(' · ');
@endphp

<x-filament-panels::page>
    <x-av.card>
        <div class="flex flex-col gap-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-title-3 font-semibold text-ink">Import des clients depuis Excel</h2>
                <ol class="flex flex-wrap gap-2" aria-label="Étapes de l'import">
                    @foreach ($steps as [$label, $reached])
                        <li @class([
                            'inline-flex items-center gap-1 rounded-pill px-2.5 py-1 text-caption font-semibold',
                            'bg-success-50 text-success-700' => $reached,
                            'bg-neutral-50 text-neutral-700' => ! $reached,
                        ])>
                            @if ($reached)<span aria-hidden="true">✓</span><span class="sr-only">fait :</span>@endif
                            {{ $label }}
                        </li>
                    @endforeach
                </ol>
            </div>

            @if ($import === null)
                <x-av.state kind="empty" title="Aucun fichier contrôlé" class="rounded-lg border border-dashed border-line-strong">
                    Fichier Excel ou CSV au format du modèle de colonnes (type, prénom, nom ou raison sociale, téléphone, pièce, permis, agence d'origine…).
                    Le contrôle lit le fichier sans rien écrire : doublons, anomalies et fiches à compléter sont listés avant l'import.
                    <x-slot:action>
                        {{ $this->uploadAction }}
                    </x-slot:action>
                </x-av.state>
            @else
                <div class="flex flex-col gap-2 rounded-lg border border-line px-4 py-3 md:flex-row md:items-center md:justify-between">
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="rounded-sm border border-success-200 bg-success-50 px-1.5 py-0.5 text-caption font-bold text-success-700">
                            {{ mb_strtoupper(pathinfo($import->file_path, PATHINFO_EXTENSION)) }}
                        </span>
                        <div class="min-w-0">
                            <p class="truncate text-body font-semibold text-ink">{{ $import->original_name }}</p>
                            <p class="text-caption text-muted tabular">{{ $fileMeta }}</p>
                        </div>
                    </div>
                    @if ($columns !== null && $columns['ignored'] !== [])
                        <p class="text-caption text-muted">{{ (count($columns['ignored']) > 1 ? 'Colonnes ignorées' : 'Colonne ignorée').' : '.collect($columns['ignored'])->map(fn ($c) => '« '.$c.' »')->implode(', ') }}</p>
                    @endif
                </div>

                @if ($status === CustomerImportStatus::Importing)
                    <div wire:poll.750ms="step" class="flex flex-col gap-3 rounded-lg border border-line px-4 py-4" aria-live="polite">
                        <p class="text-body font-semibold text-ink">Import en cours : gardez cette page ouverte.</p>
                        <x-av.progress :value="$import->total_rows > 0 ? intdiv($this->processed() * 100, $import->total_rows) : 0"
                                       :legend="$fmt($this->processed()).' / '.$fmt($import->total_rows).' lignes traitées, par paquets de '.\App\Domain\Crm\Import\CustomerImporter::BATCH.' ; reprise automatique là où il s\'est arrêté'" />
                    </div>
                @else
                    @if ($done)
                        <x-av.alert tone="success">
                            {{ \App\Filament\Pages\ToolsPage::clients($import->imported_count) }} importés ; rapport téléchargeable et import inscrit au journal d'audit.
                        </x-av.alert>
                    @endif

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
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
                                        <th scope="col" class="px-4 py-2 font-semibold">Client</th>
                                        <th scope="col" class="px-4 py-2 font-semibold">Anomalie</th>
                                        <th scope="col" class="hidden px-4 py-2 font-semibold md:table-cell">Traitement proposé</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($anomalies as $row)
                                        @php($rejected = $row['outcome'] === CustomerImportOutcome::Rejected)
                                        <tr class="border-t border-line align-top">
                                            <td class="px-4 py-3 tabular">{{ $row['line'] }}</td>
                                            <td class="px-4 py-3">{{ $row['name'] ?? '(vide)' }}</td>
                                            <td @class(['px-4 py-3', 'text-danger-700' => $rejected, 'text-warning-700' => ! $rejected])>
                                                <span aria-hidden="true">{{ $rejected ? '■' : '▲' }}</span> {{ $row['message'] ?? $row['outcome']->label() }}
                                            </td>
                                            <td class="hidden px-4 py-3 text-ink-700 md:table-cell">{{ $row['outcome']->treatment() }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if (count($anomalies) >= \App\Domain\Crm\Import\CustomerImporter::PREVIEW)
                            <p class="text-caption text-muted">Les {{ \App\Domain\Crm\Import\CustomerImporter::PREVIEW }} premières lignes sont affichées ; le rapport les contient toutes.</p>
                        @endif
                    @endif

                    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                        <p class="text-caption text-muted">
                            @if ($done)
                                Les doublons et les lignes rejetées n'ont pas été importés ; le rapport reste téléchargeable.
                            @else
                                Aucune donnée n'est écrite avant de lancer l'import. Le rapport reste téléchargeable.
                            @endif
                        </p>
                        <div class="flex flex-wrap gap-2">
                            @foreach ([$this->downloadReportAction, $this->uploadAction, $this->importAction] as $action)
                                @if ($action->isVisible())
                                    {{ $action }}
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endif
            @endif
        </div>
    </x-av.card>

    @if ($this->canMigrate())
        @include('filament.pages.partials.data-migration')
    @endif

    <div class="grid min-w-0 grid-cols-1 items-start gap-4 xl:grid-cols-2">
        @include('filament.pages.partials.backups', ['backup' => $this->backupStatus()])

        @livewire(\App\Livewire\MyNotificationsPanel::class)
    </div>
</x-filament-panels::page>
