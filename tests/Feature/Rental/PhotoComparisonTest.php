<?php

use App\Domain\Rental\Actions\OpenContract;
use App\Domain\Rental\Actions\RecordInspection;
use App\Domain\Rental\Actions\SaveContractDriver;
use App\Domain\Rental\Actions\StartRental;
use App\Domain\Rental\Documents\ContractDocuments;
use App\Domain\Rental\Exceptions\ContractException;
use App\Domain\Rental\InspectionDelta;
use App\Domain\Rental\PhotoComparison;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Domain\Setup\Actions\UpdateSettings;
use App\Enums\InspectionType;
use App\Filament\Pages\CameraTrialPage;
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
use App\Support\Ui\Format;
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

it('ouvre la page d’essai du calque avec la photo du départ de l’angle choisi, sans rien enregistrer', function () {
    // Lot C2a du complément (D150) : essai sur tablette avant de remplacer l'appareil photo du système.
    $front = $this->record->addPhoto($this->departure, cmpUpload(), $this->agent, 'Avant');
    $back = $this->record->addPhoto($this->departure, cmpUpload(), $this->agent, 'Arrière');
    $vehicle = $this->contract->vehicle;
    $photos = InspectionPhoto::query()->count();
    $this->actingAs($this->agent);

    $this->get(CameraTrialPage::getUrl())->assertOk()
        ->assertSee('Essai sans enregistrement')
        ->assertSee($vehicle->label());

    Livewire::test(CameraTrialPage::class)
        ->set('vehicleId', $vehicle->id)
        ->assertSet('angle', 'Avant')
        ->assertSee(route('filament.admin.private-files.inspection-photo', ['photo' => $front->id]), false)
        ->assertSee('Ouvrir le viseur avec calque')
        ->assertSee('Repli : photo du départ au-dessus du bouton')
        ->set('angle', 'Arrière')
        ->assertSee(route('filament.admin.private-files.inspection-photo', ['photo' => $back->id]), false);

    expect(InspectionPhoto::query()->count())->toBe($photos);
});

it('ne montre à l’essai que les véhicules et les photos de la portée', function () {
    $this->record->addPhoto($this->departure, cmpUpload(), $this->agent, 'Avant');
    $vehicle = $this->contract->vehicle;
    $this->actingAs($this->agentSousse);

    $this->get(CameraTrialPage::getUrl())->assertOk()
        ->assertDontSee($vehicle->label())
        ->assertSee('Aucun véhicule avec des photos de départ');

    // Véhicule d'une autre agence forcé dans la requête : ni contrat, ni photo.
    Livewire::test(CameraTrialPage::class)
        ->set('vehicleId', $vehicle->id)
        ->assertSet('angle', null)
        ->assertDontSee('Ouvrir le viseur avec calque');
});

it('compare kilométrage, carburant et dommages du départ et du retour', function () {
    // Lot C2c du complément (D150) : bandeau de l'écran de comparaison.
    $this->record->addDamage($this->departure, ['zone' => 'hood', 'x' => '50', 'y' => '20', 'description' => 'Éclat capot', 'severity' => 'minor'], $this->agent);
    $this->record->sign($this->departure, cmpSignature(), $this->agent);
    $contract = app(StartRental::class)->handle($this->contract, $this->agent);

    // Retour pas encore commencé : départ seul, sans écart.
    expect(app(InspectionDelta::class)->for($contract))->toBe([
        'mileage' => ['departure' => 42100, 'return' => null, 'difference' => null],
        'fuel' => ['departure' => 8, 'return' => null, 'difference' => null],
        'damages' => ['departure' => 1, 'return' => null, 'new' => null],
    ]);

    CarbonImmutable::setTestNow('2027-03-13 09:00');
    $return = $this->record->open($contract->fresh(), InspectionType::Return, $this->agent);
    $this->record->update($return, ['mileage' => 42650, 'fuel_eighths' => 6], $this->agent);
    $this->record->addDamage($return, ['zone' => 'front_left', 'x' => '10', 'y' => '30', 'description' => 'Portière enfoncée', 'severity' => 'major'], $this->agent);

    // Le dommage du départ est repris au retour, non nouveau.
    expect(app(InspectionDelta::class)->for($contract))->toBe([
        'mileage' => ['departure' => 42100, 'return' => 42650, 'difference' => 550],
        'fuel' => ['departure' => 8, 'return' => 6, 'difference' => -2],
        'damages' => ['departure' => 1, 'return' => 2, 'new' => 1],
    ]);

    $this->actingAs($this->agent)->get(ContractResource::getUrl('photos', ['record' => $contract]))->assertOk()
        ->assertSee(Format::km(42100).' → '.Format::km(42650))
        ->assertSee('+'.Format::km(550).' parcourus')
        ->assertSee('Plein → 3/4')
        ->assertSee('−2/8')
        ->assertSee('1 → 2')
        ->assertSee('1 nouveau dommage');
});

