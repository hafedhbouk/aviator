<?php

use App\Domain\Migration\MigrationException;
use App\Domain\Migration\Migrator;
use App\Domain\Migration\Reconciliation;
use App\Enums\MigrationRunStatus;
use App\Enums\MigrationType;
use App\Filament\Pages\ToolsPage;
use App\Models\Company;
use App\Models\Contract;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Samples\MigrationRehearsalSample;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Répétition de la reprise (phase 10, lot L5, D104) : le jeu fictif est importé de bout en
 * bout par les commandes de la procédure de bascule (clients, véhicules, financements,
 * contrats en cours, cautions, impayés), puis le rapprochement est comparé aux totaux que le
 * générateur a calculés de son côté, à partir de ses propres lignes.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-05-03 08:00');
    Storage::fake(PrivateFiles::DISK);

    $this->seed(DatabaseSeeder::class);
    Company::query()->forceCreate(['id' => Company::SINGLETON_ID, 'legal_name' => 'Aviator SARL', 'invoice_legal_mentions' => 'Mentions de test']);
    $this->directory = sys_get_temp_dir().'/aviator-repetition-'.bin2hex(random_bytes(4));
});

afterEach(function () {
    File::deleteDirectory($this->directory);
});

/**
 * Importe les six fichiers, dans l'ordre de la procédure de bascule.
 */
function importRehearsal(string $directory, string $email): void
{
    test()->artisan('aviator:import-customers', ['file' => $directory.'/clients.csv', '--user' => $email, '--import' => true])->assertSuccessful();

    foreach (['vehicles' => 'vehicules', 'financings' => 'financements', 'active_contracts' => 'contrats_en_cours', 'deposits' => 'cautions',
        'receivables' => 'impayes'] as $type => $file) {
        test()->artisan('aviator:migrate', ['type' => $type, 'file' => "{$directory}/{$file}.csv", '--user' => $email, '--import' => true])
            ->assertSuccessful();
    }
}

it('importe le jeu de répétition de bout en bout et le rapproche sans écart des totaux attendus', function () {
    $this->artisan('aviator:migrate:sample', ['directory' => $this->directory, '--customers' => 40, '--vehicles' => 12, '--contracts' => 8,
        '--receivables' => 10, '--setup' => true])->assertSuccessful();

    foreach (['clients', 'vehicules', 'financements', 'contrats_en_cours', 'cautions', 'impayes'] as $file) {
        expect(is_file("{$this->directory}/{$file}.csv"))->toBeTrue();
    }

    importRehearsal($this->directory, MigrationRehearsalSample::REHEARSAL_EMAIL);

    $expected = json_decode((string) file_get_contents($this->directory.'/attendus.json'), true, 512, JSON_THROW_ON_ERROR);
    $reconciliation = app(Reconciliation::class);

    expect($reconciliation->differences($expected))->toBe([])
        ->and(Contract::query()->withoutGlobalScopes()->whereNotNull('legacy_reference')->count())->toBe(8)
        ->and(array_sum($expected['contracts']))->toBe(8)
        ->and(array_sum(array_column($expected['receivables'], 'count')))->toBe(10);

    $this->artisan('aviator:migrate:reconcile', ['--compare' => $this->directory.'/attendus.json'])
        ->expectsOutputToContain('Rapprochement égal aux totaux attendus.')
        ->assertSuccessful();
});

it('signale chaque écart quand la base ne correspond pas aux totaux attendus', function () {
    $this->artisan('aviator:migrate:sample', ['directory' => $this->directory, '--customers' => 20, '--vehicles' => 6, '--contracts' => 3,
        '--receivables' => 4, '--setup' => true])->assertSuccessful();

    // Rien n'est importé : toutes les sections attendues manquent.
    $differences = app(Reconciliation::class)->differences(json_decode((string) file_get_contents($this->directory.'/attendus.json'), true));

    expect($differences)->not->toBe([])
        ->and(implode("\n", $differences))->toContain('vehicles · ')->toContain('contracts · ')->toContain('deposits · ')
        ->toContain('receivables · ')->toContain('obtenu null');

    $this->artisan('aviator:migrate:reconcile', ['--compare' => $this->directory.'/attendus.json'])->assertFailed();
});

