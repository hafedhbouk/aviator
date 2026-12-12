<?php

use App\Models\Agency;
use App\Support\Authorization\Role;
use App\Support\Release\ReleaseInfo;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Phase 10, lot L12 (D107) : version installée, lue dans le fichier RELEASE écrit par
 * scripts/build-release.sh, affichée dans le profil et par aviator:check-environment.
 */

beforeEach(function () {
    $this->releaseFile = tempnam(sys_get_temp_dir(), 'aviator-release-');
    config(['aviator.release_file' => $this->releaseFile]);
});

afterEach(function () {
    if (is_string($this->releaseFile ?? null) && file_exists($this->releaseFile)) {
        unlink($this->releaseFile);
    }
});

/** Écrit RELEASE exactement comme build-release.sh (printf, fins de ligne LF). */
function writeRelease(string $path, string $version, string $builtAt = '2026-12-12T09:15:00Z'): void
{
    file_put_contents($path, "version={$version}\ncommit=0123456789abcdef0123456789abcdef01234567\nbuilt_at={$builtAt}\n");
}

it('annonce une copie de développement sans fichier RELEASE', function () {
    unlink($this->releaseFile);
    $release = ReleaseInfo::current();

    expect($release->version())->toBeNull()
        ->and($release->isProduction())->toBeFalse()
        ->and($release->label())->toBe('Copie de développement (aucun fichier RELEASE)');
});

it('distingue production, version candidate et archive de branche, date en heure de Tunis', function (string $version, bool $production, bool $candidate, string $label) {
    writeRelease($this->releaseFile, $version);
    $release = ReleaseInfo::current();

    expect($release->version())->toBe($version)
        ->and($release->isProduction())->toBe($production)
        ->and($release->isCandidate())->toBe($candidate)
        // 09:15 UTC = 10:15 à Tunis (UTC+1, sans heure d'été).
        ->and($release->builtAt()?->format('Y-m-d H:i'))->toBe('2026-12-12 10:15')
        ->and($release->label())->toBe($label);
})->with([
    'production' => ['v1.0.0', true, false, 'v1.0.0 · construite le 12/12/2026 à 10:15'],
    'candidate' => ['v1.0.0-rc.1', false, true, 'v1.0.0-rc.1 · version candidate · construite le 12/12/2026 à 10:15'],
    'branche' => ['phase-10-mise-en-production-a85c967', false, false, 'phase-10-mise-en-production-a85c967 · version de recette · construite le 12/12/2026 à 10:15'],
]);

it('ignore une version ou une date illisible, sans erreur', function () {
    file_put_contents($this->releaseFile, "version=<script>alert(1)</script>\nbuilt_at=pas une date\n");
    expect(ReleaseInfo::current()->label())->toBe('Copie de développement (aucun fichier RELEASE)');

    file_put_contents($this->releaseFile, "version=v1.0.0\nbuilt_at=pas une date\n");
    expect(ReleaseInfo::current()->builtAt())->toBeNull()
        ->and(ReleaseInfo::current()->label())->toBe('v1.0.0');
});

it('affiche la version installée en bas du profil, pour chaque profil', function (Role $role) {
    writeRelease($this->releaseFile, 'v1.0.0-rc.1');
    $user = $role === Role::AgencyUser
        ? userWithProfile($role, ['agency_id' => Agency::factory()->create()->id])
        : withTwoFactor(userWithProfile($role));

    $this->actingAs($user)->get('/admin/profile')
        ->assertOk()
        ->assertSee('Version installée : v1.0.0-rc.1 · version candidate · construite le 12/12/2026 à 10:15');
})->with([Role::SuperAdmin, Role::Admin, Role::AgencyUser]);

it('affiche la version installée dans aviator:check-environment', function () {
    writeRelease($this->releaseFile, 'v1.0.0');
    $this->travelTo(CarbonImmutable::parse('2026-12-12 11:00', 'Africa/Tunis'));

    $this->artisan('aviator:check-environment')
        ->expectsOutputToContain('Version installée : v1.0.0 · construite le 12/12/2026 à 10:15');
});
