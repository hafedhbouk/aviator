<?php

use App\Domain\Administration\BackupAlert;
use App\Domain\Administration\BackupStatus;
use App\Filament\Pages\ToolsPage;
use App\Models\Agency;
use App\Models\SentAlert;
use App\Notifications\BackupMissingNotification;
use App\Support\Authorization\Role;
use App\Support\Environment\CheckResult;
use App\Support\Environment\CheckStatus;
use App\Support\Environment\EnvironmentChecker;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Sauvegardes dans l'application (phase 10, lot L6, D101) : l'état écrit par
 * scripts/backup.sh est lu par le bloc « Sauvegardes » (super admin seul), par l'alerte
 * « Sauvegarde manquante » (une fois par épisode) et par aviator:check-environment.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-15 09:00', 'Africa/Tunis'));
    $this->statusFile = storage_path('framework/testing/backup-status-'.Str::random(8).'.json');
    config(['aviator.backup.status_file' => $this->statusFile]);
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
});

afterEach(function () {
    @unlink($this->statusFile);
});

/**
 * Fichier d'état au format de scripts/backup.sh.
 */
function writeBackupStatus(?string $lastSuccess, string $lastResult = 'success', string $message = 'Sauvegarde complète et vérifiée.', ?string $lastRun = null): void
{
    $success = $lastSuccess === null ? null : [
        'result' => 'success', 'message' => 'Sauvegarde complète et vérifiée.', 'set' => '20270115_013000',
        'started_at' => $lastSuccess, 'finished_at' => $lastSuccess,
        'files' => [['name' => 'database.sql.gz', 'bytes' => 3 * 1024 * 1024, 'sha256' => str_repeat('a', 64)],
            ['name' => 'private-files.tar.gz', 'bytes' => 9 * 1024 * 1024, 'sha256' => str_repeat('b', 64)]],
    ];
    $run = $lastResult === 'success' ? $success : ['result' => 'failed', 'message' => $message, 'set' => null,
        'started_at' => $lastRun, 'finished_at' => $lastRun, 'files' => []];

    file_put_contents(test()->statusFile, json_encode([
        'version' => 1, 'environment' => 'prod', 'last_run' => $run, 'last_success' => $success,
        'retention' => ['daily' => 14, 'monthly' => 6],
        'daily' => [['name' => '20270115_013000', 'bytes' => 12 * 1024 * 1024], ['name' => '20270102_013000', 'bytes' => 11 * 1024 * 1024]],
        'monthly' => [['name' => '2027-01', 'bytes' => 11 * 1024 * 1024], ['name' => '2026-12', 'bytes' => 10 * 1024 * 1024]],
    ]));
}

function backupCheck(): CheckResult
{
    return collect(app(EnvironmentChecker::class)->run())->firstOrFail(fn ($result): bool => $result->check === 'Sauvegarde quotidienne');
}

// --- Écran -----------------------------------------------------------------------------

it('affiche la dernière sauvegarde réussie, les jeux conservés et la politique, sans bouton de sauvegarde', function () {
    writeBackupStatus('2027-01-15T00:30:40Z');

    Livewire::actingAs($this->superAdmin)->test(ToolsPage::class)
        ->assertSee('Sauvegardes')
        ->assertSee('Sauvegarde quotidienne')
        ->assertSee('réussie')
        ->assertSee('15/01/2027 01:30')
        ->assertSee('12,0 Mo')
        ->assertSee('2 / 14')
        ->assertSee('Depuis le 02/01/2027')
        ->assertSee('2 / 6')
        ->assertSee('janvier 2027, décembre 2026')
        ->assertDontSee('Sauvegarde manquante')
        ->assertDontSee('Sauvegarder maintenant');
});

it('signale une sauvegarde manquante et le dernier échec, sans détail technique', function () {
    writeBackupStatus('2027-01-14T00:30:00Z', 'failed', 'Vidage de la base impossible.', '2027-01-15T00:30:05Z');

    Livewire::actingAs($this->superAdmin)->test(ToolsPage::class)
        ->assertSee('Sauvegarde manquante')
        ->assertSee('Dernière tentative')
        ->assertSee('Vidage de la base impossible.')
        ->assertSee('14/01/2027 01:30');
});

it('indique l\'absence de sauvegarde tant que le script n\'a pas tourné, et un état illisible', function () {
    Livewire::actingAs($this->superAdmin)->test(ToolsPage::class)->assertSee('Aucune sauvegarde enregistrée');

    file_put_contents($this->statusFile, '{pas du json');
    Livewire::actingAs($this->superAdmin)->test(ToolsPage::class)->assertSee('État des sauvegardes illisible');
});