it('refuse le jeu de répétition hors du poste local et un jeu incohérent', function () {
    app()->detectEnvironment(fn (): string => 'production');
    $this->artisan('aviator:migrate:sample', ['directory' => $this->directory])->assertFailed();
    expect(is_dir($this->directory))->toBeFalse();

    app()->detectEnvironment(fn (): string => 'testing');
    $this->artisan('aviator:migrate:sample', ['directory' => $this->directory, '--vehicles' => 5, '--contracts' => 5])->assertFailed();
});

it('écrit l\'état de rapprochement à signer pour un super admin seulement, avec une trace', function () {
    $superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $admin = userWithProfile(Role::Admin);

    $this->artisan('aviator:migrate:reconcile', ['--export' => true, '--user' => $admin->email])->assertFailed();
    $this->artisan('aviator:migrate:reconcile', ['--export' => true, '--user' => $superAdmin->email])->assertSuccessful();

    $files = Storage::disk(PrivateFiles::DISK)->files('imports/migration');
    expect($files)->toHaveCount(1)
        ->and($files[0])->toStartWith('imports/migration/rapprochement-')->toEndWith('.xlsx')
        ->and(Activity::query()->where('event', 'data_migration_reconciliation')->where('causer_id', $superAdmin->id)->count())->toBe(1);

    $reader = new Reader;
    $reader->open(Storage::disk(PrivateFiles::DISK)->path($files[0]));
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = implode('|', array_map(fn ($cell): string => (string) $cell->getValue(), $row->getCells()));
        }
    }
    $reader->close();

    expect(implode("\n", $rows))->toContain('Section|Ligne|Nombre|Montant (DT)|Ancien système|Écart expliqué')->toContain('Signature');
});

it('propose l\'état à signer sur la page des outils au super admin seulement', function () {
    $superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));

    Livewire::actingAs($superAdmin)->test(ToolsPage::class)
        ->assertSee('Rapprochement (D104)')
        ->assertActionVisible('migrationReconciliation')
        ->callAction('migrationReconciliation')
        ->assertFileDownloaded();

    expect(Activity::query()->where('event', 'data_migration_reconciliation')->count())->toBe(1);

    $admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->actingAs($admin)->get(ToolsPage::getUrl())->assertForbidden();
    expect(fn () => app(Reconciliation::class)->export($admin))->toThrow(MigrationException::class);
});

it('rejoue le paramétrage de répétition sans créer de doublon', function () {
    $user = (new MigrationRehearsalSample(20, 6, 3, 4))->prepare();

    expect($user->hasRole(Role::SuperAdmin->value))->toBeTrue()
        ->and(User::query()->where('email', MigrationRehearsalSample::REHEARSAL_EMAIL)->count())->toBe(1)
        ->and((new MigrationRehearsalSample(20, 6, 3, 4))->prepare()->id)->toBe($user->id);
});

it('arrête un paquet de reprise au budget de temps, au moins une ligne par paquet, sans rien perdre', function () {
    $this->artisan('aviator:migrate:sample', ['directory' => $this->directory, '--customers' => 20, '--vehicles' => 6, '--contracts' => 3,
        '--receivables' => 4, '--setup' => true])->assertSuccessful();
    config(['aviator.migration.batch_seconds' => 0]);

    $user = User::query()->where('email', MigrationRehearsalSample::REHEARSAL_EMAIL)->sole();
    $migrator = app(Migrator::class);
    $run = $migrator->start($migrator->simulateFile(MigrationType::Vehicles, $this->directory.'/vehicules.csv', $user), $user);

    $batches = 1;
    while (! $migrator->importBatch($run, $user)) {
        expect($run->rows()->count())->toBe($batches);
        $batches++;
    }

    expect($batches)->toBe(6)
        ->and($run->refresh()->status)->toBe(MigrationRunStatus::Imported)
        ->and(Vehicle::query()->withoutGlobalScopes()->count())->toBe(6);
});
