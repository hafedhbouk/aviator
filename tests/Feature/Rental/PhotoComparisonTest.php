<?php

use App\Domain\Rental\Actions\OpenContract;
use App\Domain\Rental\Actions\RecordInspection;
use App\Domain\Rental\Actions\SaveContractDriver;
use App\Domain\Rental\Actions\StartRental;
use App\Domain\Rental\Exceptions\ContractException;
use App\Domain\Rental\PhotoComparison;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Domain\Setup\Actions\UpdateSettings;
use App\Enums\InspectionType;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Contracts\Pages\InspectContract;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\InspectionPhoto;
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
 * Avenant « Évolutions du parc », lot E4 (D141, Q132) : angle de chaque photo d'état des lieux,
 * choisi à la prise de vue dans la liste réglée, et comparaison du départ et du retour côte à
 * côte par angle ; les photos sans angle restent visibles, « non classées ».
 */

beforeEach(function () {
    customersFoundByAllUsers();
    CarbonImmutable::setTestNow('2027-03-10 09:00');
    Storage::fake(PrivateFiles::DISK);
    Storage::fake('local');

    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $sousse->id]);

    $category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine']);
    $season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $admin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $category->id, 'season_id' => $season->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '100,000']],
    ], $admin);
    $vehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $category->id, 'mileage' => 42000])->refresh();
    foreach (['insurance', 'technical_inspection'] as $type) {
        VehicleDocument::query()->create(['vehicle_id' => $vehicle->id, 'type' => $type, 'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31']);
    }
    $customer = Customer::factory()->create(['origin_agency_id' => $this->sfax->id]);
    app(SequenceAllocator::class)->prepare(OpenContract::sequence());

    $this->record = app(RecordInspection::class);
    $this->contract = app(OpenContract::class)->atCounter([
        'customer_id' => $customer->id, 'agency_id' => $this->sfax->id, 'vehicle_id' => $vehicle->id,
        'starts_at' => '2027-03-10 09:00', 'ends_at' => '2027-03-13 09:00',
    ], $this->agent);
    app(SaveContractDriver::class)->handle($this->contract, [
        'first_name' => 'Amel', 'last_name' => 'Trabelsi', 'license_number' => '12/345678',
        'birth_date' => '1990-01-15', 'license_issued_on' => '2010-01-15', 'license_expires_on' => '2032-01-15', 'is_primary' => true,
    ], $this->agent);
    $this->departure = $this->record->open($this->contract, InspectionType::Departure, $this->agent);
    $this->record->update($this->departure, ['mileage' => 42100, 'fuel_eighths' => 8], $this->agent);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function cmpJpeg(): string
{
    $image = imagecreatetruecolor(400, 300);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 30, 120, 130));
    ob_start();
    imagejpeg($image);

    return (string) ob_get_clean();
}

function cmpUpload(): string
{
    $path = PrivateFiles::UPLOAD_DIRECTORY.'/'.uniqid('photo', true).'.jpg';
    Storage::disk(PrivateFiles::DISK)->put($path, cmpJpeg());

    return $path;
}

function cmpSignature(): string
{
    $image = imagecreatetruecolor(200, 80);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
    imageline($image, 5, 70, 190, 10, (int) imagecolorallocate($image, 0, 0, 0));
    ob_start();
    imagepng($image);

    return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
}

it('range une photo sous un angle de la liste, ou sans angle', function () {
    $front = $this->record->addPhoto($this->departure, cmpUpload(), $this->agent, 'Avant');
    $loose = $this->record->addPhoto($this->departure, cmpUpload(), $this->agent);

    expect($front->angle)->toBe('Avant')->and($loose->angle)->toBeNull()
        ->and(fn () => $this->record->addPhoto($this->departure, cmpUpload(), $this->agent, 'Toit ouvrant'))
        ->toThrow(InvalidArgumentException::class, 'Angle inconnu');

    $this->record->setPhotoAngle($loose, 'Intérieur', $this->agent);
    expect($loose->fresh()->angle)->toBe('Intérieur');

    $this->record->setPhotoAngle($loose->fresh(), null, $this->agent);
    expect($loose->fresh()->angle)->toBeNull();
});

it('compare le départ et le retour angle par angle, non classées en dernier', function () {
    $this->record->addPhoto($this->departure, cmpUpload(), $this->agent, 'Avant');
    $this->record->addPhoto($this->departure, cmpUpload(), $this->agent, 'Intérieur');
    $this->record->addPhoto($this->departure, cmpUpload(), $this->agent, 'Arrière');
    $this->record->sign($this->departure, cmpSignature(), $this->agent);
    $contract = app(StartRental::class)->handle($this->contract, $this->agent);

    // Photo validée au départ : son angle ne change plus.
    expect(fn () => $this->record->setPhotoAngle(InspectionPhoto::query()->firstOrFail(), null, $this->agent))->toThrow(ContractException::class);

    CarbonImmutable::setTestNow('2027-03-13 09:00');
    $return = $this->record->open($contract->fresh(), InspectionType::Return, $this->agent);
    $this->record->addPhoto($return, cmpUpload(), $this->agent, 'Avant');
    $this->record->addPhoto($return, cmpUpload(), $this->agent);

    // « Arrière » retiré de la liste après coup : ses photos restent, après les angles réglés.
    app(UpdateSettings::class)->handle(app(FleetSettings::class), ['photo_angles' => ['Avant', 'Côté gauche', 'Intérieur']], $this->superAdmin);

    $rows = array_map(fn (array $row): array => [$row['angle'], count($row['departure']), count($row['return'])], app(PhotoComparison::class)->for($contract));

    expect($rows)->toBe([
        ['Avant', 1, 1],
        ['Intérieur', 1, 0],
        ['Arrière', 1, 0],
        [PhotoComparison::UNCLASSIFIED, 0, 1],
    ]);
});

it('affiche la comparaison aux seuls utilisateurs qui voient le contrat', function () {
    $this->record->addPhoto($this->departure, cmpUpload(), $this->agent, 'Avant');

    $this->actingAs($this->agent)->get(ContractResource::getUrl('view', ['record' => $this->contract]))->assertOk()
        ->assertSee(ContractResource::getUrl('photos', ['record' => $this->contract]), false);

    $this->actingAs($this->agent)->get(ContractResource::getUrl('photos', ['record' => $this->contract]))->assertOk()
        ->assertSee('Photos départ / retour')
        ->assertSee('Avant')
        ->assertSee('Pas de photo');

    $this->actingAs($this->agentSousse)->get(ContractResource::getUrl('photos', ['record' => $this->contract]))->assertNotFound();
});

it('choisit l’angle sur la tablette et reclasse une photo prise', function () {
    // L'envoi réel d'une photo passe par le navigateur : Livewire simule un fichier vide
    // (voir InspectionScreensTest). L'enregistrement avec angle est couvert plus haut.
    $photo = $this->record->addPhoto($this->departure, cmpUpload(), $this->agent);
    $this->actingAs($this->agent);

    Livewire::test(InspectContract::class, ['record' => $this->contract->getRouteKey(), 'type' => 'departure'])
        ->assertSee('Angle de la photo')
        ->call('choosePhotoAngle', 'Côté droit')->assertSet('photoAngle', 'Côté droit')
        ->call('choosePhotoAngle', 'Côté droit')->assertSet('photoAngle', null)
        ->call('setPhotoAngle', $photo->id, 'Compteur');

    expect($photo->fresh()->angle)->toBe('Compteur');
});
