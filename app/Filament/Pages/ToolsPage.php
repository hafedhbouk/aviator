<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Crm\Exceptions\CrmException;
use App\Domain\Crm\Import\CustomerImporter;
use App\Domain\Crm\Import\CustomerImportFile;
use App\Enums\CustomerImportOutcome;
use App\Enums\CustomerImportStatus;
use App\Models\CustomerImport;
use App\Models\User;
use App\Support\Files\PrivateFiles;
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
 * Puis « Mes notifications » (J-13, D87, phase 9) : App\Livewire\MyNotificationsPanel,
 * le même bloc que dans le profil. Le bloc « Sauvegardes » (J-08) de la maquette n'est
 * pas affiché.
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

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && CustomerImporter::allowed($user);
    }

    public function mount(): void
    {
        $this->importId = CustomerImport::query()->orderByDesc('id')->value('id');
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
