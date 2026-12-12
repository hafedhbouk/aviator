<?php

use App\Domain\Migration\MigrationException;
use App\Domain\Migration\MigrationHandler;
use App\Domain\Migration\MigrationHandlers;
use App\Domain\Migration\Migrator;
use App\Domain\Migration\ParsedRow;
use App\Enums\MigrationRowOutcome;
use App\Enums\MigrationRunStatus;
use App\Enums\MigrationType;
use App\Filament\Pages\ToolsPage;
use App\Models\MigrationRow;
use App\Models\MigrationRun;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/*
 * Cadre commun de la reprise des données (phase 10, lot L1, D95) : simulation obligatoire sans
 * écriture, rapport d'anomalies, import du seul fichier simulé et inchangé, paquets de 200 lignes
 * reprenables, idempotence par référence d'origine (index unique en base), prérequis, ligne
 * refusée par une règle métier sans effet sur les autres, super admin seul, journal.
 *
 * Les types réels arrivent aux lots L2 à L4 : ici, un type factice qui écrit des fournisseurs.
 */

/**
 * Type de reprise factice : une ligne = un fournisseur ; « REFUS » dans le nom = règle métier
 * refusée à l'écriture ; prérequis réglables.
 */
function fakeMigrationHandler(): MigrationHandler
{
    return new class implements MigrationHandler
    {
        /** @var list<string> */
        public array $missing = [];

        public int $imports = 0;

        public function type(): MigrationType
        {
            return MigrationType::Vehicles;
        }

        public function columns(): array
        {
            return ['reference_origine' => ['reference_origine', 'reference'], 'nom' => ['nom'], 'telephone' => ['telephone']];
        }

        public function requiredColumns(): array
        {
            return ['reference_origine', 'nom'];
        }

        public function missingPrerequisites(): array
        {
            return $this->missing;
        }

        public function parse(array $values): ParsedRow
        {
            $name = is_string($values['nom']) ? $values['nom'] : null;

            return new ParsedRow(
                is_string($values['reference_origine']) ? $values['reference_origine'] : null,
                $name,
                $name === null ? ['« nom » absent'] : [],
                ['name' => $name, 'phone' => $values['telephone']],
            );
        }

        public function alreadyPresent(ParsedRow $row): ?string
        {
            return Supplier::query()->where('name', $row->data['name'])->exists() ? 'Fournisseur déjà saisi à la main' : null;
        }

        public function import(ParsedRow $row, MigrationRun $run, User $actor): Model
        {
            $this->imports++;
            $supplier = Supplier::query()->create(['type' => 'garage', 'name' => $row->data['name'], 'phone' => $row->data['phone'], 'is_active' => true]);

            if (str_contains((string) $row->data['name'], 'REFUS')) {
                throw MigrationException::rowRefused('véhicule indisponible sur la période');
            }

            return $supplier;
        }
    };
}

/**
 * @param  list<array{0: string|null, 1: string|null}>  $lines  [référence, nom]
 * @param  list<string>  $header
 */
function migrationCsv(array $lines, array $header = ['reference_origine', 'nom', 'telephone']): string
{
    $csv = implode(';', $header)."\n";

    foreach ($lines as [$reference, $name]) {
        $csv .= ($reference ?? '').';'.($name ?? '').';98765432'.(count($header) > 3 ? ';x' : '')."\n";
    }

    return $csv;
}

function migrationFile(string $csv): string
{
    $path = tempnam(sys_get_temp_dir(), 'mig').'.csv';
    file_put_contents($path, $csv);

    return $path;
}

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-05-03 08:00');
    Storage::fake(PrivateFiles::DISK);

    $this->handler = fakeMigrationHandler();
    app()->instance(MigrationHandlers::class, new MigrationHandlers([$this->handler]));
    $this->migrator = app(Migrator::class);

    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('réserve la reprise au super admin, par une permission propre', function () {
    expect(Permission::DataMigrate->defaultRoles())->toBe([Role::SuperAdmin])
        ->and(Permission::DataMigrate->relaxableFor())->toBe([])
        ->and(Migrator::allowed($this->superAdmin))->toBeTrue()
        ->and(Migrator::allowed($this->admin))->toBeFalse()
        ->and(Migrator::allowed(userWithProfile(Role::AgencyUser)))->toBeFalse();

    $this->superAdmin->update(['is_active' => false]);
    expect(Migrator::allowed($this->superAdmin->refresh()))->toBeFalse();
});

