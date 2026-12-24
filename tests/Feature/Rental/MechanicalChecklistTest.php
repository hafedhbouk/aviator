<?php

use App\Domain\Fleet\Health\HealthPoint;
use App\Domain\Fleet\Health\VehicleHealth;
use App\Domain\Rental\Actions\OpenContract;
use App\Domain\Rental\Actions\RecordInspection;
use App\Domain\Rental\Actions\RegisterReturn;
use App\Domain\Rental\Actions\SaveContractDriver;
use App\Domain\Rental\Actions\StartRental;
use App\Domain\Rental\Exceptions\ContractException;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Domain\Setup\Actions\UpdateSettings;
use App\Enums\InspectionType;
use App\Enums\MechanicalCheckResult;
use App\Enums\VehicleHealthLevel;
use App\Filament\Resources\Contracts\Pages\InspectContract;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\InspectionCheck;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Settings\FleetSettings;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use App\Support\Sequences\SequenceAllocator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Avenant « Évolutions du parc », lot E3b (Q133) : check-list mécanique de l'état des lieux de
 * retour, réglable par le super admin, reprise dans la santé du véhicule une fois le retour
 * validé. Parcours réel : contrat au comptoir, départ signé, retour saisi puis enregistré.
 */

beforeEach(function () {
    customersFoundByAllUsers();
    CarbonImmutable::setTestNow('2027-03-10 09:00');
    Storage::fake(PrivateFiles::DISK);

    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);

    $category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine']);
    $season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $admin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $category->id, 'season_id' => $season->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '100,000']],
    ], $admin);
    $this->vehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $category->id, 'mileage' => 42000])->refresh();
    foreach (['insurance', 'technical_inspection', 'road_tax'] as $type) {
        VehicleDocument::query()->create(['vehicle_id' => $this->vehicle->id, 'type' => $type, 'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31']);
    }
    $customer = Customer::factory()->create(['origin_agency_id' => $this->sfax->id]);
    app(SequenceAllocator::class)->prepare(OpenContract::sequence());

    $this->record = app(RecordInspection::class);
    $this->contract = app(OpenContract::class)->atCounter([
        'customer_id' => $customer->id, 'agency_id' => $this->sfax->id, 'vehicle_id' => $this->vehicle->id,
        'starts_at' => '2027-03-10 09:00', 'ends_at' => '2027-03-13 09:00',
    ], $this->agent);
    app(SaveContractDriver::class)->handle($this->contract, [
        'first_name' => 'Amel', 'last_name' => 'Trabelsi', 'license_number' => '12/345678',
        'birth_date' => '1990-01-15', 'license_issued_on' => '2010-01-15', 'license_expires_on' => '2032-01-15', 'is_primary' => true,
    ], $this->agent);
    $this->departure = $this->record->open($this->contract, InspectionType::Departure, $this->agent);
    $this->record->update($this->departure, ['mileage' => 42100, 'fuel_eighths' => 8], $this->agent);
    $this->record->sign($this->departure, mchSignature(), $this->agent);
    $this->contract = app(StartRental::class)->handle($this->contract, $this->agent);

    CarbonImmutable::setTestNow('2027-03-13 09:00');
    $this->return = $this->record->open($this->contract->fresh(), InspectionType::Return, $this->agent);
    $this->record->update($this->return, ['mileage' => 42500, 'fuel_eighths' => 8], $this->agent);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function mchSignature(): string
{
    $image = imagecreatetruecolor(200, 80);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
    imageline($image, 5, 70, 190, 10, (int) imagecolorallocate($image, 0, 0, 0));
    ob_start();
    imagepng($image);

    return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
}

it('enregistre la check-list du retour, point par point, et remplace une saisie', function () {
    $this->record->setCheck($this->return, 'Freins', MechanicalCheckResult::Watch, null, $this->agent);
    $this->record->setCheck($this->return, 'Freins', MechanicalCheckResult::Fault, '  Plaquettes usées  ', $this->agent);
    $this->record->setCheck($this->return, 'Pneus', MechanicalCheckResult::Ok, null, $this->agent);

    expect($this->return->checks()->get()->map(fn (InspectionCheck $check): array => [$check->point, $check->result, $check->note])->all())->toBe([
        ['Freins', MechanicalCheckResult::Fault, 'Plaquettes usées'],
        ['Pneus', MechanicalCheckResult::Ok, null],
    ]);
});

