<?php

declare(strict_types=1);

namespace App\Domain\Migration;

use App\Enums\MigrationRowOutcome;
use App\Enums\MigrationRunStatus;
use App\Enums\MigrationType;
use App\Models\MigrationRow;
use App\Models\MigrationRun;
use App\Models\User;
use App\Support\Authorization\Permission;
use App\Support\Files\PrivateFiles;
use App\Support\Import\SpreadsheetFile;
use App\Support\Import\SpreadsheetFileException;
use App\Support\Locking\DatabaseLock;
use App\Support\Ui\Format;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;

/**
 * Reprise des données de l'ancien système (phase 10, J-07, D95), réservée au super
 * admin. Cadre commun à tous les types (véhicules, financements, contrats en cours,
 * cautions, impayés) ; chaque type apporte son MigrationHandler.
 *
 * 1. **Simulation obligatoire** : fichier copié sur le disque privé, empreinte SHA-256,
 *    chaque ligne lue et classée sans rien écrire ; rapport d'anomalies et compteurs.
 * 2. **Import** du seul fichier simulé et inchangé, **par paquets** de 200 lignes, ou
 *    moins si le paquet atteint `aviator.migration.batch_seconds` (limite d'exécution du
 *    mutualisé, lot L5) : un paquet par transaction, sous le verrou de la reprise. Chaque ligne traitée est
 *    inscrite dans `migration_rows` (unique par numéro de ligne) dans la même transaction
 *    que l'objet écrit : une reprise après interruption ne la traite jamais deux fois.
 * 3. **Idempotence** : une ligne importée inscrit sa clé (type et référence d'origine)
 *    sous un index unique ; une référence déjà importée, par ce fichier ou par un autre,
 *    est ignorée et signalée, jamais écrasée. Relancer un fichier ne crée aucun doublon.
 *
 * Résultat d'une ligne : rejetée (anomalie, référence absente ou répétée dans le
 * fichier, règle métier refusée à l'écriture) ; ignorée (déjà présente) ; importée.
 * Aucune valeur du fichier dans le journal ni dans les messages.
 */
final class Migrator
{
    public const BATCH = 200;

    /** Lignes de données au plus par fichier (hébergement mutualisé). */
    public const MAX_ROWS = 5000;

    /** Lignes affichées dans le tableau des anomalies de la page. */
    public const PREVIEW = 50;

    public const LOCK = 'data-migration';

    public const REFERENCE_COLUMN = 'reference_origine';

    private const REFERENCE_MAX = 64;

    public function __construct(
        private readonly MigrationHandlers $handlers,
        private readonly MigrationReport $report,
        private readonly DatabaseLock $lock,
    ) {}

    public static function allowed(?User $user): bool
    {
        return $user instanceof User && $user->is_active && $user->checkPermissionTo(Permission::DataMigrate->value);
    }

    public function available(MigrationType $type): bool
    {
        return $this->handlers->has($type);
    }

    /**
     * Ce qui manque en base pour importer ce type (vide si rien ne manque, ou si le type
     * n'est pas encore disponible).
     *
     * @return list<string>
     */
    public function missingPrerequisites(MigrationType $type): array
    {
        return $this->handlers->has($type) ? $this->handlers->for($type)->missingPrerequisites() : [];
    }

    /** Dernier lot du type, pour la page. */
    public function latest(MigrationType $type): ?MigrationRun
    {
        return MigrationRun::query()->where('type', $type->value)->orderByDesc('id')->first();
    }

    /**
     * Simulation d'un fichier déposé par la page (dossier de dépôt du disque privé).
     */
    public function simulateUpload(MigrationType $type, string $uploadedPath, string $originalName, User $actor): MigrationRun
    {
        $this->authorize($actor);
        $disk = Storage::disk(PrivateFiles::DISK);

        if (! str_starts_with($uploadedPath, PrivateFiles::UPLOAD_DIRECTORY.'/') || str_contains($uploadedPath, '..')
            || str_contains($uploadedPath, '\\') || ! $disk->exists($uploadedPath)) {
            throw MigrationException::fileRefused('fichier introuvable : déposez-le de nouveau');
        }

        $path = $this->store(fn (string $target) => $disk->move($uploadedPath, $target), $originalName, fn () => $disk->delete($uploadedPath));

        return $this->simulate($type, $path, $originalName, $actor);
    }

