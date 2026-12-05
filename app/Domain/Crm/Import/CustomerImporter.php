<?php

declare(strict_types=1);

namespace App\Domain\Crm\Import;

use App\Domain\Crm\Actions\CreateCounterCustomer;
use App\Domain\Crm\Exceptions\CrmException;
use App\Enums\CustomerImportOutcome;
use App\Enums\CustomerImportStatus;
use App\Enums\CustomerType;
use App\Models\Customer;
use App\Models\CustomerImport;
use App\Models\CustomerImportRow;
use App\Models\Driver;
use App\Models\User;
use App\Support\Authorization\Permission;
use App\Support\Files\PrivateFiles;
use App\Support\Locking\DatabaseLock;
use App\Support\Privacy\BlindIndex;
use App\Support\Text\SearchNormalizer;
use App\Support\Ui\Format;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Import des clients existants (K-06, D63), réservé au super admin (carnet complet,
 * RG-14).
 *
 * 1. **Simulation obligatoire** : le fichier est copié sur le disque privé, contrôlé
 *    ligne par ligne, sans écrire aucun client ; rapport et compteurs.
 * 2. **Import par paquets** de 200 lignes : chaque paquet est une transaction, sous le
 *    verrou de création des clients (D38). Une ligne traitée est inscrite dans
 *    `customer_import_rows` (unique par numéro de ligne) dans la même transaction que
 *    le client créé : une reprise après interruption ne l'importe jamais deux fois.
 *
 * Résultat d'une ligne : rejetée (anomalie) ; doublon (même pièce, permis ou
 * téléphone, par empreinte, qu'une ligne précédente du fichier ou qu'un client en base :
 * non importée, la fiche existante est conservée) ; importée « à compléter » (ni pièce
 * ni permis : ne peut pas louer, D40) ; importée. Un particulier qui donne son permis
 * devient aussi conducteur (Q47). Aucune valeur du fichier dans le journal.
 */
final class CustomerImporter
{
    public const BATCH = 200;

    /** Lignes affichées dans le tableau des anomalies de la page. */
    public const PREVIEW = 50;

    public function __construct(
        private readonly CustomerImportRowParser $parser,
        private readonly CustomerImportReport $report,
        private readonly BlindIndex $index,
        private readonly DatabaseLock $lock,
    ) {}

    /**
     * Simulation d'un fichier déposé par la page (dossier de dépôt du disque privé).
     */
    public function simulateUpload(string $uploadedPath, string $originalName, User $actor): CustomerImport
    {
        $this->authorize($actor);
        $disk = Storage::disk(PrivateFiles::DISK);

        if (! str_starts_with($uploadedPath, PrivateFiles::UPLOAD_DIRECTORY.'/') || str_contains($uploadedPath, '..')
            || str_contains($uploadedPath, '\\') || ! $disk->exists($uploadedPath)) {
            throw CrmException::importRefused('fichier introuvable : déposez-le de nouveau');
        }

        $path = $this->store(fn (string $target) => $disk->move($uploadedPath, $target), $originalName);

        return $this->simulate($path, $originalName, $actor);
    }

    /**
     * Simulation d'un fichier local (commande `aviator:import-customers`) : copié sur le
     * disque privé, l'original n'est pas modifié.
     */
    public function simulateFile(string $absolutePath, User $actor): CustomerImport
    {
        $this->authorize($actor);

        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            throw CrmException::importRefused('fichier introuvable ou illisible');
        }

        $name = basename($absolutePath);
        $path = $this->store(function (string $target) use ($absolutePath): void {
            $stream = fopen($absolutePath, 'rb');
            Storage::disk(PrivateFiles::DISK)->writeStream($target, $stream);

            if (is_resource($stream)) {
                fclose($stream);
            }
        }, $name);

