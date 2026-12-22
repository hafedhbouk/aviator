<?php

use App\Domain\Fleet\Actions\RecordMileage;
use App\Domain\Fleet\Financing\Actions\SaveFinancing;
use App\Domain\Fleet\Health\HealthPoint;
use App\Domain\Fleet\Health\VehicleHealth;
use App\Enums\FinancingMode;
use App\Enums\IncidentStatus;
use App\Enums\VehicleDocumentType;
use App\Enums\VehicleHealthLevel;
use App\Enums\VehicleStatus;
use App\Filament\Pages\FleetHealthPage;
use App\Filament\Resources\Vehicles\Pages\ViewVehicle;
use App\Filament\Resources\Vehicles\RelationManagers\HealthRelationManager;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Agency;
use App\Models\Incident;
use App\Models\MaintenancePlan;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Settings\FleetSettings;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Avenant « Évolutions du parc », lot E3 : santé du véhicule (onglet de la fiche) et du parc
 * (liste triée par urgence). Jeu du 15/06/2027 : un véhicule de Sfax à problèmes (visite
 * échue, assurance proche, vignette absente, vidange proche, leasing qui finit, sinistre
 * ouvert), un véhicule de Sfax en règle, un véhicule de Tunis dont l'assurance approche et
 * un véhicule sorti du parc.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-06-15 09:00');
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->tunis = Agency::factory()->create(['code' => 'TUN', 'name' => 'Tunis']);
    $this->agentSfax = withTwoFactor(userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]));
    $category = VehicleCategory::factory()->create();
    $insurer = Supplier::query()->create(['type' => 'insurer', 'name' => 'Assurance fictive', 'is_active' => true]);
    $lessor = Supplier::query()->create(['type' => 'leasing_company', 'name' => 'Leasing fictif', 'is_active' => true]);

    $vehicle = fn (Agency $agency, string $plate, array $attributes = []): Vehicle => Vehicle::factory()->create([
        'agency_id' => $agency->id, 'vehicle_category_id' => $category->id, 'plate_number' => $plate, 'mileage' => 44000, ...$attributes,
    ])->refresh();
    $document = fn (Vehicle $target, VehicleDocumentType $type, string $until) => VehicleDocument::query()->create([
        'vehicle_id' => $target->id, 'type' => $type->value, 'supplier_id' => $insurer->id, 'reference' => $type->value.'-'.$target->id,
        'valid_from' => '2027-01-01', 'valid_until' => $until,
    ]);

    $this->worn = $vehicle($this->sfax, '210 TU 2001', ['financing_mode' => FinancingMode::Leasing]);
    $this->sound = $vehicle($this->sfax, '210 TU 2002');
    $this->tunisCar = $vehicle($this->tunis, '210 TU 2003');
    $this->retired = $vehicle($this->sfax, '210 TU 2004');
    $this->retired->forceFill(['status' => VehicleStatus::Retired])->saveQuietly();

    $document($this->worn, VehicleDocumentType::Insurance, '2027-06-25');
    $document($this->worn, VehicleDocumentType::TechnicalInspection, '2027-06-01');
    foreach ([$this->sound, $this->retired] as $target) {
        foreach ([VehicleDocumentType::Insurance, VehicleDocumentType::TechnicalInspection, VehicleDocumentType::RoadTax] as $type) {
            $document($target, $type, '2028-01-31');
        }
    }
    $document($this->tunisCar, VehicleDocumentType::Insurance, '2027-07-01');
    $document($this->tunisCar, VehicleDocumentType::TechnicalInspection, '2028-01-31');
    $document($this->tunisCar, VehicleDocumentType::RoadTax, '2028-01-31');

    app(SaveFinancing::class)->handle($this->worn, null, [
        'type' => 'leasing', 'supplier_id' => $lessor->id, 'reference' => 'LS-2', 'starts_on' => '2024-08-01', 'first_due_on' => '2024-09-01',
        'ends_on' => '2027-08-01', 'monthly_amount_excl_tax' => '900,000', 'monthly_amount_incl_tax' => '1 071,000',
    ], $this->admin);

    MaintenancePlan::query()->create(['vehicle_id' => $this->worn->id, 'label' => 'Vidange et filtres', 'interval_km' => 10000, 'last_done_mileage' => 40000, 'active' => true]);
    MaintenancePlan::query()->create(['vehicle_id' => $this->worn->id, 'label' => 'Pneus', 'interval_months' => 24, 'last_done_on' => '2026-01-01', 'active' => true]);

    // Rythme : 4 500 km du 01/03 au 10/06, soit 50 km par jour sur les 90 derniers jours.
    $record = app(RecordMileage::class);
    $record->handle($this->worn, 45000, $this->admin, recordedAt: CarbonImmutable::parse('2027-03-01 10:00'));
    $record->handle($this->worn, 49500, $this->admin, recordedAt: CarbonImmutable::parse('2027-06-10 10:00'));
    $this->worn->refresh();

    Incident::query()->create([
        'number' => 'SIN-2027-0001', 'vehicle_id' => $this->worn->id, 'agency_id' => $this->sfax->id, 'occurred_at' => '2027-06-05 14:00',
        'description' => 'Choc à l’arrière sur un parking', 'status' => IncidentStatus::Open,
    ]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * @param  list<HealthPoint>  $points
 * @return array<string, array{0: string, 1: string}>
 */
function healthPoints(array $points): array
{
    $out = [];
    foreach ($points as $point) {
        $out[$point->label] = [$point->level->value, $point->status];
    }

    return $out;
}

it('regroupe échéances, départ, entretien, kilométrage et sinistres d’un véhicule', function () {
    $report = app(VehicleHealth::class)->for($this->worn, $this->admin);

    expect(healthPoints($report->deadlines))->toBe([
        'Assurance' => ['watch', 'À prévoir'],
        'Visite technique' => ['action', 'Échue'],
        'Vignette' => ['watch', 'Non renseignée'],
        'Fin du leasing' => ['watch', 'À décider'],
    ])
        ->and($report->deadlines[0]->detail)->toBe('dans 10 j (25/06/2027)')
        ->and($report->missingForDeparture)->toBe([VehicleDocumentType::TechnicalInspection])
        ->and(healthPoints($report->maintenance))->toBe([
            'Pneus' => ['good', 'À jour'],
            'Vidange et filtres' => ['watch', 'À prévoir'],
        ])
        ->and($report->maintenance[1]->detail)->toContain('estimée vers le 25/06/2027')
        ->and(healthPoints($report->other))->toBe(['Sinistre SIN-2027-0001' => ['watch', 'Sinistre ouvert']])
        ->and($report->kmLast12Months)->toBe(5500)
        ->and(array_map(fn (array $row): int => $row['km'], $report->monthlyKm))->toBe([0, 0, 0, 0, 0, 0, 0, 0, 1000, 0, 0, 4500])
        ->and($report->monthlyKm[0]['month']->toDateString())->toBe('2026-07-01')
        ->and($report->level())->toBe(VehicleHealthLevel::Action)
        ->and($report->mostUrgent()?->label)->toBe('Visite technique')
        ->and(array_map(fn (HealthPoint $point): string => $point->label, $report->alerts()))->toBe([
            'Visite technique', 'Départ en location', 'Assurance', 'Vidange et filtres', 'Fin du leasing', 'Vignette', 'Sinistre SIN-2027-0001',
        ]);
});

it('ne montre le financement qu’au siège', function () {
    $labels = fn ($user): array => array_map(fn (HealthPoint $point): string => $point->label, app(VehicleHealth::class)->for($this->worn, $user)->deadlines);

    expect($labels($this->admin))->toContain('Fin du leasing')
        ->and($labels($this->agentSfax))->not->toContain('Fin du leasing');
});

it('suit les seuils réglés par le super admin', function () {
    $settings = app(FleetSettings::class);
    $settings->health_watch_days = 5;
    $settings->health_financing_watch_days = 30;
    $settings->save();

    $report = app(VehicleHealth::class)->for($this->worn->refresh(), $this->admin);

    expect(healthPoints($report->deadlines)['Assurance'])->toBe(['good', 'À jour'])
        ->and(healthPoints($report->deadlines)['Fin du leasing'])->toBe(['good', 'En cours']);
});

it('classe le parc du plus urgent au moins urgent, dans la portée de l’utilisateur', function () {
    $health = app(VehicleHealth::class);
    $plates = fn (array $reports): array => array_map(fn ($report): string => $report->vehicle->plate_number, $reports);

    $all = $health->fleet($this->admin);
    $tunisOnly = $health->fleet($this->admin, $this->tunis->id);
    $this->actingAs($this->agentSfax);
    $sfaxOnly = $health->fleet($this->agentSfax);

    expect($plates($all))->toBe(['210 TU 2001', '210 TU 2003', '210 TU 2002'])
        ->and(VehicleHealth::counts($all))->toBe(['good' => 1, 'watch' => 1, 'action' => 1])
        ->and($plates($tunisOnly))->toBe(['210 TU 2003'])
        ->and($plates($sfaxOnly))->toBe(['210 TU 2001', '210 TU 2002']);
});

it('affiche la santé du parc avec ses tuiles et son filtre', function () {
    $this->actingAs($this->admin)->get(VehicleResource::getUrl())->assertOk()->assertSee(FleetHealthPage::getUrl(), false);

    $this->actingAs($this->admin)->get(FleetHealthPage::getUrl())->assertOk()
        ->assertSeeInOrder(['210 TU 2001', '210 TU 2003', '210 TU 2002'])
        ->assertSee('Visite technique : échue le 01/06/2027')
        ->assertSee('Toutes les agences');

    Livewire::actingAs($this->admin)->test(FleetHealthPage::class)
        ->call('filterLevel', 'watch')
        ->assertSee('210 TU 2003')->assertDontSee('210 TU 2001')
        ->call('filterLevel', 'watch')
        ->set('agency', $this->tunis->id)
        ->assertSee('210 TU 2003')->assertDontSee('210 TU 2002');

    $this->actingAs($this->agentSfax)->get(FleetHealthPage::getUrl())->assertOk()
        ->assertSee('210 TU 2001')->assertDontSee('210 TU 2003')->assertDontSee('Toutes les agences');
});

it('montre l’onglet « Santé » de la fiche, sans le financement pour l’agence', function () {
    $this->actingAs($this->admin);
    Livewire::test(HealthRelationManager::class, ['ownerRecord' => $this->worn, 'pageClass' => ViewVehicle::class])
        ->assertSee('Action requise')
        ->assertSee('échue le 01/06/2027')
        ->assertSee('estimée vers le 25/06/2027')
        ->assertSee('Fin du leasing')
        ->assertSee('Bloqué');

    $this->actingAs($this->agentSfax);
    expect(HealthRelationManager::canViewForRecord($this->worn, ViewVehicle::class))->toBeTrue()
        ->and(HealthRelationManager::canViewForRecord($this->tunisCar, ViewVehicle::class))->toBeFalse();
    Livewire::test(HealthRelationManager::class, ['ownerRecord' => $this->worn, 'pageClass' => ViewVehicle::class])
        ->assertSee('Visite technique')
        ->assertDontSee('Fin du leasing');
});
