<?php

use App\Domain\Administration\LogPurge;
use App\Domain\Administration\StorageSpaceAlert;
use App\Domain\Administration\StorageUsage;
use App\Domain\Setup\Actions\UpdateSettings;
use App\Filament\Pages\Settings\StorageSettingsPage;
use App\Models\SentAlert;
use App\Notifications\StorageSpaceNotification;
use App\Settings\LogRetentionSettings;
use App\Settings\StorageSettings;
use App\Support\Authorization\Role;
use App\Support\Environment\EnvironmentProbe;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
 * Lot L15 de la phase 9 : purge des journaux (Q77, D91, tests de l'annexe du plan) et alerte
 * d'espace de stockage (Q68, D94).
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
});

/** Entrée de journal datée (heure de Tunis), avec un contenu reconnaissable. */
function purgeEntry(string $journal, string $at, string $text = 'Entrée'): int
{
    $entry = new Activity;
    $entry->forceFill([
        'log_name' => $journal,
        'description' => $text,
        'properties' => ['secret' => 'contenu'],
        'created_at' => CarbonImmutable::parse($at, 'Africa/Tunis'),
        'updated_at' => CarbonImmutable::parse($at, 'Africa/Tunis'),
    ])->save();

    return $entry->id;
}

/**
 * @param  array<string, int|null>  $months
 */
function purgeDurations(array $months): void
{
    $settings = app(LogRetentionSettings::class);

    foreach ($months as $key => $value) {
        $settings->{$key} = $value;
    }

    $settings->save();
}

function purgeAt(string $at): array
{
    return app(LogPurge::class)->run(CarbonImmutable::parse($at, 'Africa/Tunis'));
}

/** Espace utilisé simulé, en Mo. */
function storageUsedMb(int $mb): void
{
    app()->instance(StorageUsage::class, new class($mb) extends StorageUsage
    {
        public function __construct(private readonly int $mb)
        {
            parent::__construct(app(EnvironmentProbe::class));
        }

        public function usedBytes(): int
        {
            return $this->mb * self::BYTES_PER_MB;
        }
    });
}

function storageQuota(?int $quotaMb, int $percent = 80): void
{
    $settings = app(StorageSettings::class);
    $settings->quota_mb = $quotaMb;
    $settings->alert_percent = $percent;
    $settings->save();
}

function storageAlertAt(string $at): bool
{
    return app(StorageSpaceAlert::class)->run(CarbonImmutable::parse($at, 'Africa/Tunis'));
}

// --- Purge des journaux ------------------------------------------------------

it('supprime les entrées plus anciennes que la durée, à la date près en heure de Tunis, et garde les autres', function () {
    purgeDurations(['audit_months' => 12]);
    $old = purgeEntry('audit', '2025-12-14 23:59:59');
    $boundary = purgeEntry('audit', '2025-12-15 00:00:00');
    $recent = purgeEntry('audit', '2026-06-01 10:00');

    expect(purgeAt('2026-12-15 10:00'))->toBe(['audit' => 1])
        ->and(Activity::query()->find($old))->toBeNull()
        ->and(Activity::query()->find($boundary))->not->toBeNull()
        ->and(Activity::query()->find($recent))->not->toBeNull();
});

it('ne purge rien quand les durées sont vides, réglage par défaut tant que Q77 est ouverte', function () {
    $id = purgeEntry('security', '2015-01-01 10:00');

    expect(app(LogRetentionSettings::class)->security_months)->toBeNull()
        ->and(purgeAt('2026-12-15 10:00'))->toBe([])
        ->and(Activity::query()->find($id))->not->toBeNull()
        ->and(Activity::query()->where('event', 'logs_purged')->exists())->toBeFalse();
});

it('ne purge jamais un journal non paramétré, ni un journal dont la durée est vide', function () {
    purgeDurations(['security_months' => 1]);
    $other = purgeEntry('default', '2015-01-01 10:00');
    $audit = purgeEntry('audit', '2015-01-01 10:00');
    $security = purgeEntry('security', '2015-01-01 10:00');

    expect(purgeAt('2026-12-15 10:00'))->toBe(['security' => 1])
        ->and(Activity::query()->find($other))->not->toBeNull()
        ->and(Activity::query()->find($audit))->not->toBeNull()
        ->and(Activity::query()->find($security))->toBeNull();
});