it('réserve l\'état des sauvegardes au super admin', function () {
    writeBackupStatus('2027-01-15T00:30:40Z');
    $agency = Agency::factory()->create();

    $this->actingAs(withTwoFactor(userWithProfile(Role::Admin)))->get(ToolsPage::getUrl())->assertForbidden();
    $this->actingAs(withTwoFactor(userWithProfile(Role::AgencyUser, ['agency_id' => $agency->id])))->get(ToolsPage::getUrl())->assertForbidden();
    $this->actingAs($this->superAdmin)->get(ToolsPage::getUrl())->assertOk()->assertSee('Sauvegardes');
});

// --- Alerte ----------------------------------------------------------------------------

it('envoie « Sauvegarde manquante » une seule fois par épisode, aux super admins actifs', function () {
    Notification::fake();
    $inactive = userWithProfile(Role::SuperAdmin, ['is_active' => false]);
    $admin = userWithProfile(Role::Admin);

    writeBackupStatus('2027-01-15T00:30:00Z');
    expect(app(BackupAlert::class)->run(CarbonImmutable::parse('2027-01-16 01:00', 'Africa/Tunis')))->toBeFalse();

    expect(app(BackupAlert::class)->run(CarbonImmutable::parse('2027-01-16 08:00', 'Africa/Tunis')))->toBeTrue()
        ->and(app(BackupAlert::class)->run(CarbonImmutable::parse('2027-01-17 08:00', 'Africa/Tunis')))->toBeFalse();

    Notification::assertSentToTimes($this->superAdmin, BackupMissingNotification::class, 1);
    Notification::assertNotSentTo([$inactive, $admin], BackupMissingNotification::class);

    // Une réussite, puis un nouveau manque : nouvel épisode.
    writeBackupStatus('2027-01-18T00:30:00Z');
    expect(app(BackupAlert::class)->run(CarbonImmutable::parse('2027-01-18 08:00', 'Africa/Tunis')))->toBeFalse()
        ->and(app(BackupAlert::class)->run(CarbonImmutable::parse('2027-01-19 08:00', 'Africa/Tunis')))->toBeTrue()
        ->and(SentAlert::query()->where('event', BackupAlert::EVENT)->pluck('due_on')->map(fn ($d) => (string) $d->toDateString())->all())
        ->toBe(['2027-01-15', '2027-01-18']);
});

it('n\'alerte pas tant que le script n\'a jamais tourné, mais alerte si aucune sauvegarde n\'a jamais réussi', function () {
    Notification::fake();

    expect(app(BackupAlert::class)->run())->toBeFalse();

    writeBackupStatus(null, 'failed', 'Vidage de la base impossible.', '2027-01-15T00:30:05Z');
    expect(app(BackupAlert::class)->run())->toBeTrue();
    Notification::assertSentTo($this->superAdmin, BackupMissingNotification::class, fn (BackupMissingNotification $n): bool => $n->lastSuccessAt === null);
});

it('n\'écrit dans le push ni date, ni nom de fichier, ni message d\'erreur', function () {
    $notification = new BackupMissingNotification(CarbonImmutable::parse('2027-01-14 01:30'));

    expect($notification->pushBody())->toBe('Aucune sauvegarde réussie depuis plus de 26 heures.')
        ->and(BackupMissingNotification::PUSH_TITLE)->toBe('Sauvegarde manquante')
        ->and($notification->url())->toBe(ToolsPage::getUrl());
});

it('planifie le contrôle de la sauvegarde à 08:00 chaque jour', function () {
    $events = collect(app(Schedule::class)->events())->keyBy('description');

    expect($events['backup-alert']->expression)->toBe('0 8 * * *');
});

// --- Contrôle de l'environnement -------------------------------------------------------

it('ajoute la sauvegarde au contrôle de l\'environnement', function () {
    expect(backupCheck()->status)->toBe(CheckStatus::Warning)
        ->and(backupCheck()->advice)->toContain('scripts/backup.sh');

    writeBackupStatus('2027-01-15T00:30:40Z');
    expect(backupCheck()->status)->toBe(CheckStatus::Ok)
        ->and(backupCheck()->finding)->toContain('15/01/2027 01:30')->toContain('12,0 Mo');

    writeBackupStatus('2027-01-15T00:30:40Z', 'failed', 'Vidage de la base impossible.', '2027-01-15T00:30:05Z');
    expect(backupCheck()->status)->toBe(CheckStatus::Warning)
        ->and(backupCheck()->finding)->toContain('Vidage de la base impossible.');

    writeBackupStatus('2027-01-14T00:30:00Z');
    expect(backupCheck()->status)->toBe(CheckStatus::Error);

    file_put_contents($this->statusFile, json_encode(['version' => 99]));
    expect(backupCheck()->status)->toBe(CheckStatus::Error)
        ->and(BackupStatus::read()->unreadable())->toBeTrue();
});
