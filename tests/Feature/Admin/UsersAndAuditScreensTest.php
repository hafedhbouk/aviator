<?php

use App\Domain\Administration\Actions\SetUserActive;
use App\Domain\Administration\AuditTrail;
use App\Domain\Administration\Exceptions\UserManagementException;
use App\Domain\Administration\PermissionMatrix;
use App\Enums\AuditCategory;
use App\Enums\TwoFactorState;
use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Agency;
use App\Models\ApprovalRequest;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Role;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role as RoleModel;

/*
 * Lot L16 de la phase 9 (D92) : BO-Users (comptes, 2FA, statut, réinitialiser, désactiver,
 * matrice des droits lue en base) et BO-Audit (types, filtres, détail, export journalisé).
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin, ['name' => 'Direction Aviator']));
    $this->admin = withTwoFactor(userWithProfile(Role::Admin, ['name' => 'Admin Siège']));
    $this->agency = Agency::factory()->create(['name' => 'Djerba']);
    $this->agent = userWithProfile(Role::AgencyUser, ['name' => 'Agence Djerba', 'agency_id' => $this->agency->id]);
});

/** Entrée de journal écrite directement, d'un type donné. */
function auditEntry(string $log, ?string $event, ?object $subject = null, string $text = 'Entrée'): Activity
{
    $logger = activity($log)->withProperties([]);

    if ($event !== null) {
        $logger->event($event);
    }

    if ($subject !== null) {
        $logger->performedOn($subject);
    }

    return $logger->log($text);
}

// --- BO-Users ------------------------------------------------------------------

it('présente les comptes comme la maquette : 2FA activée, à activer ou facultative, statut', function () {
    $this->actingAs($this->superAdmin)
        ->get(ListUsers::getUrl())
        ->assertOk()
        ->assertSee('Utilisateurs et droits')
        ->assertSee('+ Nouvel utilisateur')
        ->assertSee('Rôles et permissions (section 3.1)')
        ->assertSee('jamais supprimé');

    $unconfigured = userWithProfile(Role::Admin);

    expect(TwoFactorState::of($this->admin, false))->toBe(TwoFactorState::Enabled)
        ->and(TwoFactorState::of($unconfigured, false))->toBe(TwoFactorState::Required)
        ->and(TwoFactorState::of($this->agent, false))->toBe(TwoFactorState::Optional)
        ->and(TwoFactorState::of($this->agent, true))->toBe(TwoFactorState::Required);
});

it('tire la matrice des droits des permissions réellement attribuées aux rôles', function () {
    $rows = collect(app(PermissionMatrix::class)->rows())->keyBy('permission');

    foreach (Permission::cases() as $permission) {
        foreach (Role::cases() as $role) {
            expect($rows[$permission->value]['roles'][$role->value])
                ->toBe(in_array($role, $permission->defaultRoles(), true), "{$permission->value} / {$role->value}");
        }
    }

    RoleModel::findByName(Role::Admin->value)->revokePermissionTo(Permission::StatisticsView->value);

    expect(collect(app(PermissionMatrix::class)->rows())->keyBy('permission')[Permission::StatisticsView->value]['roles'][Role::Admin->value])->toBeFalse();
});

it('désactive et réactive un compte depuis la liste, journalisé, sessions coupées', function () {
    Livewire::actingAs($this->superAdmin)->test(ListUsers::class)
        ->callTableAction('deactivate', $this->agent)
        ->assertNotified('Compte désactivé, sessions coupées.');

    expect($this->agent->refresh()->is_active)->toBeFalse()
        ->and(Activity::query()->where('event', 'user_deactivated')->sole()->causer_id)->toBe($this->superAdmin->id);

    Livewire::actingAs($this->superAdmin)->test(ListUsers::class)
        ->callTableAction('reactivate', $this->agent);

    expect($this->agent->refresh()->is_active)->toBeTrue()
        ->and(Activity::query()->where('event', 'user_reactivated')->count())->toBe(1);
});

it('ne désactive ni un super admin, ni soi-même, ni pour un autre profil que le super admin', function () {
    $otherSuperAdmin = userWithProfile(Role::SuperAdmin);

    expect(fn () => app(SetUserActive::class)->handle($otherSuperAdmin, false, $this->superAdmin))->toThrow(UserManagementException::class)
        ->and(fn () => app(SetUserActive::class)->handle($this->agent, false, $this->admin))->toThrow(UserManagementException::class, 'super admin')
        ->and($this->agent->refresh()->is_active)->toBeTrue();

    Livewire::actingAs($this->superAdmin)->test(ListUsers::class)
        ->assertTableActionHidden('deactivate', $otherSuperAdmin)
        ->assertTableActionHidden('deactivate', $this->superAdmin)
        ->assertTableActionVisible('deactivate', $this->agent);
});

it('réserve la liste des comptes au super admin', function (string $who) {
    $this->actingAs($this->{$who})->get(ListUsers::getUrl())->assertForbidden();
})->with(['admin', 'agent']);