it('refuse et journalise la reprise demandée par un admin, sans rien écrire', function () {
    $file = migrationFile(migrationCsv([['V-1', 'Garage Un']]));

    expect(fn () => $this->migrator->simulateFile(MigrationType::Vehicles, $file, $this->admin))
        ->toThrow(MigrationException::class, 'réservée au super admin');

    expect(MigrationRun::query()->count())->toBe(0)
        ->and(Storage::disk(PrivateFiles::DISK)->allFiles())->toBe([]);

    $denied = Activity::query()->where('event', 'access_denied')->sole();
    expect($denied->log_name)->toBe('security')
        ->and($denied->causer_id)->toBe($this->admin->id)
        ->and($denied->properties['target'])->toBe('data_migration');
});

it('simule sans rien écrire : lignes prêtes, déjà présentes et rejetées, rapport sans valeur fautive', function () {
    Supplier::query()->create(['type' => 'garage', 'name' => 'Garage saisi', 'is_active' => true]);

    $run = $this->migrator->simulateFile(MigrationType::Vehicles, migrationFile(migrationCsv([
        ['V-1', 'Garage Un'],
        [null, 'Sans référence'],
        ['V-3', null],
        ['v-1', 'Même référence en minuscules'],
        ['V-5', 'Garage saisi'],
        [str_repeat('R', 65), 'Référence trop longue'],
        ['V-7', 'Garage Sept'],
    ])), $this->superAdmin);

    expect($run->status)->toBe(MigrationRunStatus::Simulated)
        ->and($run->type)->toBe(MigrationType::Vehicles)
        ->and([$run->total_rows, $run->ready_count, $run->skipped_count, $run->rejected_count])->toBe([7, 2, 1, 4])
        ->and(Supplier::query()->count())->toBe(1)
        ->and(MigrationRow::query()->count())->toBe(0)
        ->and($this->handler->imports)->toBe(0)
        ->and(Storage::disk(PrivateFiles::DISK)->exists((string) $run->report_path))->toBeTrue();

    $anomalies = collect($this->migrator->anomalies($run, $this->superAdmin))->keyBy('line');
    expect($anomalies->keys()->all())->toBe([3, 4, 5, 6, 7])
        ->and($anomalies[3]['message'])->toBe('Référence d\'origine absente')
        ->and($anomalies[4]['message'])->toBe('« nom » absent')
        ->and($anomalies[5]['message'])->toBe('Même référence d\'origine que la ligne 2')
        ->and($anomalies[6]['outcome'])->toBe(MigrationRowOutcome::Skipped)
        ->and($anomalies[6]['message'])->toBe('Fournisseur déjà saisi à la main')
        ->and($anomalies[7]['message'])->toBe('Référence d\'origine de plus de 64 caractères')
        ->and(json_encode($anomalies->all()))->not->toContain(str_repeat('R', 65));

    $simulated = Activity::query()->where('event', 'data_migration_simulated')->sole();
    expect($simulated->log_name)->toBe('audit')
        ->and(json_encode($simulated->properties))->not->toContain('Garage');
});

it('refuse un fichier sans colonne obligatoire, vide ou d\'un autre format, et ne garde rien', function () {
    expect(fn () => $this->migrator->simulateFile(MigrationType::Vehicles, migrationFile("nom;telephone\nGarage;1\n"), $this->superAdmin))
        ->toThrow(MigrationException::class, 'Fichier refusé : colonne obligatoire absente : reference_origine');
    expect(fn () => $this->migrator->simulateFile(MigrationType::Vehicles, migrationFile("reference_origine;nom\n"), $this->superAdmin))
        ->toThrow(MigrationException::class, 'aucune ligne sous les en-têtes');

    $txt = tempnam(sys_get_temp_dir(), 'mig').'.txt';
    file_put_contents($txt, 'x');
    expect(fn () => $this->migrator->simulateFile(MigrationType::Vehicles, $txt, $this->superAdmin))
        ->toThrow(MigrationException::class, 'format non reconnu');

    expect(MigrationRun::query()->count())->toBe(0)
        ->and(Storage::disk(PrivateFiles::DISK)->allFiles())->toBe([]);
});