it('propose la vue superposée seulement pour un angle photographié au départ et au retour', function () {
    // Lot C2b du complément (D150) : curseur départ à gauche, retour à droite.
    $front = $this->record->addPhoto($this->departure, cmpUpload(), $this->agent, 'Avant');
    $this->record->addPhoto($this->departure, cmpUpload(), $this->agent, 'Intérieur');
    $this->record->sign($this->departure, cmpSignature(), $this->agent);
    $contract = app(StartRental::class)->handle($this->contract, $this->agent);
    CarbonImmutable::setTestNow('2027-03-13 09:00');
    $return = $this->record->open($contract->fresh(), InspectionType::Return, $this->agent);
    $back = $this->record->addPhoto($return, cmpUpload(), $this->agent, 'Avant');

    $this->actingAs($this->agent)->get(ContractResource::getUrl('photos', ['record' => $contract]))->assertOk()
        ->assertSee('Superposées')
        ->assertSee('Curseur départ / retour · Avant')
        ->assertDontSee('Curseur départ / retour · Intérieur')
        ->assertSee(route('filament.admin.private-files.inspection-photo', ['photo' => $front->id]), false)
        ->assertSee(route('filament.admin.private-files.inspection-photo', ['photo' => $back->id]), false);
});

it('imprime le dossier photo avec toutes les photos par angle et les signatures, dans la portée', function () {
    // Lot C2d du complément (D150, Q147) : toutes les photos, signatures des états des lieux.
    foreach (range(1, 7) as $i) {
        $this->record->addPhoto($this->departure, cmpUpload(), $this->agent, 'Avant');
    }
    $this->record->sign($this->departure, cmpSignature(), $this->agent);
    $contract = app(StartRental::class)->handle($this->contract, $this->agent);
    CarbonImmutable::setTestNow('2027-03-13 09:00');
    $return = $this->record->open($contract->fresh(), InspectionType::Return, $this->agent);
    $this->record->update($return, ['mileage' => 42650, 'fuel_eighths' => 6], $this->agent);
    $this->record->addPhoto($return, cmpUpload(), $this->agent, 'Intérieur');
    $this->record->markCustomerAbsent($return, 'Clés déposées dans la boîte', $this->agent);

    $documents = app(ContractDocuments::class);
    $html = view('pdf.photo-file', $documents->viewData([
        'contract' => $contract->fresh(),
        'rows' => app(PhotoComparison::class)->for($contract),
        'delta' => app(InspectionDelta::class)->for($contract),
        'inspections' => ['departure' => $documents->inspection($contract, InspectionType::Departure), 'return' => $documents->inspection($contract, InspectionType::Return)],
    ]))->render();

    // Sept photos au départ (au-delà des six de l'état des lieux) et une au retour.
    expect(substr_count($html, 'data:image/jpeg;base64,'))->toBe(8)
        ->and($html)->toContain('Dossier photo')
        ->toContain('Avant')->toContain('Intérieur')
        ->toContain('42 100 km')->toContain('42 650 km')
        ->toContain('data:image/png;base64,')
        ->toContain('Client absent : Clés déposées dans la boîte')
        ->and(str_starts_with($documents->photoFilePdf($contract->fresh()), '%PDF-'))->toBeTrue();

    $url = route('filament.admin.documents.photo-file', ['contract' => $contract->id]);
    $this->actingAs($this->agentSousse)->get($url)->assertNotFound();
    $this->actingAs($this->agent)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(ContractResource::getUrl('photos', ['record' => $contract]))->assertOk()
        ->assertSee('Dossier photo (PDF)')->assertSee($url, false);
});