it('supprime par lots et inscrit une synthèse sans contenu dans le journal de sécurité', function () {
    purgeDurations(['customer_access_months' => 12, 'audit_months' => 60]);
    $rows = array_map(fn (int $i): array => [
        'log_name' => 'customer_access',
        'description' => 'Recherche de Dupont',
        'created_at' => '2024-01-01 10:00:00',
        'updated_at' => '2024-01-01 10:00:00',
    ], range(1, LogPurge::BATCH + 5));
    Activity::query()->insert($rows);

    expect(purgeAt('2026-12-15 10:00'))->toBe(['audit' => 0, 'customer_access' => LogPurge::BATCH + 5]);

    $summary = Activity::query()->where('log_name', 'security')->where('event', 'logs_purged')->sole();

    expect(Activity::query()->where('log_name', 'customer_access')->count())->toBe(0)
        ->and($summary->properties['deleted'])->toBe(['audit' => 0, 'customer_access' => LogPurge::BATCH + 5])
        ->and($summary->properties['before'])->toBe(['audit' => '2021-12-15', 'customer_access' => '2025-12-15'])
        ->and(json_encode($summary->properties->all()).$summary->description)->not->toContain('Dupont');
});

// --- Alerte d'espace de stockage ----------------------------------------------

it('n\'alerte pas tant que le quota de l\'hébergement est vide (Q108)', function () {
    Notification::fake();
    storageUsedMb(10_000);

    expect(app(StorageSettings::class)->quota_mb)->toBeNull()
        ->and(app(StorageSettings::class)->alert_percent)->toBe(80)
        ->and(storageAlertAt('2026-12-15 03:20'))->toBeFalse();

    Notification::assertNothingSent();
});

it('n\'alerte pas sous le seuil', function () {
    Notification::fake();
    storageQuota(1000);
    storageUsedMb(799);

    expect(storageAlertAt('2026-12-15 03:20'))->toBeFalse();
    Notification::assertNothingSent();
});

it('prévient les super admins actifs au-delà du seuil, puis pas avant 7 jours', function () {
    Notification::fake();
    $inactive = userWithProfile(Role::SuperAdmin, ['is_active' => false]);
    $admin = userWithProfile(Role::Admin);
    storageQuota(1000);
    storageUsedMb(850);

    expect(storageAlertAt('2026-12-15 03:20'))->toBeTrue();
    Notification::assertSentTo($this->superAdmin, StorageSpaceNotification::class, fn (StorageSpaceNotification $n): bool => $n->percent === 85);
    Notification::assertNotSentTo([$inactive, $admin], StorageSpaceNotification::class);

    expect(storageAlertAt('2026-12-16 03:20'))->toBeFalse()
        ->and(storageAlertAt('2026-12-22 03:15'))->toBeFalse()
        ->and(storageAlertAt('2026-12-22 03:20'))->toBeTrue()
        ->and(SentAlert::query()->where('event', StorageSpaceAlert::EVENT)->count())->toBe(2);
});

it('mesure les fichiers du disque privé et la base de données', function () {
    $usage = app(StorageUsage::class);

    expect($usage->databaseBytes())->toBeGreaterThan(0)
        ->and($usage->usedBytes())->toBe($usage->filesBytes() + $usage->databaseBytes());
});

it('règle le quota depuis la page, super admin seul, et journalise le changement', function () {
    $this->actingAs($this->superAdmin)->get(StorageSettingsPage::getUrl())->assertOk()->assertSee('Utilisé aujourd');

    Livewire::actingAs($this->superAdmin)->test(StorageSettingsPage::class)
        ->set('data.quota_mb', '5000')
        ->set('data.alert_percent', '85')
        ->call('save')
        ->assertHasNoErrors();

    $log = Activity::query()->where('event', 'settings_updated')->sole();

    expect(app(StorageSettings::class)->quota_mb)->toBe(5000)
        ->and(app(StorageSettings::class)->alert_percent)->toBe(85)
        ->and($log->properties['group'])->toBe('storage')
        ->and($log->properties['old'])->toBe(['quota_mb' => null, 'alert_percent' => 80])
        ->and($log->properties['attributes'])->toBe(['quota_mb' => 5000, 'alert_percent' => 85]);

    $admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->actingAs($admin)->get(StorageSettingsPage::getUrl())->assertForbidden();
    expect(fn () => app(UpdateSettings::class)->handle(app(StorageSettings::class), ['quota_mb' => 1], $admin))->toThrow(Exception::class);
});

it('refuse un seuil hors de 50 à 99 %', function (string $value) {
    Livewire::actingAs($this->superAdmin)->test(StorageSettingsPage::class)
        ->set('data.alert_percent', $value)
        ->call('save')
        ->assertHasErrors(['data.alert_percent']);
})->with(['49', '100']);

// --- Planification -------------------------------------------------------------

it('planifie la purge à 03:15 et l\'alerte d\'espace à 03:20, chaque jour', function () {
    $events = collect(app(Schedule::class)->events())->keyBy('description');

    expect($events['logs-purge']->expression)->toBe('15 3 * * *')
        ->and($events['storage-alert']->expression)->toBe('20 3 * * *');
});
