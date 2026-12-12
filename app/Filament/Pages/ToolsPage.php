<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Administration\BackupStatus;
use App\Domain\Crm\Exceptions\CrmException;
use App\Domain\Crm\Import\CustomerImporter;
use App\Domain\Crm\Import\CustomerImportFile;
use App\Domain\Migration\MigrationException;
use App\Domain\Migration\Migrator;
use App\Domain\Migration\Reconciliation;
use App\Enums\CustomerImportOutcome;
use App\Enums\CustomerImportStatus;
use App\Enums\MigrationRowOutcome;
use App\Enums\MigrationRunStatus;
use App\Enums\MigrationType;
use App\Models\CustomerImport;
use App\Models\MigrationRun;
use App\Models\User;
use App\Support\Files\PrivateFiles;
use App\Support\Money\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * « Import et sauvegarde » (BO-Outils, K-06, D63), super admin seul. Import des
 * clients existants : fichier, colonnes reconnues, contrôle (simulation obligatoire,
 * aucune écriture), import par paquets de 200 lignes, un paquet par rafraîchissement
 * de la page (aucun traitement long dans une requête, hébergement mutualisé), reprise
 * sans double import. Règles : App\Domain\Crm\Import\CustomerImporter.
 *
 * Puis « Reprise des données de l'ancien système » (phase 10, J-07, D95), super admin
 * (`data.migrate`) : un type à la fois, dans l'ordre d'import, même déroulé que les
 * clients (simulation, rapport, import par paquets). Règles : App\Domain\Migration\Migrator.
 *
 * Puis « Mes notifications » (J-13, D87, phase 9) : App\Livewire\MyNotificationsPanel,
 * le même bloc que dans le profil, à côté du bloc « Sauvegardes » (J-08, D101, phase 10) :
 * lecture seule de l'état écrit par scripts/backup.sh (App\Domain\Administration\BackupStatus).
 * Pas de bouton « Sauvegarder maintenant » : exec et proc_open sont désactivés (D14) ; la
 * sauvegarde immédiate se lance dans le terminal de cPanel (docs/sauvegarde.md).
 */
class ToolsPage extends Page
{
    /** Types MIME acceptés au dépôt ; le contenu est ensuite lu par OpenSpout. */
    public const UPLOAD_TYPES = [
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel',
    ];

    public const MAX_UPLOAD_KB = 5120;

    protected string $view = 'filament.pages.tools';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static ?string $navigationLabel = 'Import et sauvegarde';

    protected static ?string $title = 'Import et sauvegarde';

    protected static ?string $slug = 'import-et-sauvegarde';

    /** Import affiché (le dernier, ou celui que l'on vient de contrôler). */
    #[Locked]
    public ?int $importId = null;

    /** Type de reprise affiché (D95). */
    public string $migrationType = 'vehicles';