    /**
     * Simulation d'un fichier local (commande `aviator:migrate`) : copié sur le disque
     * privé, l'original n'est pas modifié.
     */
    public function simulateFile(MigrationType $type, string $absolutePath, User $actor): MigrationRun
    {
        $this->authorize($actor);

        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            throw MigrationException::fileRefused('fichier introuvable ou illisible');
        }

        $name = basename($absolutePath);
        $path = $this->store(function (string $target) use ($absolutePath): void {
            $stream = fopen($absolutePath, 'rb');
            Storage::disk(PrivateFiles::DISK)->writeStream($target, $stream);

            if (is_resource($stream)) {
                fclose($stream);
            }
        }, $name);

        return $this->simulate($type, $path, $name, $actor);
    }

    /**
     * Lance l'import d'un fichier simulé (ou le reprend). Les paquets suivent par
     * importBatch().
     */
    public function start(MigrationRun $run, User $actor): MigrationRun
    {
        $this->authorize($actor);
        $handler = $this->handlers->for($run->type);

        return $this->lock->run(self::LOCK, function () use ($run, $actor, $handler): MigrationRun {
            $locked = MigrationRun::query()->lockForUpdate()->findOrFail($run->id);

            if ($locked->status === MigrationRunStatus::Imported) {
                throw MigrationException::importNotAllowed('ce fichier est déjà importé');
            }

            if ($locked->simulated_at === null) {
                throw MigrationException::importNotAllowed('lancez d\'abord la simulation');
            }

            $disk = Storage::disk(PrivateFiles::DISK);

            if (! $disk->exists($locked->file_path) || hash('sha256', (string) $disk->get($locked->file_path)) !== $locked->file_sha256) {
                throw MigrationException::importNotAllowed('le fichier a changé depuis la simulation : déposez-le de nouveau');
            }

            $this->assertNotImported($locked->type, $locked->file_sha256, $locked->id);
            $this->assertPrerequisites($handler);

            if ($locked->status === MigrationRunStatus::Simulated) {
                $locked->update(['status' => MigrationRunStatus::Importing]);
                $this->record($actor, 'data_migration_started', $locked, 'Reprise lancée : '.$locked->type->label());
            }

            return $locked;
        });
    }

    /**
     * Traite le paquet suivant (200 lignes non encore traitées au plus, et pas plus
     * longtemps que `aviator.migration.batch_seconds`, au moins une ligne). Renvoie vrai
     * quand l'import est terminé (rapport final écrit).
     */
    public function importBatch(MigrationRun $run, User $actor): bool
    {
        $this->authorize($actor);
        $handler = $this->handlers->for($run->type);

        $done = $this->lock->run(self::LOCK, function () use ($run, $actor, $handler): bool {
            $locked = MigrationRun::query()->lockForUpdate()->findOrFail($run->id);

            if ($locked->status === MigrationRunStatus::Imported) {
                return true;
            }

            if ($locked->status !== MigrationRunStatus::Importing) {
                throw MigrationException::importNotAllowed('l\'import n\'est pas lancé');
            }

            $processed = array_flip($locked->rows()->pluck('row_number')->all());
            $count = 0;
            $deadline = hrtime(true) + (int) (max(0, (int) config('aviator.migration.batch_seconds', 20)) * 1_000_000_000);

            foreach ($this->file($locked, $handler)->rows() as $line => $values) {
                if (isset($processed[$line])) {
                    continue;
                }

                if ($count >= self::BATCH || ($count > 0 && hrtime(true) >= $deadline)) {
                    return false;
                }

                $this->importRow($locked, $handler, $line, $values, $actor);
                $count++;
            }

            return true;
        });

        if ($done) {
            $this->finish($run->refresh(), $handler, $actor);
        }

        return $done;
    }

    /**
     * Import complet, paquet par paquet (commande Artisan).
     *
     * @param  (callable(int): void)|null  $progress  lignes traitées après chaque paquet
     */
    public function importAll(MigrationRun $run, User $actor, ?callable $progress = null): MigrationRun
    {
        $run = $this->start($run, $actor);

        while (! $this->importBatch($run, $actor)) {
            if ($progress !== null) {
                $progress($run->rows()->count());
            }
        }

        return $run->refresh();
    }

    /**
     * Fichier du rapport à télécharger ; téléchargement journalisé.
     *
     * @return array{path: string, name: string}
     */
    public function downloadReport(MigrationRun $run, User $actor): array
    {
        $this->authorize($actor);
        $disk = Storage::disk(PrivateFiles::DISK);

        if ($run->report_path === null || ! $disk->exists($run->report_path)) {
            throw MigrationException::importNotAllowed('rapport introuvable');
        }

        $this->record($actor, 'data_migration_report_downloaded', $run, 'Rapport de reprise téléchargé : '.$run->type->label());

        return [
            'path' => $disk->path($run->report_path),
            'name' => 'rapport-reprise-'.str_replace('_', '-', $run->type->value).'-'.$run->id.'-'.CarbonImmutable::now()->format('Y-m-d-His').'.xlsx',
        ];
    }

    /**
     * Lignes ignorées ou rejetées (les 50 premières du rapport), pour la page.
     *
     * @return list<array{line: int, reference: string|null, label: string|null, outcome: MigrationRowOutcome, message: string|null}>
     */
    public function anomalies(MigrationRun $run, User $actor): array
    {
        $this->authorize($actor);

        return $this->report->anomalies($run, self::PREVIEW);
    }

    /** Fichier du lot (colonnes reconnues et ignorées), pour la page. */
    public function describe(MigrationRun $run): SpreadsheetFile
    {
        return $this->file($run, $this->handlers->for($run->type));
    }

    /** Nombre de colonnes du modèle du type. */
    public function modelColumnCount(MigrationType $type): int
    {
        return count($this->handlers->for($type)->columns());
    }

    private function simulate(MigrationType $type, string $path, string $originalName, User $actor): MigrationRun
    {
        $disk = Storage::disk(PrivateFiles::DISK);

        try {
            $handler = $this->handlers->for($type);
            $this->assertPrerequisites($handler);
            $sha = hash('sha256', (string) $disk->get($path));
            $this->assertNotImported($type, $sha, null);
            $file = $this->open($disk->path($path), $handler);
        } catch (MigrationException $exception) {
            $disk->delete($path);

            throw $exception;
        }

        $rows = [];
        $seen = [];

        foreach ($this->read($file) as $line => $values) {
            $parsed = $handler->parse($values);
            [$outcome, $message, $reference] = $this->classify($type, $handler, $parsed, $seen, null);

            if ($outcome === MigrationRowOutcome::Imported && $reference !== null) {
                $seen[$this->key($type, $reference)] = $line;
            }

            $rows[] = ['line' => $line, 'reference' => $reference, 'label' => $parsed->label, 'outcome' => $outcome, 'message' => $message];
        }

        $counts = array_count_values(array_map(fn (array $row): string => $row['outcome']->value, $rows));

        $run = MigrationRun::query()->create([
            'type' => $type,
            'original_name' => Str::limit($originalName, 190),
            'file_path' => $path,
            'file_sha256' => $sha,
            'status' => MigrationRunStatus::Simulated,
            'total_rows' => count($rows),
            'ready_count' => $counts[MigrationRowOutcome::Imported->value] ?? 0,
            'skipped_count' => $counts[MigrationRowOutcome::Skipped->value] ?? 0,
            'rejected_count' => $counts[MigrationRowOutcome::Rejected->value] ?? 0,
            'simulated_at' => CarbonImmutable::now(),
            'created_by' => $actor->id,
        ]);

        $run->update(['report_path' => $this->report->write($run, $rows, simulation: true)]);
        $this->record($actor, 'data_migration_simulated', $run, 'Reprise simulée (rien d\'écrit) : '.$type->label());

        return $run;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function importRow(MigrationRun $run, MigrationHandler $handler, int $line, array $values, User $actor): void
    {
        /** @var array<string, string|\DateTimeInterface|null> $values */
        $parsed = $handler->parse($values);
        [$outcome, $message, $reference] = $this->classify($run->type, $handler, $parsed, null, $run->id);

        $row = [
            'migration_run_id' => $run->id,
            'row_number' => $line,
            'legacy_reference' => $reference,
        ];

        if ($outcome === MigrationRowOutcome::Imported && $reference !== null) {
            try {
                // Point de sauvegarde : une règle métier refusée annule l'écriture de cette ligne seulement.
                DB::transaction(function () use ($run, $handler, $parsed, $actor, $row, $reference): void {
                    $subject = $handler->import($parsed, $run, $actor);

                    MigrationRow::query()->create([...$row,
                        'imported_key' => $this->key($run->type, $reference),
                        'outcome' => MigrationRowOutcome::Imported,
                        'subject_type' => $subject->getMorphClass(),
                        'subject_id' => $subject->getKey(),
                    ]);
                });

                return;
            } catch (MigrationException $exception) {
                $outcome = MigrationRowOutcome::Rejected;
                $message = 'Refusée à l\'import : '.$exception->getMessage();
            }
        }

        MigrationRow::query()->create([...$row, 'outcome' => $outcome, 'message' => $message === null ? null : Str::limit($message, 490)]);
    }

    /**
     * Résultat d'une ligne. Simulation : références répétées du fichier par `$seen`
     * (lignes prêtes précédentes). Import : les lignes précédentes sont déjà en base,
     * retrouvées par leur clé ; `$runId` distingue une ligne du même fichier.
     *
     * @param  array<string, int>|null  $seen
     * @return array{0: MigrationRowOutcome, 1: string|null, 2: string|null}
     */
    private function classify(MigrationType $type, MigrationHandler $handler, ParsedRow $parsed, ?array $seen, ?int $runId): array
    {
        $reference = $parsed->legacyReference === null ? null : trim($parsed->legacyReference);
        $reference = $reference === '' ? null : $reference;
        $anomalies = $parsed->anomalies;

        if ($reference === null) {
            array_unshift($anomalies, 'référence d\'origine absente');
        } elseif (mb_strlen($reference) > self::REFERENCE_MAX) {
            array_unshift($anomalies, 'référence d\'origine de plus de '.self::REFERENCE_MAX.' caractères');
            $reference = null;
        }

        // Une référence absente a déjà son anomalie : la ligne est rejetée dans les deux cas.
        if ($anomalies !== [] || $reference === null) {
            return [MigrationRowOutcome::Rejected, Str::limit(Str::ucfirst(implode(' ; ', $anomalies)), 480), $reference];
        }

        $key = $this->key($type, $reference);

        if ($seen !== null && isset($seen[$key])) {
            return [MigrationRowOutcome::Rejected, 'Même référence d\'origine que la ligne '.$seen[$key], $reference];
        }

        $previous = MigrationRow::query()->with('run')->where('imported_key', $key)->first();

        if ($previous !== null) {
            if ($runId !== null && $previous->migration_run_id === $runId) {
                return [MigrationRowOutcome::Rejected, 'Même référence d\'origine que la ligne '.$previous->row_number, $reference];
            }

            return [MigrationRowOutcome::Skipped, 'Déjà importée (reprise n° '.$previous->migration_run_id.', le '
                .Format::date($previous->run->imported_at ?? $previous->created_at).')', $reference];
        }

        $present = $handler->alreadyPresent($parsed);

        if ($present !== null) {
            return [MigrationRowOutcome::Skipped, $present, $reference];
        }

        return [MigrationRowOutcome::Imported, null, $reference];
    }

    private function finish(MigrationRun $run, MigrationHandler $handler, User $actor): void
    {
        $this->lock->run(self::LOCK, function () use ($run, $handler, $actor): void {
            $locked = MigrationRun::query()->lockForUpdate()->findOrFail($run->id);

            if ($locked->status === MigrationRunStatus::Imported) {
                return;
            }

            $outcomes = $locked->rows()->get()->keyBy('row_number');
            $counts = $outcomes->countBy(fn (MigrationRow $row): string => $row->outcome->value);

            $rows = (function () use ($locked, $handler, $outcomes) {
                foreach ($this->read($this->file($locked, $handler)) as $line => $values) {
                    /** @var MigrationRow|null $row */
                    $row = $outcomes->get($line);

                    if ($row !== null) {
                        yield ['line' => $line, 'reference' => $row->legacy_reference, 'label' => $handler->parse($values)->label,
                            'outcome' => $row->outcome, 'message' => $row->message];
                    }
                }
            })();

            $locked->update([
                'status' => MigrationRunStatus::Imported,
                'total_rows' => $outcomes->count(),
                'ready_count' => $counts[MigrationRowOutcome::Imported->value] ?? 0,
                'skipped_count' => $counts[MigrationRowOutcome::Skipped->value] ?? 0,
                'rejected_count' => $counts[MigrationRowOutcome::Rejected->value] ?? 0,
                'imported_at' => CarbonImmutable::now(),
                'report_path' => $this->report->write($locked, $rows, simulation: false),
            ]);

            $this->record($actor, 'data_migration_completed', $locked, 'Reprise terminée : '.$locked->type->label());
        });
    }

    private function key(MigrationType $type, string $reference): string
    {
        return $type->value.':'.mb_strtoupper($reference);
    }

    private function file(MigrationRun $run, MigrationHandler $handler): SpreadsheetFile
    {
        return $this->open(Storage::disk(PrivateFiles::DISK)->path($run->file_path), $handler);
    }

    private function open(string $absolutePath, MigrationHandler $handler): SpreadsheetFile
    {
        if (! array_key_exists(self::REFERENCE_COLUMN, $handler->columns()) || ! in_array(self::REFERENCE_COLUMN, $handler->requiredColumns(), true)) {
            throw new LogicException('Un type de reprise doit exiger la colonne « '.self::REFERENCE_COLUMN.' » (D95).');
        }

        try {
            return SpreadsheetFile::open($absolutePath, pathinfo($absolutePath, PATHINFO_EXTENSION), $handler->columns(),
                $handler->requiredColumns(), self::MAX_ROWS, 'aucune ligne sous les en-têtes');
        } catch (SpreadsheetFileException $exception) {
            throw MigrationException::fileRefused($exception->getMessage());
        }
    }

    /**
     * @return \Generator<int, array<string, string|\DateTimeInterface|null>>
     */
    private function read(SpreadsheetFile $file): \Generator
    {
        try {
            yield from $file->rows();
        } catch (SpreadsheetFileException $exception) {
            throw MigrationException::fileRefused($exception->getMessage());
        }
    }

    /**
     * Copie le fichier sous un nom aléatoire, avec l'extension du nom d'origine.
     *
     * @param  callable(string): mixed  $copy
     * @param  (callable(): mixed)|null  $discard  suppression du dépôt refusé
     */
    private function store(callable $copy, string $originalName, ?callable $discard = null): string
    {
        $extension = mb_strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (! in_array($extension, SpreadsheetFile::EXTENSIONS, true)) {
            if ($discard !== null) {
                $discard();
            }

            throw MigrationException::fileRefused('format non reconnu : fichier Excel (.xlsx) ou CSV (.csv) seulement');
        }

        $path = MigrationReport::DIRECTORY.'/'.Str::uuid()->toString().'.'.$extension;
        $copy($path);

        return $path;
    }

    private function assertPrerequisites(MigrationHandler $handler): void
    {
        $missing = $handler->missingPrerequisites();

        if ($missing !== []) {
            throw MigrationException::importNotAllowed(implode(' ; ', $missing));
        }
    }

    private function assertNotImported(MigrationType $type, string $sha, ?int $except): void
    {
        $previous = MigrationRun::query()->where('type', $type->value)->where('file_sha256', $sha)
            ->whereIn('status', [MigrationRunStatus::Imported->value, MigrationRunStatus::Importing->value])
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except))
            ->orderBy('id')->first();

        if ($previous === null) {
            return;
        }

        throw $previous->status === MigrationRunStatus::Imported
            ? MigrationException::fileRefused('ce fichier a déjà été importé le '.Format::date($previous->imported_at ?? $previous->created_at))
            : MigrationException::fileRefused('un import de ce fichier est en cours : reprenez-le');
    }

    private function authorize(User $actor): void
    {
        if (! self::allowed($actor)) {
            activity('security')->causedBy($actor)->event('access_denied')
                ->withProperties(['target' => 'data_migration'])
                ->log('Reprise des données refusée');

            throw MigrationException::notAllowed();
        }
    }

    private function record(User $actor, string $event, MigrationRun $run, string $description): void
    {
        activity('audit')
            ->causedBy($actor)
            ->performedOn($run)
            ->event($event)
            ->withProperties([
                'run_id' => $run->id,
                'type' => $run->type->value,
                'rows' => $run->total_rows,
                'ready_or_imported' => $run->ready_count,
                'skipped' => $run->skipped_count,
                'rejected' => $run->rejected_count,
            ])
            ->log($description);
    }
}