it('signale les colonnes inconnues et les ignore', function () {
    $run = $this->migrator->simulateFile(MigrationType::Vehicles,
        migrationFile(migrationCsv([['V-1', 'Garage Un']], ['Référence', 'Nom', 'Téléphone', 'Remarques'])), $this->superAdmin);

    $file = $this->migrator->describe($run);
    expect($file->recognizedCount())->toBe(3)
        ->and($file->ignored)->toBe(['Remarques'])
        ->and($run->ready_count)->toBe(1);
});

it('refuse un type pas encore disponible et un type dont les prérequis manquent', function () {
    expect(fn () => $this->migrator->simulateFile(MigrationType::Receivables, migrationFile(migrationCsv([['F-1', 'X']])), $this->superAdmin))
        ->toThrow(MigrationException::class, 'la reprise « Impayés (créances reprises) » n\'est pas encore disponible');

    $this->handler->missing = ['aucune catégorie de véhicule saisie'];
    expect(fn () => $this->migrator->simulateFile(MigrationType::Vehicles, migrationFile(migrationCsv([['V-1', 'X']])), $this->superAdmin))
        ->toThrow(MigrationException::class, 'Import impossible : aucune catégorie de véhicule saisie');

    expect(MigrationRun::query()->count())->toBe(0);
});

it('vérifie de nouveau les prérequis au lancement de l\'import', function () {
    $run = $this->migrator->simulateFile(MigrationType::Vehicles, migrationFile(migrationCsv([['V-1', 'Garage Un']])), $this->superAdmin);
    $this->handler->missing = ['aucune agence active'];

    expect(fn () => $this->migrator->start($run, $this->superAdmin))->toThrow(MigrationException::class, 'aucune agence active');
    expect($run->refresh()->status)->toBe(MigrationRunStatus::Simulated);
});

it('importe les lignes prêtes, rejette une ligne refusée par une règle métier sans toucher aux autres', function () {
    $run = $this->migrator->simulateFile(MigrationType::Vehicles, migrationFile(migrationCsv([
        ['V-1', 'Garage Un'],
        ['V-2', 'Garage REFUS'],
        ['V-3', 'Garage Trois'],
        ['V-1', 'Doublon de la ligne 2'],
    ])), $this->superAdmin);

    $run = $this->migrator->importAll($run, $this->superAdmin);

    expect($run->status)->toBe(MigrationRunStatus::Imported)
        ->and([$run->total_rows, $run->ready_count, $run->skipped_count, $run->rejected_count])->toBe([4, 2, 0, 2])
        ->and(Supplier::query()->orderBy('name')->pluck('name')->all())->toBe(['Garage Trois', 'Garage Un']);

    $rows = $run->rows()->get()->keyBy('row_number');
    expect($rows[2]->imported_key)->toBe('vehicles:V-1')
        ->and($rows[2]->subject_type)->toBe((new Supplier)->getMorphClass())
        ->and($rows[2]->subject_id)->toBe(Supplier::query()->where('name', 'Garage Un')->value('id'))
        ->and($rows[3]->outcome)->toBe(MigrationRowOutcome::Rejected)
        ->and($rows[3]->message)->toBe('Refusée à l\'import : véhicule indisponible sur la période')
        ->and($rows[3]->imported_key)->toBeNull()
        ->and($rows[5]->message)->toBe('Même référence d\'origine que la ligne 2');

    expect(Activity::query()->whereIn('event', ['data_migration_started', 'data_migration_completed'])->count())->toBe(2);
});