    /** Lot de reprise affiché (le dernier du type, ou celui que l'on vient de contrôler). */
    #[Locked]
    public ?int $migrationRunId = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && CustomerImporter::allowed($user);
    }

    public function mount(): void
    {
        $this->importId = CustomerImport::query()->orderByDesc('id')->value('id');
        $this->migrationRunId = app(Migrator::class)->latest(MigrationType::Vehicles)?->id;
    }

    public function getSubheading(): string
    {
        return 'Reprise des clients existants (K-06) : contrôle du fichier, puis import ; aucune donnée écrite avant l\'import';
    }

    /**
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        return ['Administration', 'Import et sauvegarde'];
    }

    public function currentImport(): ?CustomerImport
    {
        return $this->importId === null ? null : CustomerImport::query()->find($this->importId);
    }

    /**
     * Colonnes du fichier affiché : reconnues sur le modèle, ignorées.
     *
     * @return array{recognized: int, total: int, ignored: list<string>}|null
     */
    public function columns(): ?array
    {
        $import = $this->currentImport();

        if ($import === null) {
            return null;
        }

        try {
            $file = app(CustomerImporter::class)->describe($import);
        } catch (CrmException) {
            return null;
        }

        return ['recognized' => $file->recognizedCount(), 'total' => count(CustomerImportFile::COLUMNS), 'ignored' => $file->ignored];
    }

    /**
     * Doublons, rejets et fiches à compléter (50 premières lignes du rapport).
     *
     * @return list<array{line: int, name: string|null, outcome: CustomerImportOutcome, message: string|null}>
     */
    public function anomalies(): array
    {
        $import = $this->currentImport();

        return $import === null ? [] : app(CustomerImporter::class)->anomalies($import, $this->actor());
    }

    /** Lignes déjà traitées par l'import en cours. */
    public function processed(): int
    {
        return $this->currentImport()?->rows()->count() ?? 0;
    }

    /**
     * Un paquet de lignes ; appelé par le rafraîchissement de la page pendant l'import.
     */
    public function step(): void
    {
        $import = $this->currentImport();

        if ($import === null || $import->status !== CustomerImportStatus::Importing) {
            return;
        }

        try {
            if (app(CustomerImporter::class)->importBatch($import, $this->actor())) {
                $import->refresh();
                Notification::make()->success()
                    ->title(self::clients($import->imported_count).' importés ; rapport téléchargeable et import inscrit au journal d\'audit.')
                    ->send();
            }
        } catch (CrmException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->persistent()->send();
        }
    }

    public function uploadAction(): Action
    {
        return Action::make('upload')
            ->label(fn (): string => $this->currentImport() === null ? 'Choisir un fichier' : 'Contrôler un autre fichier')
            ->color(fn (): string => $this->currentImport()?->status === CustomerImportStatus::Simulated ? 'gray' : 'primary')
            ->outlined(fn (): bool => $this->currentImport()?->status === CustomerImportStatus::Simulated)
            ->visible(fn (): bool => $this->currentImport()?->status !== CustomerImportStatus::Importing)
            ->modalHeading('Contrôler un fichier de clients')
            ->modalDescription('Fichier Excel (.xlsx, première feuille) ou CSV (UTF-8, séparateur « ; »), au format du modèle de colonnes. Le contrôle n\'écrit aucun client.')
            ->modalSubmitActionLabel('Contrôler le fichier')
            ->schema([
                FileUpload::make('file')->label('Fichier des clients')->required()
                    ->disk(PrivateFiles::DISK)->directory(PrivateFiles::UPLOAD_DIRECTORY)->visibility('private')
                    ->acceptedFileTypes(self::UPLOAD_TYPES)->maxSize(self::MAX_UPLOAD_KB)
                    ->storeFileNamesIn('original_name')
                    ->previewable(false)->downloadable(false)->openable(false),
            ])
            ->action(function (array $data, Action $action): void {
                $name = $data['original_name'] ?? null;
                $name = is_array($name) ? (string) reset($name) : (string) $name;

                try {
                    $import = app(CustomerImporter::class)->simulateUpload((string) $data['file'], $name !== '' ? $name : 'clients.xlsx', $this->actor());
                } catch (CrmException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->persistent()->send();
                    $action->halt();

                    return;
                }

                $this->importId = $import->id;
                Notification::make()->success()->title('Fichier contrôlé : aucun client n\'est encore écrit.')->send();
            });
    }

    public function importAction(): Action
    {
        return Action::make('import')
            ->label(fn (): string => 'Importer '.self::clients($this->currentImport()->imported_count ?? 0))
            ->visible(fn (): bool => $this->currentImport()?->status === CustomerImportStatus::Simulated && ($this->currentImport()->imported_count ?? 0) > 0)
            ->requiresConfirmation()
            ->modalHeading(fn (): string => 'Importer '.self::clients($this->currentImport()->imported_count ?? 0).' ?')
            ->modalDescription('Les doublons et les lignes rejetées ne sont pas importés. Les fiches sans pièce ni permis ne pourront pas louer avant d\'être complétées. L\'import se fait par paquets de '.CustomerImporter::BATCH.' lignes : gardez la page ouverte ; s\'il est interrompu, il reprend là où il s\'est arrêté.')
            ->modalSubmitActionLabel('Importer')
            ->action(function (): void {
                $import = $this->currentImport();

                if ($import === null) {
                    return;
                }

                try {
                    app(CustomerImporter::class)->start($import, $this->actor());
                } catch (CrmException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->persistent()->send();
                }
            });
    }

    public function downloadReportAction(): Action
    {
        return Action::make('downloadReport')->label('Télécharger le rapport')
            ->color('gray')->outlined()
            ->visible(function (): bool {
                $import = $this->currentImport();

                return $import !== null && $import->report_path !== null && $import->status !== CustomerImportStatus::Importing;
            })
            ->action(function (): ?BinaryFileResponse {
                $import = $this->currentImport();

                if ($import === null) {
                    return null;
                }

                try {
                    $file = app(CustomerImporter::class)->downloadReport($import, $this->actor());
                } catch (CrmException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return null;
                }

                return response()->download($file['path'], $file['name']);
            });
    }

    public function canMigrate(): bool
    {
        return Migrator::allowed(auth()->user() instanceof User ? auth()->user() : null);
    }

    public function currentMigrationType(): MigrationType
    {
        return MigrationType::tryFrom($this->migrationType) ?? MigrationType::Vehicles;
    }

    public function selectMigrationType(string $type): void
    {
        $selected = MigrationType::tryFrom($type);

        if ($selected === null || ! $this->canMigrate()) {
            return;
        }

        $this->migrationType = $selected->value;
        $this->migrationRunId = app(Migrator::class)->latest($selected)?->id;
    }

    public function currentMigrationRun(): ?MigrationRun
    {
        if ($this->migrationRunId === null || ! $this->canMigrate()) {
            return null;
        }

        return MigrationRun::query()->whereKey($this->migrationRunId)->where('type', $this->currentMigrationType()->value)->first();
    }

    /**
     * Types dans l'ordre d'import, avec leur dernier lot et leur disponibilité.
     *
     * @return list<array{type: MigrationType, available: bool, latest: MigrationRun|null}>
     */
    public function migrationTypes(): array
    {
        $migrator = app(Migrator::class);

        return array_map(fn (MigrationType $type): array => [
            'type' => $type,
            'available' => $migrator->available($type),
            'latest' => $migrator->latest($type),
        ], MigrationType::ordered());
    }

    /**
     * Ce qui manque en base pour reprendre le type affiché.
     *
     * @return list<string>
     */
    public function migrationPrerequisites(): array
    {
        return $this->canMigrate() ? app(Migrator::class)->missingPrerequisites($this->currentMigrationType()) : [];
    }

    /**
     * @return array{recognized: int, total: int, ignored: list<string>}|null
     */
    public function migrationColumns(): ?array
    {
        $run = $this->currentMigrationRun();

        if ($run === null) {
            return null;
        }

        try {
            $migrator = app(Migrator::class);
            $file = $migrator->describe($run);

            return ['recognized' => $file->recognizedCount(), 'total' => $migrator->modelColumnCount($run->type), 'ignored' => $file->ignored];
        } catch (MigrationException) {
            return null;
        }
    }

    /**
     * @return list<array{line: int, reference: string|null, label: string|null, outcome: MigrationRowOutcome, message: string|null}>
     */
    public function migrationAnomalies(): array
    {
        $run = $this->currentMigrationRun();

        return $run === null ? [] : app(Migrator::class)->anomalies($run, $this->actor());
    }

    public function migrationProcessed(): int
    {
        return $this->currentMigrationRun()?->rows()->count() ?? 0;
    }

    /**
     * Un paquet de lignes de reprise ; appelé par le rafraîchissement de la page.
     */
    public function migrationStep(): void
    {
        $run = $this->currentMigrationRun();

        if ($run === null || $run->status !== MigrationRunStatus::Importing) {
            return;
        }

        try {
            if (app(Migrator::class)->importBatch($run, $this->actor())) {
                $run->refresh();
                Notification::make()->success()
                    ->title(self::lines($run->ready_count).' importée'.($run->ready_count > 1 ? 's' : '').' ; rapport téléchargeable et reprise inscrite au journal d\'audit.')
                    ->send();
            }
        } catch (MigrationException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->persistent()->send();
        }
    }

    public function migrationUploadAction(): Action
    {
        return Action::make('migrationUpload')
            ->label(fn (): string => $this->currentMigrationRun() === null ? 'Choisir un fichier' : 'Contrôler un autre fichier')
            ->color(fn (): string => $this->currentMigrationRun()?->status === MigrationRunStatus::Simulated ? 'gray' : 'primary')
            ->outlined(fn (): bool => $this->currentMigrationRun()?->status === MigrationRunStatus::Simulated)
            ->visible(fn (): bool => $this->canMigrate() && app(Migrator::class)->available($this->currentMigrationType())
                && $this->currentMigrationRun()?->status !== MigrationRunStatus::Importing)
            ->modalHeading(fn (): string => 'Contrôler un fichier : '.mb_strtolower($this->currentMigrationType()->label()))
            ->modalDescription('Fichier Excel (.xlsx, première feuille) ou CSV (UTF-8, séparateur « ; »), au format du modèle de colonnes (docs/reprise/modeles_fichiers.md). Le contrôle n\'écrit rien.')
            ->modalSubmitActionLabel('Contrôler le fichier')
            ->schema([
                FileUpload::make('file')->label('Fichier à reprendre')->required()
                    ->disk(PrivateFiles::DISK)->directory(PrivateFiles::UPLOAD_DIRECTORY)->visibility('private')
                    ->acceptedFileTypes(self::UPLOAD_TYPES)->maxSize(self::MAX_UPLOAD_KB)
                    ->storeFileNamesIn('original_name')
                    ->previewable(false)->downloadable(false)->openable(false),
            ])
            ->action(function (array $data, Action $action): void {
                $name = $data['original_name'] ?? null;
                $name = is_array($name) ? (string) reset($name) : (string) $name;
                $type = $this->currentMigrationType();

                try {
                    $run = app(Migrator::class)->simulateUpload($type, (string) $data['file'], $name !== '' ? $name : $type->fileName(), $this->actor());
                } catch (MigrationException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->persistent()->send();
                    $action->halt();

                    return;
                }

                $this->migrationRunId = $run->id;
                Notification::make()->success()->title('Fichier contrôlé : rien n\'est encore écrit.')->send();
            });
    }

    public function migrationImportAction(): Action
    {
        return Action::make('migrationImport')
            ->label(fn (): string => 'Importer '.self::lines($this->currentMigrationRun()->ready_count ?? 0))
            ->visible(fn (): bool => $this->currentMigrationRun()?->status === MigrationRunStatus::Simulated && ($this->currentMigrationRun()->ready_count ?? 0) > 0)
            ->requiresConfirmation()
            ->modalHeading(fn (): string => 'Importer '.self::lines($this->currentMigrationRun()->ready_count ?? 0).' ?')
            ->modalDescription('Les lignes déjà présentes et les lignes rejetées ne sont pas importées. L\'import se fait par paquets de '.Migrator::BATCH.' lignes : gardez la page ouverte ; s\'il est interrompu, il reprend là où il s\'est arrêté, sans doublon.')
            ->modalSubmitActionLabel('Importer')
            ->action(function (): void {
                $run = $this->currentMigrationRun();

                if ($run === null) {
                    return;
                }

                try {
                    app(Migrator::class)->start($run, $this->actor());
                } catch (MigrationException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->persistent()->send();
                }
            });
    }

    public function migrationReportAction(): Action
    {
        return Action::make('migrationReport')->label('Télécharger le rapport')
            ->color('gray')->outlined()
            ->visible(function (): bool {
                $run = $this->currentMigrationRun();

                return $run !== null && $run->report_path !== null && $run->status !== MigrationRunStatus::Importing;
            })
            ->action(function (): ?BinaryFileResponse {
                $run = $this->currentMigrationRun();

                if ($run === null) {
                    return null;
                }

                try {
                    $file = app(Migrator::class)->downloadReport($run, $this->actor());
                } catch (MigrationException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return null;
                }

                return response()->download($file['path'], $file['name']);
            });
    }

    /**
     * État de rapprochement de la reprise (D104), pour le super admin.
     *
     * @return list<array{0: string, 1: string, 2: int, 3: Money|null}>
     */
    public function reconciliationLines(): array
    {
        $reconciliation = app(Reconciliation::class);

        return $reconciliation->lines($reconciliation->totals());
    }

    public function migrationReconciliationAction(): Action
    {
        return Action::make('migrationReconciliation')->label('Télécharger l\'état à signer')
            ->color('gray')->outlined()
            ->visible(fn (): bool => $this->canMigrate())
            ->action(function (): ?BinaryFileResponse {
                try {
                    $file = app(Reconciliation::class)->export($this->actor());
                } catch (MigrationException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return null;
                }

                return response()->download($file['path'], $file['name']);
            });
    }

    /** État des sauvegardes (D101), relu à chaque affichage. */
    public function backupStatus(): BackupStatus
    {
        return BackupStatus::read();
    }

    public static function lines(int $count): string
    {
        return number_format($count, 0, ',', "\u{202F}").' ligne'.($count > 1 ? 's' : '');
    }

    public static function clients(int $count): string
    {
        return number_format($count, 0, ',', "\u{202F}").' client'.($count > 1 ? 's' : '');
    }

    private function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