it('refuse la check-list au départ, un point inconnu et un retour validé', function () {
    expect(fn () => $this->record->setCheck($this->departure->fresh(), 'Freins', MechanicalCheckResult::Ok, null, $this->agent))
        ->toThrow(ContractException::class)
        ->and(fn () => $this->record->setCheck($this->return, 'Embrayage', MechanicalCheckResult::Ok, null, $this->agent))
        ->toThrow(InvalidArgumentException::class, 'Point de contrôle inconnu');

    $this->record->sign($this->return, mchSignature(), $this->agent);
    app(RegisterReturn::class)->handle($this->contract->fresh(), [], $this->agent);

    expect(fn () => $this->record->setCheck($this->return->fresh(), 'Freins', MechanicalCheckResult::Ok, null, $this->agent))
        ->toThrow(ContractException::class);
});

it('reprend la check-list du dernier retour validé dans la santé du véhicule', function () {
    $this->record->setCheck($this->return, 'Freins', MechanicalCheckResult::Fault, 'Plaquettes usées', $this->agent);
    $this->record->setCheck($this->return, 'Pneus', MechanicalCheckResult::Watch, null, $this->agent);
    $this->record->setCheck($this->return, 'Niveaux', MechanicalCheckResult::Ok, null, $this->agent);

    // Pas encore validé : rien dans la santé.
    expect(app(VehicleHealth::class)->for($this->vehicle->fresh(), $this->agent)->mechanical)->toBe([]);

    $this->record->sign($this->return, mchSignature(), $this->agent);
    app(RegisterReturn::class)->handle($this->contract->fresh(), [], $this->agent);
    $report = app(VehicleHealth::class)->for($this->vehicle->fresh(), $this->agent);

    expect(array_map(fn (HealthPoint $point): array => [$point->label, $point->level, $point->status, $point->detail], $report->mechanical))->toBe([
        ['Freins', VehicleHealthLevel::Action, 'À réparer', 'Plaquettes usées'],
        ['Pneus', VehicleHealthLevel::Watch, 'À surveiller', null],
        ['Niveaux', VehicleHealthLevel::Good, 'Bon', null],
    ])
        ->and($report->mechanicalSource)->toBe('contrôle du 13/03/2027, au retour du contrat '.$this->contract->number)
        ->and($report->level())->toBe(VehicleHealthLevel::Action)
        ->and($report->alerts()[0]->sentence())->toBe('Freins : Plaquettes usées');
});

it('montre la check-list sur l’écran du retour et enregistre un choix', function () {
    $this->actingAs($this->agent);

    Livewire::test(InspectContract::class, ['record' => $this->contract->id, 'type' => 'return'])
        ->assertSee('Contrôle mécanique')
        ->assertSee('Voyants du tableau de bord')
        ->set('checkNotes.1', 'Bruit au freinage')
        ->call('setCheck', 1, 'fault')
        ->assertSee('Précision');

    expect(InspectionCheck::query()->sole()->only(['point', 'note']))->toBe(['point' => 'Freins', 'note' => 'Bruit au freinage']);

    Livewire::test(InspectContract::class, ['record' => $this->contract->id, 'type' => 'departure'])
        ->assertDontSee('Contrôle mécanique');
});

it('laisse le super admin régler la liste ; vide, la check-list disparaît', function () {
    app(UpdateSettings::class)->handle(app(FleetSettings::class), ['mechanical_checklist' => [' Pneus ', 'Pneus', '', 'Climatisation']], $this->superAdmin);
    expect(app(FleetSettings::class)->mechanical_checklist)->toBe(['Pneus', 'Climatisation']);

    app(UpdateSettings::class)->handle(app(FleetSettings::class), ['mechanical_checklist' => []], $this->superAdmin);
    $this->actingAs($this->agent);
    Livewire::test(InspectContract::class, ['record' => $this->contract->id, 'type' => 'return'])
        ->assertDontSee('Contrôle mécanique');
});