it('n\'importe jamais deux fois le même objet : même fichier refusé, autre fichier ignoré ligne par ligne', function () {
    $csv = migrationCsv([['V-1', 'Garage Un'], ['V-2', 'Garage Deux']]);
    $this->migrator->importAll($this->migrator->simulateFile(MigrationType::Vehicles, migrationFile($csv), $this->superAdmin), $this->superAdmin);

    expect(fn () => $this->migrator->simulateFile(MigrationType::Vehicles, migrationFile($csv), $this->superAdmin))
        ->toThrow(MigrationException::class, 'ce fichier a déjà été importé le 03/05/2027');

    // Nouvel extrait de l'ancien système : les deux premières lignes sont déjà reprises.
    $second = $this->migrator->simulateFile(MigrationType::Vehicles,
        migrationFile(migrationCsv([['v-1', 'Garage Un modifié'], ['V-2', 'Garage Deux'], ['V-3', 'Garage Trois']])), $this->superAdmin);
    expect([$second->ready_count, $second->skipped_count])->toBe([1, 2]);

    $second = $this->migrator->importAll($second, $this->superAdmin);
    $skipped = $second->rows()->where('row_number', 2)->sole();

    expect(Supplier::query()->count())->toBe(3)
        ->and(Supplier::query()->where('name', 'Garage Un modifié')->exists())->toBeFalse()
        ->and($skipped->outcome)->toBe(MigrationRowOutcome::Skipped)
        ->and($skipped->message)->toStartWith('Déjà importée (reprise n° ')
        ->and($this->handler->imports)->toBe(3);
});

it('garantit en base l\'unicité de la référence importée', function () {
    $run = $this->migrator->importAll($this->migrator->simulateFile(MigrationType::Vehicles,
        migrationFile(migrationCsv([['V-1', 'Garage Un']])), $this->superAdmin), $this->superAdmin);

    expect(fn () => MigrationRow::query()->create(['migration_run_id' => $run->id, 'row_number' => 99,
        'legacy_reference' => 'V-1', 'imported_key' => 'vehicles:V-1', 'outcome' => MigrationRowOutcome::Imported]))
        ->toThrow(QueryException::class);
});

it('refuse l\'import d\'un fichier modifié depuis la simulation', function () {
    $run = $this->migrator->simulateFile(MigrationType::Vehicles, migrationFile(migrationCsv([['V-1', 'Garage Un']])), $this->superAdmin);
    Storage::disk(PrivateFiles::DISK)->put($run->file_path, migrationCsv([['V-1', 'Autre garage']]));

    expect(fn () => $this->migrator->start($run, $this->superAdmin))
        ->toThrow(MigrationException::class, 'le fichier a changé depuis la simulation');
    expect(Supplier::query()->count())->toBe(0);
});

it('importe par paquets et reprend un import interrompu sans traiter deux fois une ligne', function () {
    $lines = [];
    for ($i = 1; $i <= Migrator::BATCH + 50; $i++) {
        $lines[] = ['V-'.$i, 'Garage '.$i];
    }

    $run = $this->migrator->simulateFile(MigrationType::Vehicles, migrationFile(migrationCsv($lines)), $this->superAdmin);
    $run = $this->migrator->start($run, $this->superAdmin);

    expect($this->migrator->importBatch($run, $this->superAdmin))->toBeFalse()
        ->and(Supplier::query()->count())->toBe(Migrator::BATCH)
        ->and($run->refresh()->status)->toBe(MigrationRunStatus::Importing);

    // Reprise (commande --resume) : seules les 50 lignes restantes sont traitées.
    $run = $this->migrator->importAll($run, $this->superAdmin);

    expect($run->status)->toBe(MigrationRunStatus::Imported)
        ->and($run->ready_count)->toBe(Migrator::BATCH + 50)
        ->and(Supplier::query()->count())->toBe(Migrator::BATCH + 50)
        ->and($this->handler->imports)->toBe(Migrator::BATCH + 50)
        ->and(MigrationRow::query()->count())->toBe(Migrator::BATCH + 50);
});