        return $this->simulate($path, $name, $actor);
    }

    /**
     * Lance l'import réel d'un fichier simulé (ou le reprend). Les paquets suivent par
     * importBatch().
     */
    public function start(CustomerImport $import, User $actor): CustomerImport
    {
        $this->authorize($actor);

        return $this->lock->run(CreateCounterCustomer::LOCK, function () use ($import, $actor): CustomerImport {
            $locked = CustomerImport::query()->lockForUpdate()->findOrFail($import->id);

            if ($locked->status === CustomerImportStatus::Imported) {
                throw CrmException::importNotAllowed('ce fichier est déjà importé');
            }

            if ($locked->simulated_at === null) {
                throw CrmException::importNotAllowed('lancez d\'abord la simulation');
            }

            $disk = Storage::disk(PrivateFiles::DISK);

            if (! $disk->exists($locked->file_path) || hash('sha256', (string) $disk->get($locked->file_path)) !== $locked->file_sha256) {
                throw CrmException::importNotAllowed('le fichier a changé depuis la simulation : déposez-le de nouveau');
            }

            $this->assertNotImported($locked->file_sha256, $locked->id);

            if ($locked->status === CustomerImportStatus::Simulated) {
                $locked->update(['status' => CustomerImportStatus::Importing]);
                $this->record($actor, 'customer_import_started', $locked, 'Import de clients lancé');
            }

            return $locked;
        });
    }

    /**
     * Traite le paquet suivant (200 lignes non encore traitées). Renvoie vrai quand
     * l'import est terminé (rapport final écrit).
     */
    public function importBatch(CustomerImport $import, User $actor): bool
    {
        $this->authorize($actor);

        $done = $this->lock->run(CreateCounterCustomer::LOCK, function () use ($import, $actor): bool {
            $locked = CustomerImport::query()->lockForUpdate()->findOrFail($import->id);

            if ($locked->status === CustomerImportStatus::Imported) {
                return true;
            }

            if ($locked->status !== CustomerImportStatus::Importing) {
                throw CrmException::importNotAllowed('l\'import n\'est pas lancé');
            }

            $processed = array_flip($locked->rows()->pluck('row_number')->all());
            $count = 0;
            $remaining = false;

            foreach ($this->file($locked)->rows() as $line => $values) {
                if (isset($processed[$line])) {
                    continue;
                }

                if ($count >= self::BATCH) {
                    $remaining = true;

                    break;
                }

                $this->importRow($locked, $line, $values, $actor);
                $count++;
            }

            return ! $remaining;
        });

        if ($done) {
            $this->finish($import->refresh(), $actor);
        }

        return $done;
    }

    /**
     * Import complet, paquet par paquet (commande Artisan).
     *
     * @param  (callable(int): void)|null  $progress  lignes traitées après chaque paquet
     */
    public function importAll(CustomerImport $import, User $actor, ?callable $progress = null): CustomerImport
    {
        $import = $this->start($import, $actor);

        while (! $this->importBatch($import, $actor)) {
            if ($progress !== null) {
                $progress($import->rows()->count());
            }
        }

        return $import->refresh();
    }

    /**
     * Fichier du rapport à télécharger ; téléchargement journalisé.
     *
     * @return array{path: string, name: string}
     */
    public function downloadReport(CustomerImport $import, User $actor): array
    {
        $this->authorize($actor);
        $disk = Storage::disk(PrivateFiles::DISK);

        if ($import->report_path === null || ! $disk->exists($import->report_path)) {
            throw CrmException::importNotAllowed('rapport introuvable');
        }

        $this->record($actor, 'customer_import_report_downloaded', $import, 'Rapport d\'import de clients téléchargé');

        return [
            'path' => $disk->path($import->report_path),
            'name' => 'rapport-import-clients-'.$import->id.'-'.CarbonImmutable::now()->format('Y-m-d-His').'.xlsx',
        ];
    }

    /**
     * Lignes non importées telles quelles (doublons, rejets, à compléter) pour la page.
     *
     * @return list<array{line: int, name: string|null, outcome: CustomerImportOutcome, message: string|null}>
     */
    public function anomalies(CustomerImport $import, User $actor): array
    {
        $this->authorize($actor);

        return $this->report->anomalies($import, self::PREVIEW);
    }

    /** Colonnes reconnues et ignorées du fichier, pour la page. */
    public function describe(CustomerImport $import): CustomerImportFile
    {
        return $this->file($import);
    }

    public static function allowed(?User $user): bool
    {
        return $user instanceof User && $user->is_active && $user->checkPermissionTo(Permission::CustomersAddressBook->value);
    }

    private function simulate(string $path, string $originalName, User $actor): CustomerImport
    {
        $disk = Storage::disk(PrivateFiles::DISK);
        $sha = hash('sha256', (string) $disk->get($path));

        try {
            $this->assertNotImported($sha, null);
            $file = CustomerImportFile::open($disk->path($path), pathinfo($path, PATHINFO_EXTENSION));
        } catch (CrmException $exception) {
            $disk->delete($path);

            throw $exception;
        }

        $rows = [];
        $seen = ['document' => [], 'license' => [], 'phone' => []];

        foreach ($file->rows() as $line => $values) {
            $parsed = $this->parser->parse($values);
            [$outcome, $message, $keys] = $this->classify($parsed, $seen, null);

            // Une ligne importable retient ses empreintes : les suivantes identiques sont des doublons.
            if ($outcome->creates()) {
                foreach ($keys as $kind => $key) {
                    if ($key !== null) {
                        $seen[$kind][$key] = $line;
                    }
                }
            }

            $rows[] = ['line' => $line, 'name' => $parsed['name'], 'outcome' => $outcome, 'message' => $message];
        }

        $counts = array_count_values(array_map(fn (array $row): string => $row['outcome']->value, $rows));
        $created = ($counts[CustomerImportOutcome::Imported->value] ?? 0) + ($counts[CustomerImportOutcome::Incomplete->value] ?? 0);

        $import = CustomerImport::query()->create([
            'original_name' => Str::limit($originalName, 200),
            'file_path' => $path,
            'file_sha256' => $sha,
            'status' => CustomerImportStatus::Simulated,
            'total_rows' => count($rows),
            'imported_count' => $created,
            'duplicate_count' => $counts[CustomerImportOutcome::Duplicate->value] ?? 0,
            'anomaly_count' => $counts[CustomerImportOutcome::Rejected->value] ?? 0,
            'incomplete_count' => $counts[CustomerImportOutcome::Incomplete->value] ?? 0,
            'simulated_at' => CarbonImmutable::now(),
            'created_by' => $actor->id,
        ]);

        $import->update(['report_path' => $this->report->write($import, $rows, simulation: true)]);
        $this->record($actor, 'customer_import_simulated', $import, 'Import de clients simulé (aucun client écrit)');

        return $import;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function importRow(CustomerImport $import, int $line, array $values, User $actor): void
    {
        /** @var array<string, string|\DateTimeInterface|null> $values */
        $parsed = $this->parser->parse($values);
        [$outcome, $message] = $this->classify($parsed, null, $import->id);

        $row = CustomerImportRow::query()->create([
            'customer_import_id' => $import->id,
            'row_number' => $line,
            'outcome' => $outcome,
            'message' => $message === null ? null : Str::limit($message, 490),
        ]);

        if (! $outcome->creates()) {
            return;
        }

        $customer = new Customer;
        $customer->forceFill([
            ...$parsed['customer'],
            'needs_completion' => $outcome === CustomerImportOutcome::Incomplete,
            'import_row_id' => $row->id,
            'created_by' => $actor->id,
        ])->save();

        if ($parsed['license'] !== null && $customer->type === CustomerType::Individual) {
            Driver::query()->create([
                'customer_id' => $customer->id,
                'first_name' => $customer->first_name,
                'last_name' => $customer->last_name,
                'birth_date' => $customer->birth_date,
                'license_number' => $parsed['license']['license_number'],
                'license_issued_on' => $parsed['license']['license_issued_on'],
                'id_document_number' => $customer->id_document_number,
                'created_by' => $actor->id,
            ]);
        }

        $row->update(['customer_id' => $customer->id]);
    }

    /**
     * Résultat d'une ligne. Simulation : doublons du fichier par `$seen` (lignes
     * importables précédentes). Import : les lignes précédentes sont déjà des clients en
     * base, retrouvés comme tout doublon ; `$importId` permet de citer leur ligne.
     *
     * @param  array{customer: array<string, mixed>, license: array{license_number: string, license_issued_on: CarbonImmutable|null}|null, name: string|null, anomalies: list<string>, incomplete: bool}  $parsed
     * @param  array{document: array<string, int>, license: array<string, int>, phone: array<string, int>}|null  $seen
     * @return array{0: CustomerImportOutcome, 1: string|null, 2: array{document: string|null, license: string|null, phone: string|null}}
     */
    private function classify(array $parsed, ?array $seen, ?int $importId): array
    {
        $keys = $this->keys($parsed);

        if ($parsed['anomalies'] !== []) {
            return [CustomerImportOutcome::Rejected, Str::limit(implode(' ; ', $parsed['anomalies']), 480), $keys];
        }

        $labels = ['document' => 'même pièce d\'identité', 'license' => 'même permis', 'phone' => 'même téléphone'];

        foreach ($keys as $kind => $key) {
            if ($key === null) {
                continue;
            }

            if ($seen !== null && isset($seen[$kind][$key])) {
                return [CustomerImportOutcome::Duplicate, 'Doublon : '.$labels[$kind].' que la ligne '.$seen[$kind][$key], $keys];
            }

            $existing = $this->existing($kind, $key);

            if ($existing !== null) {
                $sourceLine = $importId === null || $existing->import_row_id === null ? null : CustomerImportRow::query()
                    ->whereKey($existing->import_row_id)->where('customer_import_id', $importId)->value('row_number');

                return [CustomerImportOutcome::Duplicate, 'Doublon : '.$labels[$kind].($sourceLine !== null
                    ? ' que la ligne '.$sourceLine
                    : ' qu\'un client déjà enregistré (fiche créée le '.Format::date($existing->created_at).')'), $keys];
            }
        }

        return $parsed['incomplete']
            ? [CustomerImportOutcome::Incomplete, 'Ni pièce ni permis : fiche à compléter avant toute location (D40)', $keys]
            : [CustomerImportOutcome::Imported, null, $keys];
    }

    /**
     * Empreintes de la ligne, comme celles de la fiche et du conducteur (BlindIndex).
     *
     * @param  array{customer: array<string, mixed>, license: array{license_number: string, license_issued_on: CarbonImmutable|null}|null, name: string|null, anomalies: list<string>, incomplete: bool}  $parsed
     * @return array{document: string|null, license: string|null, phone: string|null}
     */
    private function keys(array $parsed): array
    {
        $document = $parsed['customer']['id_document_number'] ?? null;
        $phone = $parsed['customer']['phone'] ?? null;

        return [
            'document' => is_string($document) ? $this->index->hash($document, Customer::ID_DOCUMENT_INDEX) : null,
            'license' => $parsed['license'] !== null ? $this->index->hash($parsed['license']['license_number'], Driver::LICENSE_INDEX) : null,
            'phone' => is_string($phone) && SearchNormalizer::phone($phone) !== '' ? SearchNormalizer::phone($phone) : null,
        ];
    }

    private function existing(string $kind, string $key): ?Customer
    {
        $customers = Customer::query()->withoutGlobalScopes();

        return match ($kind) {
            'document' => (clone $customers)->where('id_document_hash', $key)->orderBy('id')->first()
                ?? Driver::query()->where('id_document_hash', $key)->orderBy('id')->first()?->customer()->withoutGlobalScopes()->first(),
            'license' => Driver::query()->where('license_hash', $key)->orderBy('id')->first()?->customer()->withoutGlobalScopes()->first(),
            default => $customers->where('phone_search', $key)->orderBy('id')->first(),
        };
    }

    private function finish(CustomerImport $import, User $actor): void
    {
        $this->lock->run(CreateCounterCustomer::LOCK, function () use ($import, $actor): void {
            $locked = CustomerImport::query()->lockForUpdate()->findOrFail($import->id);

            if ($locked->status === CustomerImportStatus::Imported) {
                return;
            }

            $outcomes = $locked->rows()->get()->keyBy('row_number');
            $counts = $outcomes->countBy(fn (CustomerImportRow $row): string => $row->outcome->value);
            $created = ($counts[CustomerImportOutcome::Imported->value] ?? 0) + ($counts[CustomerImportOutcome::Incomplete->value] ?? 0);

            $rows = (function () use ($locked, $outcomes) {
                foreach ($this->file($locked)->rows() as $line => $values) {
                    /** @var CustomerImportRow|null $row */
                    $row = $outcomes->get($line);

                    if ($row !== null) {
                        yield ['line' => $line, 'name' => $this->parser->nameOf($values), 'outcome' => $row->outcome, 'message' => $row->message];
                    }
                }
            })();

            $locked->update([
                'status' => CustomerImportStatus::Imported,
                'total_rows' => $outcomes->count(),
                'imported_count' => $created,
                'duplicate_count' => $counts[CustomerImportOutcome::Duplicate->value] ?? 0,
                'anomaly_count' => $counts[CustomerImportOutcome::Rejected->value] ?? 0,
                'incomplete_count' => $counts[CustomerImportOutcome::Incomplete->value] ?? 0,
                'imported_at' => CarbonImmutable::now(),
                'report_path' => $this->report->write($locked, $rows, simulation: false),
            ]);

            $this->record($actor, 'customer_import_completed', $locked, 'Import de clients terminé');
        });
    }

    private function file(CustomerImport $import): CustomerImportFile
    {
        $disk = Storage::disk(PrivateFiles::DISK);

        return CustomerImportFile::open($disk->path($import->file_path), pathinfo($import->file_path, PATHINFO_EXTENSION));
    }

    /**
     * Copie le fichier sous un nom aléatoire, avec l'extension du nom d'origine.
     *
     * @param  callable(string): mixed  $copy
     */
    private function store(callable $copy, string $originalName): string
    {
        $extension = mb_strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (! in_array($extension, CustomerImportFile::EXTENSIONS, true)) {
            throw CrmException::importRefused('format non reconnu : fichier Excel (.xlsx) ou CSV (.csv) seulement');
        }

        $path = CustomerImportReport::DIRECTORY.'/'.Str::uuid()->toString().'.'.$extension;
        $copy($path);

        return $path;
    }

    private function assertNotImported(string $sha, ?int $except): void
    {
        $previous = CustomerImport::query()->where('file_sha256', $sha)
            ->whereIn('status', [CustomerImportStatus::Imported->value, CustomerImportStatus::Importing->value])
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except))
            ->orderBy('id')->first();

        if ($previous === null) {
            return;
        }

        throw $previous->status === CustomerImportStatus::Imported
            ? CrmException::importRefused('ce fichier a déjà été importé le '.Format::date($previous->imported_at ?? $previous->created_at))
            : CrmException::importRefused('un import de ce fichier est en cours : reprenez-le');
    }

    private function authorize(User $actor): void
    {
        if (! self::allowed($actor)) {
            activity('customer_access')->causedBy($actor)->event('access_denied')
                ->withProperties(['target' => 'customer_import'])
                ->log('Import de clients refusé');

            throw CrmException::notAllowed('l\'import des clients (réservé au super admin)');
        }
    }

    private function record(User $actor, string $event, CustomerImport $import, string $description): void
    {
        activity('customer_access')
            ->causedBy($actor)
            ->performedOn($import)
            ->event($event)
            ->withProperties([
                'import_id' => $import->id,
                'rows' => $import->total_rows,
                'imported' => $import->imported_count,
                'incomplete' => $import->incomplete_count,
                'duplicates' => $import->duplicate_count,
                'rejected' => $import->anomaly_count,
            ])
            ->log($description);
    }
}