// --- BO-Audit ------------------------------------------------------------------

it('classe chaque entrée dans un type, et filtre sur la même règle', function () {
    $entries = [
        AuditCategory::CustomerData->value => auditEntry('customer_access', 'customer_search'),
        AuditCategory::AccessDenied->value => auditEntry('security', 'access_denied'),
        AuditCategory::Approval->value => auditEntry('audit', 'updated', (new ApprovalRequest)->forceFill(['id' => 9001])),
        AuditCategory::Rights->value => auditEntry('security', 'user_deactivated', $this->agent),
        AuditCategory::Finance->value => auditEntry('audit', 'export_downloaded'),
        AuditCategory::Security->value => auditEntry('security', 'login', $this->agent),
        AuditCategory::Change->value => auditEntry('audit', null, $this->agency),
    ];
    $trail = app(AuditTrail::class);

    foreach ($entries as $category => $entry) {
        $case = AuditCategory::from($category);

        expect($trail->categoryOf($entry))->toBe($case, $category)
            ->and($trail->query($case)->whereKey(array_map(fn (Activity $e): int => $e->id, $entries))->pluck('id')->all())
            ->toBe([$entry->id], $category);
    }
});

it('affiche la liste, les pastilles et le détail avant et après d\'une ligne', function () {
    $this->actingAs($this->superAdmin);
    $this->agency->update(['phone' => '+216 75 111 111']);
    $entry = Activity::query()->where('subject_type', $this->agency->getMorphClass())->where('event', 'updated')->latest('id')->firstOrFail();

    Livewire::test(ListActivityLogs::class)
        ->assertSee(['Tout', 'Données clients', 'Approbation', 'Accès refusé', 'Modification', 'Finance', 'Droits', 'Sécurité'])
        ->assertSee('Choisissez une ligne')
        ->call('select', $entry->id)
        ->assertSee('+216 75 111 111')
        ->assertSee('Champ')
        ->call('filterCategory', AuditCategory::AccessDenied->value)
        ->assertSee('Aucune entrée pour ces filtres.');
});

it('enregistre l\'adresse IP et l\'appareil des entrées écrites depuis l\'application', function () {
    // Écrite avant toute requête, comme depuis la console ou la file : aucune route.
    $console = auditEntry('audit', 'settings_updated');

    Livewire::actingAs($this->superAdmin)->test(ListUsers::class)->callTableAction('deactivate', $this->agent);
    $entry = Activity::query()->where('event', 'user_deactivated')->sole();

    expect($entry->ip_address)->toBe('127.0.0.1')
        ->and($entry->device)->not->toBeNull()
        ->and($console->refresh()->ip_address)->toBeNull()
        ->and($console->device)->toBeNull();
});

it('exporte les entrées filtrées, super admin seul, et journalise l\'export', function () {
    auditEntry('security', 'access_denied', null, 'Accès refusé au carnet');
    auditEntry('audit', null, $this->agency, 'Agence modifiée');

    $file = app(AuditTrail::class)->export($this->superAdmin, AuditCategory::AccessDenied);
    $log = Activity::query()->where('event', 'audit_exported')->sole();

    expect($file['count'])->toBe(1)
        ->and(filesize($file['path']))->toBeGreaterThan(0)
        ->and($log->causer_id)->toBe($this->superAdmin->id)
        ->and($log->properties['category'])->toBe('access_denied')
        ->and($log->properties['rows'])->toBe(1)
        ->and(fn () => app(AuditTrail::class)->export($this->admin))->toThrow(AuthorizationException::class);

    @unlink($file['path']);
});

it('exporte le journal sans une requête par ligne, les plus récentes d\'abord', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $file = app(AuditTrail::class)->export($this->superAdmin, AuditCategory::AccessDenied);
        DB::disableQueryLog();

        $reader = new Reader;
        $reader->open($file['path']);
        $operations = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $operations[] = $row->toArray()[3];
            }
        }
        $reader->close();
        @unlink($file['path']);
        $this->operations = array_slice($operations, 1);

        return count(DB::getQueryLog());
    };
    $add = function (int $from, int $to): void {
        foreach (range($from, $to) as $i) {
            activity('security')->causedBy($this->agent)->event('access_denied')->log("Refus {$i}");
        }
    };

    $add(1, 2);
    $count(); // charge les droits de l'utilisateur, une fois
    $small = $count();
    $add(3, 30);

    expect($count())->toBe($small)
        ->and($this->operations)->toHaveCount(30)
        ->and($this->operations[0])->toBe('Refus 30')
        ->and($this->operations[29])->toBe('Refus 1');
});

it('réserve le journal au super admin, page comme export', function (string $who) {
    $this->actingAs($this->{$who})->get(ListActivityLogs::getUrl())->assertForbidden();
})->with(['admin', 'agent']);