it('reprend en ligne de commande : simulation, reprise du lot simulé, refus d\'un second import', function () {
    $file = migrationFile(migrationCsv([['V-1', 'Garage Un'], ['V-2', null]]));

    $this->artisan('aviator:migrate', ['type' => 'vehicles', 'file' => $file, '--user' => $this->superAdmin->email])
        ->expectsOutputToContain('Prêtes à importer')
        ->expectsOutputToContain('rien n\'est écrit')
        ->assertSuccessful();
    expect(Supplier::query()->count())->toBe(0);

    $run = MigrationRun::query()->sole();
    $this->artisan('aviator:migrate', ['--resume' => $run->id, '--user' => $this->superAdmin->email])
        ->expectsOutputToContain('terminée')
        ->assertSuccessful();
    expect(Supplier::query()->count())->toBe(1)
        ->and($run->refresh()->status)->toBe(MigrationRunStatus::Imported);

    $this->artisan('aviator:migrate', ['type' => 'vehicles', 'file' => $file, '--user' => $this->superAdmin->email, '--import' => true])
        ->expectsOutputToContain('déjà été importé')
        ->assertFailed();
    expect(Supplier::query()->count())->toBe(1);

    $this->artisan('aviator:migrate', ['type' => 'vehicles', 'file' => $file, '--user' => $this->admin->email])->assertFailed();
    $this->artisan('aviator:migrate', ['type' => 'voitures', 'file' => $file, '--user' => $this->superAdmin->email])
        ->expectsOutputToContain('Type inconnu')
        ->assertFailed();
});

// --- Page « Import et sauvegarde » ---------------------------------------------------------

it('affiche le bloc de reprise au super admin, types dans l\'ordre d\'import', function () {
    $this->actingAs($this->superAdmin)->get(ToolsPage::getUrl())
        ->assertOk()
        ->assertSeeInOrder(['Reprise des données de l\'ancien système', '1.', 'Véhicules', '2.', 'Financements', '3.', 'Contrats en cours',
            '4.', 'Cautions détenues', '5.', 'Impayés'], false)
        ->assertSee('Aucun fichier contrôlé');

    Livewire::actingAs($this->superAdmin)->test(ToolsPage::class)
        ->call('selectMigrationType', 'deposits')
        ->assertSee('Reprise pas encore disponible')
        ->assertSee('cautions.xlsx')
        ->call('selectMigrationType', 'inconnu')
        ->assertSet('migrationType', 'deposits');
});

it('contrôle un fichier déposé, importe par paquets et journalise le téléchargement du rapport', function () {
    $upload = UploadedFile::fake()->createWithContent('vehicules.csv', migrationCsv([['V-1', 'Garage Un'], ['V-2', null]]));

    // Livewire refuse un fichier temporaire « ancien » : horloge réelle le temps du dépôt.
    CarbonImmutable::setTestNow();
    $page = Livewire::actingAs($this->superAdmin)->test(ToolsPage::class)
        ->callAction('migrationUpload', ['file' => $upload])
        ->assertHasNoActionErrors();
    CarbonImmutable::setTestNow('2027-05-03 08:00');

    $page->assertSee('vehicules.csv')
        ->assertSee('2 lignes · 3 colonnes reconnues sur 3')
        ->assertSee('lignes prêtes à importer')
        ->assertSee('« nom » absent', false)
        ->assertSee('Importer 1 ligne');

    expect(Supplier::query()->count())->toBe(0)
        ->and(Storage::disk(PrivateFiles::DISK)->allFiles(PrivateFiles::UPLOAD_DIRECTORY))->toBe([]);

    $page->callAction('migrationImport')->assertSee('Import en cours');
    $page->call('migrationStep')->assertSee('1 ligne importée ; rapport téléchargeable', false);
    expect(Supplier::query()->count())->toBe(1);

    $page->callAction('migrationReport')->assertFileDownloaded();
    expect(Activity::query()->where('event', 'data_migration_report_downloaded')->sole()->causer_id)->toBe($this->superAdmin->id);
});

it('n\'affiche pas le bloc de reprise sans la permission, même au super admin', function () {
    $this->superAdmin->revokePermissionTo(Permission::DataMigrate->value);
    $role = Spatie\Permission\Models\Role::findByName(Role::SuperAdmin->value);
    $role->revokePermissionTo(Permission::DataMigrate->value);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($this->superAdmin->refresh())->get(ToolsPage::getUrl())
        ->assertOk()
        ->assertDontSee('Reprise des données de l\'ancien système');

    Livewire::actingAs($this->superAdmin)->test(ToolsPage::class)
        ->assertActionHidden('migrationUpload');
});
