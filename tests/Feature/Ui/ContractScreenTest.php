<?php

use App\Domain\Rental\Actions\OpenContract;
use App\Domain\Rental\Actions\RecordInspection;
use App\Domain\Rental\Actions\SaveContractDriver;
use App\Domain\Rental\Actions\StartRental;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Enums\InspectionType;
use App\Filament\Resources\Contracts\ContractResource;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use App\Support\Sequences\SequenceAllocator;
use App\Support\Ui\Format;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/*
 * Fiche du contrat (BO-Contrat-Detail) : cartes Véhicule, État des lieux de départ,
 * Documents (D-10) et Historique, lues dans les données enregistrées par le parcours réel.
 */

beforeEach(function () {
    customersFoundByAllUsers();

    CarbonImmutable::setTestNow('2027-03-10 09:00');
    Storage::fake(PrivateFiles::DISK);

    $admin = withTwoFactor(userWithProfile(Role::Admin));
    $sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $sfax->id, 'name' => 'Agent de Sfax']);
    $category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine']);
    $season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $admin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $category->id, 'season_id' => $season->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '100,000']],
    ], $admin);
    $vehicle = Vehicle::factory()->create(['agency_id' => $sfax->id, 'vehicle_category_id' => $category->id, 'mileage' => 42000]);
    foreach (['insurance', 'technical_inspection'] as $type) {
        VehicleDocument::query()->create(['vehicle_id' => $vehicle->id, 'type' => $type, 'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31']);
    }
    $customer = Customer::factory()->create(['origin_agency_id' => $sfax->id, 'first_name' => 'Amel', 'last_name' => 'Trabelsi']);
    app(SequenceAllocator::class)->prepare(OpenContract::sequence());

    $this->contract = app(OpenContract::class)->atCounter([
        'customer_id' => $customer->id, 'agency_id' => $sfax->id, 'vehicle_id' => $vehicle->id,
        'starts_at' => '2027-03-10 09:00', 'ends_at' => '2027-03-13 09:00',
    ], $this->agent);
    app(SaveContractDriver::class)->handle($this->contract, [
        'first_name' => 'Amel', 'last_name' => 'Trabelsi', 'license_number' => '12/345678',
        'birth_date' => '1990-01-15', 'license_issued_on' => '2010-01-15', 'license_expires_on' => '2032-01-15', 'is_primary' => true,
    ], $this->agent);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('affiche les cartes d’un brouillon sans état des lieux', function (): void {
    $this->actingAs($this->agent)->get(ContractResource::getUrl('view', ['record' => $this->contract]))
        ->assertOk()
        ->assertSee('Amel Trabelsi (seul conducteur)')
        ->assertSee('À réaliser avant la remise des clés.')
        ->assertSeeInOrder(['Conditions et montants', 'Kilométrage', 'Location · 3 jours', 'Avenants', 'aucun', 'Total HT'])
        ->assertSee('Documents (D-10)')
        ->assertSee('Contrat de location '.$this->contract->number)
        ->assertSee(route('filament.admin.documents.terms'), false)
        ->assertSee('Créé au comptoir');
});

it('affiche l’état des lieux signé et le départ dans l’historique', function (): void {
    $image = imagecreatetruecolor(200, 80);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
    imageline($image, 5, 70, 190, 10, (int) imagecolorallocate($image, 0, 0, 0));
    ob_start();
    imagepng($image);
    $signature = 'data:image/png;base64,'.base64_encode((string) ob_get_clean());

    $record = app(RecordInspection::class);
    $inspection = $record->open($this->contract, InspectionType::Departure, $this->agent);
    $record->update($inspection, ['mileage' => 42100, 'fuel_eighths' => 8], $this->agent);
    $record->addDamage($inspection, ['zone' => 'hood', 'x' => '50', 'y' => '20', 'description' => 'Éclat capot', 'severity' => 'minor'], $this->agent);
    $record->sign($inspection, $signature, $this->agent);
    app(StartRental::class)->handle($this->contract, $this->agent);

    $this->actingAs($this->agent)->get(ContractResource::getUrl('view', ['record' => $this->contract]))
        ->assertOk()
        ->assertSeeInOrder(['Kilométrage', Format::km(42100), 'Carburant', 'Plein', 'Dommages', '1'])
        ->assertSee('signé par le client et l’agent le 10/03/2027')
        ->assertSee(route('filament.admin.documents.inspection', ['inspection' => $inspection->id]), false)
        ->assertSeeInOrder(['Contrat signé · départ', 'Créé au comptoir']);
});
