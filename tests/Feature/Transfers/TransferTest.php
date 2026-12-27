<?php

use App\Domain\Approvals\Actions\DecideApproval;
use App\Domain\Availability\AvailabilityQuery;
use App\Domain\Availability\BlockRegistry;
use App\Domain\Availability\Exceptions\VehicleUnavailable;
use App\Domain\Availability\Period;
use App\Domain\Availability\Planning\PlanningBlockType;
use App\Domain\Availability\Planning\PlanningQuery;
use App\Domain\Expenses\Actions\CancelExpense;
use App\Domain\Expenses\Actions\RecordExpense;
use App\Domain\Expenses\CostReport;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Fleet\DocumentStatusSync;
use App\Domain\Fleet\VehicleStatusService;
use App\Domain\Maintenance\Actions\DeclareIncident;
use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Notifications\MyNotifications;
use App\Domain\Statistics\MonthlyVehicleKpis;
use App\Domain\Transfers\Actions\CancelTransfer;
use App\Domain\Transfers\Actions\DepartTransfer;
use App\Domain\Transfers\Actions\ReceiveTransfer;
use App\Domain\Transfers\Actions\RecordTransferDamage;
use App\Domain\Transfers\Actions\RequestTransfer;
use App\Domain\Transfers\Actions\SignTransfer;
use App\Domain\Transfers\Exceptions\TransferException;
use App\Domain\Transfers\TransferCosts;
use App\Domain\Transfers\TransferDamages;
use App\Domain\Transfers\TransferMonthBoard;
use App\Domain\Transfers\TransferProgress;
use App\Domain\Transfers\TransferRouteDiagram;
use App\Domain\Transfers\TransferSignatures;
use App\Enums\ApprovalStatus;
use App\Enums\ApprovalType;
use App\Enums\ContractStatus;
use App\Enums\ExpenseNature;
use App\Enums\InspectionType;
use App\Enums\NotificationType;
use App\Enums\TransferStatus;
use App\Enums\VehicleStatus;
use App\Filament\Pages\Planning;
use App\Filament\Planning\PlanningCalendar;
use App\Filament\Resources\ApprovalRequests\ApprovalRequestResource;
use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Filament\Resources\Incidents\Pages\CreateIncident;
use App\Filament\Resources\Transfers\Pages\CreateTransfer;
use App\Filament\Resources\Transfers\Pages\ListTransfers;
use App\Filament\Resources\Transfers\Pages\ViewTransfer;
use App\Filament\Resources\Transfers\TransferResource;
use App\Models\Agency;
use App\Models\ApprovalRequest;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Incident;
use App\Models\Inspection;
use App\Models\InspectionDamage;
use App\Models\Transfer;
use App\Models\TransferDamage;
use App\Models\TransferPhoto;
use App\Models\TransferSignature;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Notifications\TransferDamageNotification;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use App\Support\Sequences\SequenceAllocator;
use App\Support\Ui\Format;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Fixtures\Models\AgencyDocument;

uses(RefreshDatabase::class);

/*
 * Avenant « Évolutions du parc », lot E7 : transfert entre agences (Q3, Q138). Demande par
 * l'agence qui a besoin du véhicule, accord du super admin (approbations), départ par
 * l'agence qui le détient (kilométrage, carburant, photos, convoyeur), véhicule « Transfert »
 * au planning pendant le trajet, réception par l'agence demandeuse (changement d'agence,
 * écart de kilométrage signalé au-delà de la tolérance, 50 km).
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-05-03 09:00');
    Storage::fake(PrivateFiles::DISK);

    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->tunis = Agency::factory()->create(['code' => 'TUN', 'name' => 'Tunis']);
    $this->agentSfax = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);
    $this->agentTunis = userWithProfile(Role::AgencyUser, ['agency_id' => $this->tunis->id]);

    $this->category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine']);
    $this->vehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $this->category->id, 'mileage' => 42000])->refresh();
    transferDocuments($this->vehicle, insurance: '2027-12-31', inspection: '2027-12-31');

    app(SequenceAllocator::class)->prepare(RequestTransfer::sequence());
});

afterEach(fn () => CarbonImmutable::setTestNow());

function transferDocuments(Vehicle $vehicle, string $insurance, string $inspection): void
{
    foreach (['insurance' => $insurance, 'technical_inspection' => $inspection] as $type => $until) {
        VehicleDocument::query()->create(['vehicle_id' => $vehicle->id, 'type' => $type, 'valid_from' => '2026-01-01', 'valid_until' => $until]);
    }
}

/** Demande de Sousse pour le véhicule de Sfax. */
function requestTransfer(array $overrides = []): Transfer
{
    return app(RequestTransfer::class)->handle(array_merge([
        'vehicle_id' => test()->vehicle->id, 'to_agency_id' => test()->sousse->id,
        'needed_on' => '2027-05-05', 'distance_km' => 130, 'reason' => 'Trois réservations citadines à servir',
    ], $overrides), test()->agentSousse);
}

function approvedTransfer(): Transfer
{
    $transfer = requestTransfer();
    app(DecideApproval::class)->approve($transfer->approvalRequest, test()->superAdmin, 'Accordé');

    return $transfer->fresh();
}

function departedTransfer(array $overrides = []): Transfer
{
    return app(DepartTransfer::class)->handle(approvedTransfer(), array_merge([
        'mileage' => 42010, 'fuel_eighths' => 6, 'driver_kind' => 'employee', 'driver_name' => 'Karim Trabelsi',
        'planned_arrival_at' => '2027-05-03 14:00', 'photos' => [transferPhotoUpload()],
    ], $overrides), test()->agentSfax);
}

/** Signature PNG d'essai, comme celle du champ de signature (C5c). */
function transferSignatureDataUrl(): string
{
    $image = imagecreatetruecolor(300, 120);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
    imageline($image, 10, 100, 290, 20, (int) imagecolorallocate($image, 17, 24, 39));
    ob_start();
    imagepng($image);

    return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
}

/** Les quatre cases de signature remplies par le siège (C5c), pour réceptionner le transfert. */
function transferSigned(Transfer $transfer): void
{
    foreach (TransferSignatures::slots($transfer) as $slot) {
        [$stage, $role] = explode('.', $slot);
        app(SignTransfer::class)->sign($transfer, $stage, $role, transferSignatureDataUrl(), test()->admin);
    }
}

function transferPhotoUpload(): string
{
    $image = imagecreatetruecolor(320, 240);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 30, 90, 160));
    ob_start();
    imagejpeg($image);
    $path = PrivateFiles::UPLOAD_DIRECTORY.'/'.uniqid('photo', true).'.jpg';
    Storage::disk(PrivateFiles::DISK)->put($path, (string) ob_get_clean());

    return $path;
}

it('enregistre la demande de l\'agence qui a besoin du véhicule et l\'envoie au super admin', function () {
    $transfer = requestTransfer();

    expect($transfer->number)->toBe('TR-2027-00001')
        ->and($transfer->status)->toBe(TransferStatus::Requested)
        ->and($transfer->from_agency_id)->toBe($this->sfax->id)
        ->and($transfer->to_agency_id)->toBe($this->sousse->id);

    $approval = ApprovalRequest::query()->withoutGlobalScopes()->sole();
    expect($approval->type)->toBe(ApprovalType::Transfer)
        ->and($approval->status)->toBe(ApprovalStatus::Pending)
        ->and($approval->agency_id)->toBe($this->sousse->id)
        ->and($approval->payload['from_agency'])->toBe('Sfax')
        ->and($approval->payload['to_agency'])->toBe('Sousse')
        ->and($transfer->approval_request_id)->toBe($approval->id);

    // Fiche de l'approbation : le transfert demandé, sans la section « Client » (sans objet).
    $this->actingAs($this->superAdmin)->get(ApprovalRequestResource::getUrl('view', ['record' => $approval]))
        ->assertOk()->assertSee('Transfert demandé')->assertSee('130 km')->assertDontSee('Locations dans le réseau');
});

it('refuse la demande pour son agence, pour une autre agence, un véhicule cédé ou déjà en transfert', function () {
    expect(fn () => requestTransfer(['to_agency_id' => $this->sfax->id]))->toThrow(TransferException::class);
    expect(fn () => app(RequestTransfer::class)->handle([
        'vehicle_id' => $this->vehicle->id, 'to_agency_id' => $this->tunis->id,
        'needed_on' => '2027-05-05', 'distance_km' => 270, 'reason' => 'Pas mon agence',
    ], $this->agentSousse))->toThrow(TransferException::class);

    requestTransfer();
    expect(fn () => app(RequestTransfer::class)->handle([
        'vehicle_id' => $this->vehicle->id, 'to_agency_id' => $this->tunis->id,
        'needed_on' => '2027-05-05', 'distance_km' => 270, 'reason' => 'Besoin à Tunis aussi',
    ], $this->agentTunis))->toThrow(TransferException::class, 'TR-2027-00001');

    $retired = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $this->category->id]);
    $retired->forceFill(['status' => VehicleStatus::Retired])->saveQuietly();
    expect(fn () => requestTransfer(['vehicle_id' => $retired->id]))->toThrow(TransferException::class);
    expect(Transfer::query()->count())->toBe(1);
});

it('applique la décision du super admin : accord ou refus', function () {
    $transfer = approvedTransfer();
    expect($transfer->status)->toBe(TransferStatus::Approved);

    $other = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $this->category->id]);
    $refused = requestTransfer(['vehicle_id' => $other->id]);
    app(DecideApproval::class)->reject($refused->approvalRequest, $this->superAdmin, 'Sfax en a besoin');
    expect($refused->fresh()->status)->toBe(TransferStatus::Refused);

    // Refusé : le véhicule peut de nouveau être demandé.
    expect(requestTransfer(['vehicle_id' => $other->id])->status)->toBe(TransferStatus::Requested);
});

it('ne laisse partir qu\'un transfert accordé, par l\'agence qui détient le véhicule', function () {
    $requested = requestTransfer();
    $data = ['mileage' => 42010, 'fuel_eighths' => 6, 'driver_kind' => 'contractor', 'driver_name' => 'Convoyage Sud', 'planned_arrival_at' => '2027-05-03 14:00'];

    expect(fn () => app(DepartTransfer::class)->handle($requested, $data, $this->agentSfax))->toThrow(TransferException::class);

    app(DecideApproval::class)->approve($requested->approvalRequest, $this->superAdmin, 'Accordé');
    expect(fn () => app(DepartTransfer::class)->handle($requested->fresh(), $data, $this->agentSousse))->toThrow(TransferException::class)
        ->and(fn () => app(DepartTransfer::class)->handle($requested->fresh(), [...$data, 'planned_arrival_at' => '2027-05-03 08:00'], $this->agentSfax))
        ->toThrow(TransferException::class);
    expect($requested->fresh()->status)->toBe(TransferStatus::Approved);
});

it('retire le véhicule du planning pendant le trajet et relève son kilométrage', function () {
    $transfer = departedTransfer();

    expect($transfer->status)->toBe(TransferStatus::InTransit)
        ->and($transfer->departure_mileage)->toBe(42010)
        ->and($this->vehicle->fresh()->mileage)->toBe(42010)
        ->and($transfer->photos()->where('stage', TransferPhoto::DEPARTURE)->count())->toBe(1);

    $during = Period::between('2027-05-03 10:00', '2027-05-03 12:00');
    expect(app(AvailabilityQuery::class)->vehicles($this->sfax->id, null, $during))->toBe([]);

    $blocks = app(PlanningQuery::class)->blocks([$this->vehicle->id], CarbonImmutable::parse('2027-05-03'), CarbonImmutable::parse('2027-05-04'));
    expect($blocks)->toHaveCount(1)
        ->and($blocks[0]->type)->toBe(PlanningBlockType::Transfer);
});

it('refuse le départ quand une occupation chevauche le trajet', function () {
    $transfer = approvedTransfer();
    $source = AgencyDocument::query()->create(['agency_id' => $this->sfax->id, 'title' => 'Source']);
    app(BlockRegistry::class)->occupy($this->vehicle->id, Period::between('2027-05-03 12:00', '2027-05-04 10:00'), $source, $this->sfax->id, 0);

    expect(fn () => app(DepartTransfer::class)->handle($transfer, [
        'mileage' => 42010, 'fuel_eighths' => 6, 'driver_kind' => 'employee', 'driver_name' => 'Karim Trabelsi',
        'planned_arrival_at' => '2027-05-03 14:00',
    ], $this->agentSfax))->toThrow(VehicleUnavailable::class);

    expect($transfer->fresh()->status)->toBe(TransferStatus::Approved)
        ->and($this->vehicle->fresh()->mileage)->toBe(42000);
});

it('change le véhicule d\'agence à la réception et calcule l\'écart de kilométrage', function () {
    $transfer = departedTransfer();
    CarbonImmutable::setTestNow('2027-05-03 13:30');
    transferSigned($transfer);

    expect(fn () => app(ReceiveTransfer::class)->handle($transfer, ['mileage' => 42200, 'fuel_eighths' => 4], $this->agentSfax))
        ->toThrow(TransferException::class)
        ->and(fn () => app(ReceiveTransfer::class)->handle($transfer, ['mileage' => 42000, 'fuel_eighths' => 4], $this->agentSousse))
        ->toThrow(TransferException::class);

    $received = app(ReceiveTransfer::class)->handle($transfer, ['mileage' => 42200, 'fuel_eighths' => 4, 'photos' => [transferPhotoUpload()]], $this->agentSousse);

    expect($received->status)->toBe(TransferStatus::Received)
        ->and($received->mileage_gap_km)->toBe(60) // 190 km parcourus pour 130 prévus
        ->and($this->vehicle->fresh()->current_agency_id)->toBe($this->sousse->id)
        ->and($this->vehicle->fresh()->mileage)->toBe(42200)
        ->and(app(AvailabilityQuery::class)->vehicles($this->sousse->id, null, Period::between('2027-05-03 15:00', '2027-05-04 10:00')))->toHaveCount(1);

    Livewire::actingAs($this->agentSousse)->test(ViewTransfer::class, ['record' => $received->getRouteKey()])
        ->assertSee('60 km')->assertSee('Karim Trabelsi');
});

it('annule une demande et sa demande d\'approbation en attente', function () {
    $transfer = requestTransfer();

    expect(fn () => app(CancelTransfer::class)->handle($transfer, 'Plus besoin', $this->agentSfax))->toThrow(TransferException::class);

    app(CancelTransfer::class)->handle($transfer, 'Plus besoin finalement', $this->agentSousse);

    expect($transfer->fresh()->status)->toBe(TransferStatus::Cancelled)
        ->and(ApprovalRequest::query()->withoutGlobalScopes()->sole()->status)->not->toBe(ApprovalStatus::Pending);
});

it('demande un transfert depuis l\'écran, puis le suit de bout en bout', function () {
    Livewire::actingAs($this->agentSousse)->test(CreateTransfer::class)
        ->fillForm(['to_agency_id' => $this->sousse->id, 'needed_on' => '2027-05-05', 'vehicle_id' => $this->vehicle->id, 'distance_km' => 130, 'reason' => 'Trois réservations à servir'])
        ->call('create')
        ->assertHasNoFormErrors();

    $transfer = Transfer::query()->sole();
    app(DecideApproval::class)->approve($transfer->approvalRequest, $this->superAdmin, 'Accordé');

    Livewire::actingAs($this->agentSfax)->test(ViewTransfer::class, ['record' => $transfer->getRouteKey()])
        ->callAction('depart', ['mileage' => 42010, 'fuel_eighths' => 6, 'driver_kind' => 'contractor', 'driver_name' => 'Convoyage Sud', 'planned_arrival_at' => '2027-05-03 15:00'])
        ->assertHasNoActionErrors();
    expect($transfer->fresh()->status)->toBe(TransferStatus::InTransit);
    transferSigned($transfer->fresh());

    Livewire::actingAs($this->agentSousse)->test(ViewTransfer::class, ['record' => $transfer->getRouteKey()])
        ->callAction('receive', ['mileage' => 42150, 'fuel_eighths' => 5])
        ->assertHasNoActionErrors();
    expect($transfer->fresh()->status)->toBe(TransferStatus::Received)
        ->and($transfer->fresh()->mileage_gap_km)->toBe(10);

    Livewire::actingAs($this->agentSousse)->test(ListTransfers::class)->assertCanSeeTableRecords([$transfer]);
});

it('réserve la fiche et les photos aux deux agences concernées', function () {
    $transfer = departedTransfer();
    $photo = $transfer->photos()->sole();
    $file = route('filament.admin.private-files.transfer-photo', ['photo' => $photo->id]);

    foreach ([$this->agentSfax, $this->agentSousse, $this->admin, $this->superAdmin] as $user) {
        $this->actingAs($user)->get(TransferResource::getUrl('view', ['record' => $transfer]))->assertOk();
        $this->actingAs($user)->get($file)->assertOk();
    }

    $this->actingAs($this->agentTunis)->get(TransferResource::getUrl('view', ['record' => $transfer]))->assertNotFound();
    $this->actingAs($this->agentTunis)->get($file)->assertNotFound();
    Livewire::actingAs($this->agentTunis)->test(ListTransfers::class)->assertCanNotSeeTableRecords([$transfer]);
});

it('laisse partir un véhicule indisponible pour sa seule visite technique, avec l\'avertissement noté (Q143)', function () {
    $vehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $this->category->id, 'mileage' => 51000])->refresh();
    transferDocuments($vehicle, insurance: '2027-12-31', inspection: '2027-04-30');
    expect(app(DocumentStatusSync::class)->sync($vehicle->refresh()))->toBe(VehicleStatus::Unavailable);

    $transfer = requestTransfer(['vehicle_id' => $vehicle->id, 'reason' => 'Visite technique à passer à Sousse']);
    app(DecideApproval::class)->approve($transfer->approvalRequest, $this->superAdmin, 'Accordé');
    $departed = app(DepartTransfer::class)->handle($transfer->fresh(), [
        'mileage' => 51010, 'fuel_eighths' => 6, 'driver_kind' => 'employee', 'driver_name' => 'Karim Trabelsi',
        'planned_arrival_at' => '2027-05-03 14:00',
    ], $this->agentSfax);

    expect($departed->status)->toBe(TransferStatus::InTransit)
        ->and($departed->departure_document_warning)->toBe('Parti sans visite technique valide');

    Livewire::actingAs($this->agentSousse)->test(ViewTransfer::class, ['record' => $departed->getRouteKey()])
        ->assertSee('Parti sans visite technique valide');
});

it('refuse le départ sans assurance valide, ou d\'un véhicule indisponible pour une autre raison (Q143)', function () {
    $uninsured = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $this->category->id, 'mileage' => 51000])->refresh();
    transferDocuments($uninsured, insurance: '2027-04-30', inspection: '2027-12-31');
    app(DocumentStatusSync::class)->sync($uninsured->refresh());

    $broken = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $this->category->id, 'mileage' => 51000])->refresh();
    transferDocuments($broken, insurance: '2027-12-31', inspection: '2027-12-31');
    app(VehicleStatusService::class)->transition($broken, VehicleStatus::Unavailable, actor: $this->admin, reason: 'Pare-brise fissuré');

    foreach ([$uninsured, $broken] as $vehicle) {
        $transfer = requestTransfer(['vehicle_id' => $vehicle->id]);
        app(DecideApproval::class)->approve($transfer->approvalRequest, $this->superAdmin, 'Accordé');

        expect(fn () => app(DepartTransfer::class)->handle($transfer->fresh(), [
            'mileage' => 51010, 'fuel_eighths' => 6, 'driver_kind' => 'employee', 'driver_name' => 'Karim Trabelsi',
            'planned_arrival_at' => '2027-05-03 14:00',
        ], $this->agentSfax))->toThrow(TransferException::class, $vehicle->is($uninsured) ? 'assurance' : 'Indisponible');
        expect($transfer->fresh()->status)->toBe(TransferStatus::Approved);
    }
});

it('suit le transfert sur une frise datée jusqu\'à la réception, ou jusqu\'au refus ou à l\'annulation (lot C1)', function () {
    CarbonImmutable::setTestNow('2027-05-02 08:00');
    $transfer = requestTransfer();
    expect(progressRows(app(TransferProgress::class)->for($transfer->fresh())))->toBe([
        ['Demandé', 'done', '02/05 08:00', null],
        ['Accordé', 'current', null, null],
        ['Parti', 'todo', null, null],
        ['Réceptionné', 'todo', null, null],
    ]);

    CarbonImmutable::setTestNow('2027-05-02 17:00');
    app(DecideApproval::class)->approve($transfer->approvalRequest, $this->superAdmin, 'Accordé');
    CarbonImmutable::setTestNow('2027-05-03 09:00');
    $transfer = app(DepartTransfer::class)->handle($transfer->fresh(), [
        'mileage' => 42010, 'fuel_eighths' => 6, 'driver_kind' => 'employee', 'driver_name' => 'Karim Trabelsi',
        'planned_arrival_at' => '2027-05-03 14:00', 'photos' => [transferPhotoUpload()],
    ], $this->agentSfax);
    expect(array_slice(progressRows(app(TransferProgress::class)->for($transfer->fresh())), 1))->toBe([
        ['Accordé', 'done', '02/05 17:00', null],
        ['Parti', 'done', '03/05 09:00', null],
        ['Réceptionné', 'current', null, null],
    ]);

    CarbonImmutable::setTestNow('2027-05-03 13:30');
    transferSigned($transfer);
    $transfer = app(ReceiveTransfer::class)->handle($transfer, ['mileage' => 42200, 'fuel_eighths' => 4, 'photos' => [transferPhotoUpload()]], $this->agentSousse);
    expect(progressRows(app(TransferProgress::class)->for($transfer->fresh()))[3])->toBe(['Réceptionné', 'done', '03/05 13:30', null]);
    Livewire::actingAs($this->agentSousse)->test(ViewTransfer::class, ['record' => $transfer->getRouteKey()])
        ->assertSeeHtml('aria-label="Étapes du transfert"')->assertSee('02/05/2027')->assertSee('03/05/2027');

    // Refusé : la frise s'arrête à la demande et se termine par « Refusé ».
    $other = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $this->category->id]);
    $refused = requestTransfer(['vehicle_id' => $other->id]);
    CarbonImmutable::setTestNow('2027-05-04 10:00');
    app(DecideApproval::class)->reject($refused->approvalRequest, $this->superAdmin, 'Sfax en a besoin');
    expect(progressRows(app(TransferProgress::class)->for($refused->fresh())))->toBe([
        ['Demandé', 'done', '03/05 13:30', null],
        ['Refusé', 'end', '04/05 10:00', null],
    ]);

    // Annulé après l'accord : demande et accord, puis « Annulé ».
    $third = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $this->category->id]);
    $cancelled = requestTransfer(['vehicle_id' => $third->id]);
    app(DecideApproval::class)->approve($cancelled->approvalRequest, $this->superAdmin, 'Accordé');
    CarbonImmutable::setTestNow('2027-05-04 12:00');
    app(CancelTransfer::class)->handle($cancelled->fresh(), 'Réservations annulées', $this->agentSousse);
    expect(progressRows(app(TransferProgress::class)->for($cancelled->fresh())))->toBe([
        ['Demandé', 'done', '04/05 10:00', null],
        ['Accordé', 'done', '04/05 10:00', null],
        ['Annulé', 'end', '04/05 12:00', null],
    ]);
});

/*
 * Complément « Évolutions du parc », lot C5b (Q159) : schéma du trajet, sans fond de carte.
 * Places selon la ville (config aviator.transfers.route_diagram.cities), en pour cent entiers :
 * nord en haut (10), sud en bas (90), ouest à gauche (20), est à droite (80).
 */

it('place les agences du nord au sud selon leur ville et trace le trajet (C5b)', function () {
    $this->sfax->update(['city' => 'Sfax']);
    $this->sousse->update(['city' => 'Sousse']);
    $this->tunis->update(['city' => 'Tunis']);
    $djerba = Agency::factory()->create(['code' => 'DJE', 'name' => 'Djerba', 'city' => 'DJERBA ']);
    Agency::factory()->create(['code' => 'GAB', 'name' => 'Gabès', 'city' => 'Tunis', 'is_active' => false]);

    $diagram = app(TransferRouteDiagram::class)->for(requestTransfer());
    $places = collect($diagram['agencies'])->mapWithKeys(fn (array $agency): array => [$agency['name'] => [$agency['x'], $agency['y'], $agency['role'], $agency['placed']]])->all();

    expect($places)->toBe([
        'Djerba' => [80, 90, 'other', 'city'],
        'Sfax' => [71, 66, 'from', 'city'],
        'Sousse' => [60, 37, 'to', 'city'],
        'Tunis' => [20, 10, 'other', 'city'],
    ])
        ->and($diagram['route'])->toBe(['x1' => 71, 'y1' => 66, 'x2' => 60, 'y2' => 37])
        ->and($diagram['unplaced'])->toBeFalse();

    // L'agence d'arrivée désactivée depuis reste sur le schéma de son transfert.
    $this->sousse->update(['is_active' => false]);

    expect(collect(app(TransferRouteDiagram::class)->for(Transfer::query()->sole())['agencies'])->pluck('name')->all())
        ->toBe(['Djerba', 'Sfax', 'Sousse', 'Tunis']);
});

it('garde la place réglée par le super admin et met de côté une ville inconnue (C5b, Q159)', function () {
    $this->sfax->update(['city' => 'Sfax']);
    $this->sousse->update(['city' => 'Sousse']);
    $this->tunis->update(['city' => 'Tunis']);
    $this->tunis->forceFill(['diagram_x' => 50, 'diagram_y' => 5])->save();
    Agency::factory()->create(['code' => 'DJE', 'name' => 'Djerba', 'city' => 'Djerba']);
    Agency::factory()->create(['code' => 'KAI', 'name' => 'Kairouan', 'city' => 'Kairouan']);

    $diagram = app(TransferRouteDiagram::class)->for(requestTransfer());
    $places = collect($diagram['agencies'])->mapWithKeys(fn (array $agency): array => [$agency['name'] => [$agency['x'], $agency['y'], $agency['placed']]])->all();

    // Échelle refaite sur les seules agences placées selon leur ville : Sousse au nord, Djerba au sud.
    expect($places)->toBe([
        'Djerba' => [80, 90, 'city'],
        'Kairouan' => [5, 50, 'none'],
        'Sfax' => [54, 55, 'city'],
        'Sousse' => [20, 10, 'city'],
        'Tunis' => [50, 5, 'manual'],
    ])
        ->and($diagram['route'])->toBe(['x1' => 54, 'y1' => 55, 'x2' => 20, 'y2' => 10])
        ->and($diagram['unplaced'])->toBeTrue();

    Livewire::actingAs($this->agentSousse)->test(ViewTransfer::class, ['record' => Transfer::query()->sole()->getRouteKey()])
        ->assertSee('De Sfax vers Sousse · 130 km prévus')
        ->assertSee('le super admin règle sa place dans la fiche agence');
});

it('dessine le schéma du trajet sur la fiche du transfert (C5b)', function () {
    $this->sfax->update(['city' => 'Sfax']);
    $this->sousse->update(['city' => 'Sousse']);
    $this->tunis->update(['city' => 'Tunis']);
    $transfer = requestTransfer();

    Livewire::actingAs($this->agentSousse)->test(ViewTransfer::class, ['record' => $transfer->getRouteKey()])
        ->assertSee('Schéma du trajet')
        ->assertSee('De Sfax vers Sousse · 130 km prévus')
        ->assertSee('⇄ 130 km')
        ->assertSeeInOrder(['Sfax', '· départ'])
        ->assertSeeInOrder(['Sousse', '· arrivée'])
        ->assertSee('left: 80%; top: 90%', false)
        ->assertSee('x1="80" y1="90" x2="67" y2="48"', false)
        ->assertSee('left: 73%; top: 69%', false)
        ->assertDontSee('le super admin règle sa place');
});

/*
 * Complément « Évolutions du parc », lot C5e (Q146, Q155, Q156) : frais du trajet, dépenses
 * rattachées au transfert, saisies par le siège (expenses.manage) une fois le véhicule parti,
 * au nom de l'agence demandeuse. Taux de TVA des pièces : données d'essai, recopiées (D68).
 */

function transferCost(array $overrides = []): array
{
    return array_merge(['nature' => 'fuel', 'spent_on' => '2027-05-03', 'amount_excl_tax' => '80.000', 'tax_rate' => '0', 'charge_month' => '2027-05-03'], $overrides);
}

it('enregistre les frais du trajet au nom de l\'agence demandeuse, sur le véhicule du transfert (C5e)', function () {
    $transfer = departedTransfer();
    $record = app(RecordExpense::class);

    $fuel = $record->handle(transferCost(['vehicle_id' => 999, 'agency_id' => $this->sfax->id]), $this->admin, transfer: $transfer);
    $record->handle(transferCost(['nature' => 'toll', 'amount_excl_tax' => '3.500']), $this->admin, transfer: $transfer);
    $conveyance = $record->handle(transferCost(['nature' => 'conveyance', 'amount_excl_tax' => '150.000', 'tax_rate' => '19']), $this->superAdmin, transfer: $transfer);

    expect($fuel->transfer_id)->toBe($transfer->id)
        ->and($fuel->vehicle_id)->toBe($this->vehicle->id)
        ->and($fuel->agency_id)->toBe($this->sousse->id)
        ->and($fuel->charge_month->toDateString())->toBe('2027-05-01')
        ->and($conveyance->amount_incl_tax->toDecimalString())->toBe('178.500');

    app(CancelExpense::class)->handle($fuel, 'Ticket saisi deux fois par erreur', $this->admin);
    $costs = app(TransferCosts::class)->for($transfer->fresh());

    expect(array_map(fn (Expense $expense): string => $expense->nature->label(), $costs['expenses']))->toBe(['Carburant', 'Péage', 'Convoyage'])
        ->and($costs['total_excl_tax']->toDecimalString())->toBe('153.500')
        ->and($costs['total_incl_tax']->toDecimalString())->toBe('182.000');

    // Le véhicule reçu, les frais se saisissent encore.
    transferSigned($transfer);
    app(ReceiveTransfer::class)->handle($transfer->fresh(), ['mileage' => 42150, 'fuel_eighths' => 5, 'photos' => [transferPhotoUpload()]], $this->agentSousse);
    $record->handle(transferCost(['nature' => 'other', 'amount_excl_tax' => '12.000']), $this->admin, transfer: $transfer->fresh());

    expect(Expense::query()->where('transfer_id', $transfer->id)->count())->toBe(4);
});

it('refuse un frais avant le départ, hors des natures du trajet ou sans le droit des dépenses (C5e)', function () {
    $record = app(RecordExpense::class);
    $requested = requestTransfer();

    expect(fn () => $record->handle(transferCost(), $this->admin, transfer: $requested))
        ->toThrow(ExpenseException::class, 'n\'est pas parti');

    app(CancelTransfer::class)->handle($requested, 'Réservations servies autrement', $this->agentSousse);
    expect(fn () => $record->handle(transferCost(), $this->admin, transfer: $requested->fresh()))
        ->toThrow(ExpenseException::class, 'n\'est pas parti');

    $transfer = departedTransfer();

    expect(fn () => $record->handle(transferCost(['nature' => 'repair']), $this->admin, transfer: $transfer))
        ->toThrow(ExpenseException::class, 'carburant, péage, convoyage, autres')
        ->and(fn () => $record->handle(transferCost(), $this->agentSousse, transfer: $transfer))
        ->toThrow(ExpenseException::class, 'Action non autorisée')
        ->and(fn () => $record->handle(transferCost(), $this->agentSfax, transfer: $transfer))
        ->toThrow(ExpenseException::class, 'Action non autorisée');

    expect(Expense::query()->count())->toBe(0);
});

it('suit les paramètres isolés : agence de départ (Q156), sans péage ni convoyage (Q155) (C5e)', function () {
    config(['aviator.transfers.costs.charged_to' => 'departure', 'aviator.transfers.costs.toll_and_conveyance' => false]);
    $transfer = departedTransfer();
    $record = app(RecordExpense::class);

    expect($record->handle(transferCost(), $this->admin, transfer: $transfer)->agency_id)->toBe($this->sfax->id)
        ->and(TransferCosts::natures())->toBe([ExpenseNature::Fuel, ExpenseNature::Other])
        ->and(ExpenseNature::offered())->not->toContain(ExpenseNature::Toll)
        ->and(ExpenseNature::offered())->not->toContain(ExpenseNature::Conveyance);

    expect(fn () => $record->handle(transferCost(['nature' => 'toll']), $this->admin, transfer: $transfer))->toThrow(ValidationException::class)
        ->and(fn () => $record->handle(transferCost(['nature' => 'conveyance', 'vehicle_id' => $this->vehicle->id]), $this->admin))->toThrow(ValidationException::class);

    // Statistiques et rapport des coûts : péage et convoyage comptés avec les autres charges.
    expect(array_keys(MonthlyVehicleKpis::NATURE_COLUMNS))->toEqualCanonicalizing(array_map(fn (ExpenseNature $nature): string => $nature->value, ExpenseNature::cases()))
        ->and(MonthlyVehicleKpis::NATURE_COLUMNS['toll'])->toBe('charge_other')
        ->and(MonthlyVehicleKpis::NATURE_COLUMNS['conveyance'])->toBe('charge_other')
        ->and(CostReport::natureGroup(ExpenseNature::Toll))->toBe('other')
        ->and(CostReport::natureGroup(ExpenseNature::Conveyance))->toBe('other');
});

it('saisit et montre les frais sur la fiche du transfert, pour le siège seulement (C5e)', function () {
    $requested = requestTransfer();
    Livewire::actingAs($this->admin)->test(ViewTransfer::class, ['record' => $requested->getRouteKey()])
        ->assertActionHidden('recordCost')
        ->assertSee('Aucun frais enregistré pour ce transfert.');

    app(CancelTransfer::class)->handle($requested, 'Réservations servies autrement', $this->agentSousse);
    $transfer = departedTransfer();

    Livewire::actingAs($this->admin)->test(ViewTransfer::class, ['record' => $transfer->getRouteKey()])
        ->assertActionVisible('recordCost')
        ->callAction('recordCost', ['nature' => 'toll', 'spent_on' => '2027-05-03', 'amount_excl_tax' => '3,500', 'tax_rate' => '0', 'charge_month' => '2027-05-01', 'description' => 'Péage de Hergla'])
        ->assertHasNoActionErrors()
        ->assertSee('Frais du trajet')
        ->assertSee('Péage de Hergla')
        ->assertSee('Dépenses au nom de l’agence Sousse');

    $expense = Expense::query()->sole();

    expect($expense->transfer_id)->toBe($transfer->id)
        ->and($expense->agency_id)->toBe($this->sousse->id)
        ->and($expense->amount_excl_tax->toDecimalString())->toBe('3.500');

    foreach ([$this->agentSfax, $this->agentSousse] as $agent) {
        Livewire::actingAs($agent)->test(ViewTransfer::class, ['record' => $transfer->getRouteKey()])
            ->assertActionHidden('recordCost')
            ->assertDontSee('Frais du trajet')
            ->assertDontSee('Péage de Hergla');
    }

    Livewire::actingAs($this->admin)->test(ListExpenses::class)
        ->assertSee('Transfert '.$transfer->number);
});

/*
 * Complément « Évolutions du parc », lot C5f (Q157, Q158) : tableau du mois des transferts.
 * Mai 2027 : Sfax → Sousse reçu (140 km relevés pour 130 prévus) ; Tunis → Sfax en route
 * (400 km prévus). Avril 2027 : Sousse → Tunis, en route.
 */

function monthBoardTransfers(): array
{
    $first = departedTransfer();
    transferSigned($first);
    app(ReceiveTransfer::class)->handle($first, ['mileage' => 42150, 'fuel_eighths' => 5, 'photos' => [transferPhotoUpload()]], test()->agentSousse);

    $tunisVehicle = Vehicle::factory()->create(['agency_id' => test()->tunis->id, 'vehicle_category_id' => test()->category->id, 'mileage' => 30000])->refresh();
    transferDocuments($tunisVehicle, insurance: '2027-12-31', inspection: '2027-12-31');
    $second = app(RequestTransfer::class)->handle(['vehicle_id' => $tunisVehicle->id, 'to_agency_id' => test()->sfax->id, 'needed_on' => '2027-05-04', 'distance_km' => 400, 'reason' => 'Renfort pour Sfax'], test()->agentSfax);
    app(DecideApproval::class)->approve($second->approvalRequest, test()->superAdmin, 'Accordé');
    $second = app(DepartTransfer::class)->handle($second->fresh(), ['mileage' => 30000, 'fuel_eighths' => 8, 'driver_kind' => 'employee', 'driver_name' => 'Sami Ben Ali', 'planned_arrival_at' => '2027-05-03 18:00', 'photos' => [transferPhotoUpload()]], test()->agentTunis);

    $third = app(RequestTransfer::class)->handle(['vehicle_id' => test()->vehicle->id, 'to_agency_id' => test()->tunis->id, 'needed_on' => '2027-05-06', 'distance_km' => 150, 'reason' => 'Retour vers Tunis'], test()->agentTunis);
    app(DecideApproval::class)->approve($third->approvalRequest, test()->superAdmin, 'Accordé');
    $third = app(DepartTransfer::class)->handle($third->fresh(), ['mileage' => 42150, 'fuel_eighths' => 6, 'driver_kind' => 'employee', 'driver_name' => 'Karim Trabelsi', 'planned_arrival_at' => '2027-05-03 20:00', 'photos' => [transferPhotoUpload()]], test()->agentSousse);
    $third->forceFill(['departed_at' => '2027-04-28 10:00'])->save();

    app(RecordExpense::class)->handle(transferCost(['nature' => 'conveyance', 'amount_excl_tax' => '150.000']), test()->admin, transfer: $first->fresh());
    app(RecordExpense::class)->handle(transferCost(['amount_excl_tax' => '50.000']), test()->admin, transfer: $second);

    return [$first, $second, $third];
}

it('compte les transferts partis dans le mois, les kilomètres relevés et les frais, par agence (C5f)', function () {
    monthBoardTransfers();
    $board = app(TransferMonthBoard::class);
    $may = $board->for('2027-05', $this->admin);
    $rows = collect($may['agencies'])->mapWithKeys(fn (array $row): array => [$row['agency'] => [$row['departures'], $row['arrivals'], $row['kilometres'], $row['costs']?->toDecimalString()]])->all();

    expect([$may['total']['count'], $may['total']['in_transit'], $may['total']['kilometres'], $may['total']['planned'], $may['total']['costs']?->toDecimalString()])->toBe([2, 1, 540, 1, '200.000'])
        ->and($may['shows_costs'])->toBeTrue()
        ->and($rows)->toBe([
            'Sfax' => [1, 1, 540, '50.000'],
            'Sousse' => [0, 1, 140, '150.000'],
            'Tunis' => [1, 0, 400, '0.000'],
        ])
        ->and($board->months($this->admin))->toBe(['2027-05', '2027-04']);

    $april = $board->for('2027-04', $this->admin);
    expect([$april['total']['count'], $april['total']['in_transit'], $april['total']['kilometres']])->toBe([1, 1, 150]);

    // Distance prévue partout (Q157, paramètre isolé).
    config(['aviator.transfers.month_board.kilometres' => 'planned']);
    $planned = $board->for('2027-05', $this->admin);
    expect([$planned['total']['kilometres'], $planned['total']['planned']])->toBe([530, 0]);
});

it('limite l\'agent aux transferts de ses agences, sans les frais tant que D70 tient (C5f, Q158)', function () {
    monthBoardTransfers();
    $board = app(TransferMonthBoard::class);
    $sousse = $board->for('2027-05', $this->agentSousse);

    expect([$sousse['total']['count'], $sousse['total']['in_transit'], $sousse['total']['kilometres'], $sousse['total']['costs']])->toBe([1, 0, 140, null])
        ->and($sousse['shows_costs'])->toBeFalse()
        ->and(collect($sousse['agencies'])->map(fn (array $row): array => [$row['agency'], $row['departures'], $row['arrivals'], $row['costs']])->all())->toBe([['Sousse', 0, 1, null]])
        ->and($board->months($this->agentSousse))->toBe(['2027-05', '2027-04']);

    $tunis = $board->for('2027-05', $this->agentTunis);
    expect([$tunis['total']['count'], $tunis['total']['in_transit'], $tunis['total']['kilometres']])->toBe([1, 1, 400])
        ->and(array_column($tunis['agencies'], 'agency'))->toBe(['Tunis']);

    // Paramètre isolé : l'agent voit les frais à la charge de ses agences seulement.
    config(['aviator.transfers.month_board.agent_costs' => true]);
    $sfax = $board->for('2027-05', $this->agentSfax);

    expect($sfax['total']['costs']?->toDecimalString())->toBe('50.000')
        ->and(collect($sfax['agencies'])->map(fn (array $row): array => [$row['agency'], $row['costs']?->toDecimalString()])->all())->toBe([['Sfax', '50.000']]);
});

it('affiche le tableau du mois au-dessus de la liste des transferts (C5f)', function () {
    monthBoardTransfers();

    Livewire::actingAs($this->admin)->test(ListTransfers::class)
        ->assertSee('Transferts · mai 2027 · toutes agences')
        ->assertSee('540 km')
        ->assertSee('Frais du trajet (HT)')
        ->assertSee(Format::money('200.000'))
        ->assertSee('distance prévue pour le transfert encore en route')
        ->set('month', '2027-04')
        ->assertSee('Transferts · avril 2027 · toutes agences')
        ->assertSee('150 km')
        ->set('month', '2019-01')
        ->assertSee('Transferts · mai 2027 · toutes agences');

    Livewire::actingAs($this->agentSousse)->test(ListTransfers::class)
        ->assertSee('Transferts · mai 2027 · vos agences')
        ->assertSee('140 km')
        ->assertDontSee('Frais du trajet')
        ->assertDontSee('Frais à sa charge');
});

/*
 * Complément « Évolutions du parc », lot C5g (Q150) : sans token propre, le transfert garde les
 * couleurs du bloc « occupé », avec sa classe pour le glyphe ⇄ ; une autre agence n'en voit
 * qu'un bloc « Occupé » (Q38).
 */
it('marque le transfert au planning par le glyphe ⇄, sans couleur propre (C5g, Q150)', function () {
    departedTransfer();
    $events = function (mixed $user): array {
        test()->actingAs($user);

        return Livewire::test(PlanningCalendar::class)->instance()
            ->getEventsJs(['startStr' => '2027-05-03T00:00:00', 'endStr' => '2027-05-04T00:00:00', 'tzOffset' => 60]);
    };

    $seen = collect($events($this->agentSfax))->sole();
    $other = collect($events($this->agentTunis))->sole();

    expect($seen['title'])->toBe('Transfert')
        ->and($seen['classNames'])->toContain('av-plan-transfer')
        ->and($seen['classNames'])->not->toContain('av-plan-occupied')
        ->and($other['classNames'])->toContain('av-plan-occupied')
        ->and($other['classNames'])->not->toContain('av-plan-transfer')
        ->and(PlanningCalendar::STYLES['transfer'])->toBe(['⇄', 'av-plan-transfer', 'neutral-50']);

    $theme = (string) file_get_contents(resource_path('css/filament/admin/theme.css'));
    expect($theme)->toContain("&.av-plan-transfer .ec-event-title::before {\n        content: '⇄ ';")
        ->and($theme)->toContain(".av-plan-transfer {\n    @apply border border-line bg-neutral-50 text-neutral-700;");

    $this->actingAs($this->agentSfax)->get(Planning::getUrl())->assertOk()->assertSee('av-plan-transfer', false);
});

/*
 * Complément « Évolutions du parc », lot C5c (Q151, Q152) : signatures de l'agent et du
 * convoyeur, au départ (agence de départ) et à l'arrivée (agence d'arrivée), pendant le trajet ;
 * case vide : motif noté ; la réception attend les quatre cases.
 */

it('fait signer l\'agent et le convoyeur, au départ puis à l\'arrivée, et note un refus (C5c)', function () {
    $transfer = departedTransfer();
    $sign = app(SignTransfer::class);

    $agent = $sign->sign($transfer, 'departure', 'agent', transferSignatureDataUrl(), $this->agentSfax);
    $driver = $sign->sign($transfer, 'departure', 'driver', transferSignatureDataUrl(), $this->agentSfax, 'Karim T.');
    $refused = $sign->markMissing($transfer, 'arrival', 'driver', 'Le convoyeur est reparti avant la réception', $this->agentSousse);

    expect($agent->signer_name)->toBe($this->agentSfax->name)
        ->and($driver->signer_name)->toBe('Karim T.')
        ->and(Storage::disk(PrivateFiles::DISK)->exists((string) $driver->path))->toBeTrue()
        ->and($driver->sha256)->toHaveLength(64)
        ->and($refused->path)->toBeNull()
        ->and($refused->signer_name)->toBe('Karim Trabelsi')
        ->and(TransferSignatures::missing($transfer))->toBe(['agent à l’arrivée']);

    expect(fn () => app(ReceiveTransfer::class)->handle($transfer, ['mileage' => 42150, 'fuel_eighths' => 5], $this->agentSousse))
        ->toThrow(TransferException::class, 'agent à l’arrivée');

    // Une signature remplace le motif, et l'ancienne image est effacée quand on signe de nouveau.
    $signed = $sign->sign($transfer, 'arrival', 'driver', transferSignatureDataUrl(), $this->agentSousse);
    $old = (string) $driver->path;
    $again = $sign->sign($transfer, 'departure', 'driver', transferSignatureDataUrl(), $this->agentSfax);

    expect($signed->missing_reason)->toBeNull()
        ->and($again->signer_name)->toBe('Karim Trabelsi')
        ->and(Storage::disk(PrivateFiles::DISK)->exists($old))->toBeFalse();

    $sign->sign($transfer, 'arrival', 'agent', transferSignatureDataUrl(), $this->agentSousse);
    app(ReceiveTransfer::class)->handle($transfer, ['mileage' => 42150, 'fuel_eighths' => 5, 'photos' => [transferPhotoUpload()]], $this->agentSousse);

    expect($transfer->fresh()->status)->toBe(TransferStatus::Received)
        ->and(TransferSignature::query()->where('transfer_id', $transfer->id)->count())->toBe(4)
        // Reçu : plus aucune signature ne change.
        ->and(fn () => $sign->sign($transfer, 'arrival', 'agent', transferSignatureDataUrl(), $this->agentSousse))->toThrow(TransferException::class);
});

it('réserve chaque étape à son agence, pendant le trajet, et exige un motif ou une image lisible (C5c)', function () {
    $requested = requestTransfer();
    $sign = app(SignTransfer::class);

    expect(fn () => $sign->sign($requested, 'departure', 'agent', transferSignatureDataUrl(), $this->agentSfax))->toThrow(TransferException::class);

    app(CancelTransfer::class)->handle($requested, 'Réservations servies autrement', $this->agentSousse);
    $transfer = departedTransfer();

    expect(fn () => $sign->sign($transfer, 'departure', 'agent', transferSignatureDataUrl(), $this->agentSousse))->toThrow(TransferException::class, 'Action non autorisée')
        ->and(fn () => $sign->sign($transfer, 'arrival', 'agent', transferSignatureDataUrl(), $this->agentSfax))->toThrow(TransferException::class, 'Action non autorisée')
        ->and(fn () => $sign->markMissing($transfer, 'arrival', 'agent', 'Absent ce jour', $this->agentTunis))->toThrow(TransferException::class, 'Action non autorisée')
        ->and(fn () => $sign->sign($transfer, 'departure', 'witness', transferSignatureDataUrl(), $this->admin))->toThrow(TransferException::class)
        ->and(fn () => $sign->sign($transfer, 'departure', 'agent', 'data:image/jpeg;base64,AAAA', $this->agentSfax))->toThrow(TransferException::class, 'illisible')
        ->and(fn () => $sign->sign($transfer, 'departure', 'driver', transferSignatureDataUrl(), $this->agentSfax, '  '))->toThrow(TransferException::class, 'Nom du convoyeur')
        ->and(fn () => $sign->markMissing($transfer, 'departure', 'driver', 'non', $this->agentSfax))->toThrow(ValidationException::class);

    // Le siège peut signer les deux étapes.
    $sign->sign($transfer, 'departure', 'agent', transferSignatureDataUrl(), $this->admin);
    $sign->sign($transfer, 'arrival', 'agent', transferSignatureDataUrl(), $this->admin);

    expect(TransferSignature::query()->count())->toBe(2);
});

it('efface l\'image d\'une case signée puis passée « sans signature » (C5c)', function () {
    $transfer = departedTransfer();
    $sign = app(SignTransfer::class);

    $signed = $sign->sign($transfer, 'departure', 'driver', transferSignatureDataUrl(), $this->agentSfax);
    $image = (string) $signed->path;
    expect(Storage::disk(PrivateFiles::DISK)->exists($image))->toBeTrue();

    $sign->markMissing($transfer, 'departure', 'driver', 'Le convoyeur a refusé de signer', $this->agentSfax);
    $slot = TransferSignature::query()->where('transfer_id', $transfer->id)->where('stage', 'departure')->where('role', 'driver')->sole();

    expect($slot->path)->toBeNull()
        ->and($slot->sha256)->toBeNull()
        ->and($slot->missing_reason)->toBe('Le convoyeur a refusé de signer')
        ->and(Storage::disk(PrivateFiles::DISK)->exists($image))->toBeFalse();
});

it('journalise la signature, son remplacement et le motif noté (C5c)', function () {
    $transfer = departedTransfer();
    $sign = app(SignTransfer::class);
    $this->actingAs($this->agentSfax);

    $first = $sign->sign($transfer, 'departure', 'agent', transferSignatureDataUrl(), $this->agentSfax);
    $sign->sign($transfer, 'departure', 'agent', transferSignatureDataUrl(), $this->agentSfax);
    $sign->markMissing($transfer, 'departure', 'agent', 'Signature illisible, agent absent', $this->agentSfax);

    $logged = Activity::query()->where('log_name', 'audit')
        ->where('subject_type', (new TransferSignature)->getMorphClass())->where('subject_id', $first->id)
        ->orderBy('id')->get();

    expect($logged->pluck('event')->all())->toBe(['created', 'updated', 'updated'])
        ->and($logged->pluck('causer_id')->unique()->all())->toBe([$this->agentSfax->id])
        ->and($logged->last()->properties['attributes']['missing_reason'] ?? null)->toBe('Signature illisible, agent absent');
});

it('suit les paramètres isolés : convoyeur prestataire sans signature (Q151), signatures facultatives (Q152) (C5c)', function () {
    $transfer = departedTransfer(['driver_kind' => 'contractor', 'driver_name' => 'Convoyage Sud']);

    expect(TransferSignatures::slots($transfer))->toHaveCount(4);

    config(['aviator.transfers.signatures.contractor_signs' => false]);
    expect(TransferSignatures::slots($transfer))->toBe(['departure.agent', 'arrival.agent'])
        ->and(fn () => app(SignTransfer::class)->sign($transfer, 'departure', 'driver', transferSignatureDataUrl(), $this->agentSfax))->toThrow(TransferException::class);

    config(['aviator.transfers.signatures.required' => false]);
    app(ReceiveTransfer::class)->handle($transfer, ['mileage' => 42150, 'fuel_eighths' => 5, 'photos' => [transferPhotoUpload()]], $this->agentSousse);

    expect($transfer->fresh()->status)->toBe(TransferStatus::Received);
});

it('montre les cases de signature sur la fiche et sert les images aux seules agences du transfert (C5c)', function () {
    $requested = requestTransfer();
    Livewire::actingAs($this->agentSfax)->test(ViewTransfer::class, ['record' => $requested->getRouteKey()])
        ->assertDontSee('Agent au départ');
    $this->actingAs($this->agentSousse);
    app(CancelTransfer::class)->handle($requested, 'Réservations servies autrement', $this->agentSousse);

    $transfer = departedTransfer();

    Livewire::actingAs($this->agentSfax)->test(ViewTransfer::class, ['record' => $transfer->getRouteKey()])
        ->assertSee('Signatures')
        ->assertSee('Agent au départ')
        ->assertSee('À signer')
        ->call('saveTransferSignature', 'departure', 'agent', transferSignatureDataUrl())
        ->set('signerNames.departure_driver', 'Karim T.')
        ->call('saveTransferSignature', 'departure', 'driver', transferSignatureDataUrl())
        // Motif vide : refusé, la signature du convoyeur reste en place.
        ->call('markSignatureMissing', 'departure', 'driver')
        ->assertNotified('Motif obligatoire (5 caractères au moins).')
        ->assertSee('Karim T.')
        ->call('saveTransferSignature', 'arrival', 'agent', transferSignatureDataUrl())
        ->assertNotified('Action non autorisée : les signatures de cette étape du transfert.');

    Livewire::actingAs($this->agentSousse)->test(ViewTransfer::class, ['record' => $transfer->getRouteKey()])
        ->set('missingReasons.arrival_driver', 'Convoyeur reparti avant la réception')
        ->call('markSignatureMissing', 'arrival', 'driver')
        ->assertSee('Sans signature')
        ->assertSee('Motif : Convoyeur reparti avant la réception');

    $signature = TransferSignature::query()->where('role', 'driver')->where('stage', 'departure')->sole();
    expect($signature->path)->not->toBeNull()
        ->and($signature->missing_reason)->toBeNull();
    $file = route('filament.admin.private-files.transfer-signature', ['signature' => $signature->id]);

    expect($signature->signer_name)->toBe('Karim T.')
        ->and(TransferSignature::query()->where('transfer_id', $transfer->id)->count())->toBe(3);

    foreach ([$this->agentSfax, $this->agentSousse, $this->admin] as $user) {
        $this->actingAs($user)->get($file)->assertOk();
    }

    $this->actingAs($this->agentTunis)->get($file)->assertNotFound();

    // C6 : profil privilégié sans double authentification active : renvoyé vers son activation,
    // l'image n'est pas servie (EnsurePrivilegedTwoFactor).
    $adminWithoutTwoFactor = userWithProfile(Role::Admin);
    $this->actingAs($adminWithoutTwoFactor)->get($file)->assertRedirect();

    $missing = TransferSignature::query()->where('stage', 'arrival')->sole();
    $this->actingAs($this->admin)->get(route('filament.admin.private-files.transfer-signature', ['signature' => $missing->id]))->assertNotFound();
});

/*
 * Complément « Évolutions du parc », lot C5d (Q153, Q154) : dommages du trajet. État de départ
 * repris du dernier état des lieux de retour validé, confirmé (signature de l'agent au départ)
 * ou complété ; nouveaux dommages à l'arrivée signalés au siège ; sinistre déclaré depuis le
 * transfert reçu.
 */

/** Deux retours validés du véhicule : le plus récent porte deux dommages. */
function transferReturnInspections(): Inspection
{
    $customer = Customer::factory()->create(['origin_agency_id' => test()->sfax->id]);
    $inspections = [];

    foreach (['2027-04-10 18:00' => ['Rayure ancienne'], '2027-04-28 18:00' => ['Rayure porte avant', 'Éclat pare-brise']] as $validatedAt => $descriptions) {
        $contract = Contract::query()->create([
            'number' => 'CTR-2027-'.str_pad((string) (count($inspections) + 1), 5, '0', STR_PAD_LEFT), 'agency_id' => test()->sfax->id,
            'return_agency_id' => test()->sfax->id, 'vehicle_id' => test()->vehicle->id, 'vehicle_category_id' => test()->vehicle->vehicle_category_id,
            'customer_id' => $customer->id, 'starts_at' => '2027-04-01 09:00', 'ends_at' => $validatedAt, 'status' => ContractStatus::Returned,
            'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL, 'daily_rate_amount' => '100.000',
            'rental_amount' => '300.000', 'options_amount' => '0.000', 'total_amount' => '300.000', 'quote' => [],
        ]);
        $inspection = Inspection::query()->create(['contract_id' => $contract->id, 'type' => InspectionType::Return, 'mileage' => 41900, 'fuel_eighths' => 8]);

        foreach ($descriptions as $description) {
            InspectionDamage::query()->create(['inspection_id' => $inspection->id, 'zone' => 'front_left', 'x' => '20.00', 'y' => '30.00', 'description' => $description, 'severity' => 'minor', 'is_new' => true]);
        }

        $inspection->forceFill(['validated_at' => $validatedAt])->save();
        $inspections[] = $inspection;
    }

    return $inspections[1];
}

it('reprend l\'état de départ du dernier retour, le fait confirmer ou compléter, puis note et signale les nouveaux dommages (C5d)', function () {
    $latest = transferReturnInspections();
    Notification::fake();
    $transfer = departedTransfer();
    $record = app(RecordTransferDamage::class);

    $carried = TransferDamage::query()->where('transfer_id', $transfer->id)->where('stage', 'departure')->orderBy('id')->get();
    expect($carried->pluck('description')->all())->toBe(['Rayure porte avant', 'Éclat pare-brise'])
        ->and($carried->every(fn (TransferDamage $damage): bool => ! $damage->is_new))->toBeTrue()
        ->and($carried->pluck('carried_from_id')->all())->toBe($latest->damages->pluck('id')->all());

    // Départ : l'agence de départ complète ; un dommage repris ne se retire pas.
    $added = $record->add($transfer, 'departure', ['zone' => 'rear_bumper', 'description' => 'Bosse pare-chocs', 'severity' => 'moderate'], $this->agentSfax);
    $extra = $record->add($transfer, 'departure', ['zone' => 'hood', 'description' => 'Saisie en double', 'severity' => 'minor'], $this->agentSfax);
    $record->remove($extra, $this->agentSfax);

    expect(fn () => $record->remove($carried->first(), $this->agentSfax))->toThrow(TransferException::class, 'ne se retire pas')
        ->and(fn () => $record->add($transfer, 'departure', ['zone' => 'hood', 'description' => 'Rayure', 'severity' => 'minor'], $this->agentSousse))->toThrow(TransferException::class, 'Action non autorisée')
        ->and(fn () => $record->add($transfer, 'arrival', ['zone' => 'hood', 'description' => 'Rayure', 'severity' => 'minor'], $this->agentSfax))->toThrow(TransferException::class, 'Action non autorisée')
        ->and(fn () => $record->add($transfer, 'arrival', ['zone' => 'hood', 'description' => 'Rayure', 'severity' => 'minor'], $this->agentTunis))->toThrow(TransferException::class, 'Action non autorisée')
        ->and(fn () => $record->add($transfer, 'arrival', ['zone' => 'aile', 'description' => 'Rayure', 'severity' => 'minor'], $this->agentSousse))->toThrow(ValidationException::class)
        ->and($added->is_new)->toBeTrue();

    // La signature de l'agent au départ fige l'état de départ.
    app(SignTransfer::class)->sign($transfer, 'departure', 'agent', transferSignatureDataUrl(), $this->agentSfax);

    expect(TransferDamages::departureConfirmed($transfer))->toBeTrue()
        ->and(fn () => $record->add($transfer, 'departure', ['zone' => 'hood', 'description' => 'Oubli', 'severity' => 'minor'], $this->agentSfax))->toThrow(TransferException::class, 'Action non autorisée')
        ->and(fn () => $record->remove($added, $this->agentSfax))->toThrow(TransferException::class, 'Action non autorisée');

    // Arrivée : nouveau dommage noté par l'agence d'arrivée, signalé au siège à la réception.
    $record->add($transfer, 'arrival', ['zone' => 'rear_right', 'description' => 'Rayure longue aile arrière', 'severity' => 'moderate'], $this->agentSousse);
    transferSigned($transfer);
    app(ReceiveTransfer::class)->handle($transfer, ['mileage' => 42150, 'fuel_eighths' => 5], $this->agentSousse);

    Notification::assertSentTo([$this->superAdmin, $this->admin], TransferDamageNotification::class,
        fn (TransferDamageNotification $notification): bool => $notification->transferId === $transfer->id && $notification->count === 1);
    Notification::assertNotSentTo([$this->agentSfax, $this->agentSousse], TransferDamageNotification::class);

    expect(TransferDamage::query()->where('transfer_id', $transfer->id)->count())->toBe(4)
        ->and(fn () => $record->add($transfer, 'arrival', ['zone' => 'hood', 'description' => 'Après coup', 'severity' => 'minor'], $this->admin))->toThrow(TransferException::class, 'Action non autorisée')
        ->and(Activity::query()->where('log_name', 'audit')->where('subject_type', (new TransferDamage)->getMorphClass())->where('event', 'deleted')->where('subject_id', $extra->id)->exists())->toBeTrue();
});

it('suit les paramètres isolés : sans reprise du dernier retour (Q153), sans signalement au siège (Q154) (C5d)', function () {
    transferReturnInspections();
    Notification::fake();
    config(['aviator.transfers.damages.carry_from_last_inspection' => false, 'aviator.transfers.damages.notify_head_office' => false]);
    $transfer = departedTransfer();

    expect(TransferDamage::query()->where('transfer_id', $transfer->id)->count())->toBe(0);

    app(RecordTransferDamage::class)->add($transfer, 'arrival', ['zone' => 'roof', 'description' => 'Grêle', 'severity' => 'minor'], $this->agentSousse);
    transferSigned($transfer);
    app(ReceiveTransfer::class)->handle($transfer, ['mileage' => 42150, 'fuel_eighths' => 5], $this->agentSousse);

    Notification::assertNotSentTo([$this->superAdmin, $this->admin], TransferDamageNotification::class);
});

it('ne signale rien au siège sans nouveau dommage à l\'arrivée (C5d)', function () {
    Notification::fake();
    $transfer = departedTransfer();
    transferSigned($transfer);
    app(ReceiveTransfer::class)->handle($transfer, ['mileage' => 42150, 'fuel_eighths' => 5], $this->agentSousse);

    Notification::assertNotSentTo([$this->superAdmin, $this->admin], TransferDamageNotification::class);
    expect(MyNotifications::GROUPS)->toHaveKey('transfer_damages')
        ->and(app(MyNotifications::class)->receives($this->admin, NotificationType::TransferDamage))->toBeTrue()
        ->and(app(MyNotifications::class)->receives($this->agentSousse, NotificationType::TransferDamage))->toBeFalse();
});

it('déclare un sinistre depuis le transfert reçu, prérempli avec les nouveaux dommages (C5d, Q154)', function () {
    app(SequenceAllocator::class)->prepare(DeclareIncident::sequence());
    $transfer = departedTransfer();
    app(RecordTransferDamage::class)->add($transfer, 'arrival', ['zone' => 'rear_right', 'description' => 'Rayure longue aile arrière', 'severity' => 'moderate'], $this->agentSousse);

    // Pas encore reçu : pas de sinistre rattaché au transfert.
    $declare = fn (array $data, $actor) => app(DeclareIncident::class)->handle($data + [
        'vehicle_id' => $this->vehicle->id, 'occurred_at' => '2027-05-03 09:00', 'description' => 'Rayure constatée à l\'arrivée',
    ], $actor);
    expect(fn () => $declare(['transfer_id' => $transfer->id], $this->admin))->toThrow(MaintenanceException::class, 'pas encore reçu');

    Livewire::actingAs($this->admin)->test(ViewTransfer::class, ['record' => $transfer->getRouteKey()])
        ->assertActionHidden('declareIncident');

    transferSigned($transfer);
    app(ReceiveTransfer::class)->handle($transfer, ['mileage' => 42150, 'fuel_eighths' => 5], $this->agentSousse);

    Livewire::actingAs($this->admin)->test(ViewTransfer::class, ['record' => $transfer->getRouteKey()])
        ->assertActionVisible('declareIncident')
        ->assertSee('Rayure longue aile arrière');

    // Réservé au siège : l'agence d'arrivée ne déclare pas depuis le transfert (valeur annoncée de Q154).
    Livewire::actingAs($this->agentSousse)->test(ViewTransfer::class, ['record' => $transfer->getRouteKey()])
        ->assertActionHidden('declareIncident');
    expect(fn () => $declare(['transfer_id' => $transfer->id], $this->agentSousse))->toThrow(MaintenanceException::class);

    $this->actingAs($this->admin);
    Livewire::withQueryParams(['transfer' => $transfer->id])
        ->test(CreateIncident::class)
        ->assertFormSet([
            'vehicle_id' => $this->vehicle->id,
            'transfer_id' => $transfer->id,
            'location' => 'Sousse',
            'description' => "Dommages constatés à l'arrivée du transfert {$transfer->number} :\n- Arrière droit (aile, portière) : Rayure longue aile arrière (Moyen (bosse, rayure profonde))",
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $incident = Incident::query()->sole();
    expect($incident->transfer_id)->toBe($transfer->id)
        ->and($transfer->incidents()->pluck('number')->all())->toBe([$incident->number]);

    Livewire::actingAs($this->admin)->test(ViewTransfer::class, ['record' => $transfer->getRouteKey()])
        ->assertSee('Sinistre déclaré')
        ->assertSee($incident->number);

    // C6 : l'agence de départ ne voit pas le numéro du sinistre de l'agence d'arrivée.
    Livewire::actingAs($this->agentSfax)->test(ViewTransfer::class, ['record' => $transfer->getRouteKey()])
        ->assertSee('Rayure longue aile arrière')
        ->assertDontSee($incident->number);

    // Autre véhicule, ou paramètre isolé coupé : refusé.
    $other = Vehicle::factory()->create(['agency_id' => $this->sousse->id, 'vehicle_category_id' => $this->category->id]);
    expect(fn () => $declare(['transfer_id' => $transfer->id, 'vehicle_id' => $other->id], $this->admin))->toThrow(MaintenanceException::class);

    config(['aviator.transfers.damages.incident_from_transfer' => false]);
    expect(fn () => $declare(['transfer_id' => $transfer->id], $this->admin))->toThrow(MaintenanceException::class);
    Livewire::actingAs($this->admin)->test(ViewTransfer::class, ['record' => $transfer->getRouteKey()])
        ->assertActionHidden('declareIncident');
});

it('montre les dommages sur la fiche et les fait noter par l\'agence de l\'étape (C5d)', function () {
    transferReturnInspections();
    $transfer = departedTransfer();

    Livewire::actingAs($this->agentSfax)->test(ViewTransfer::class, ['record' => $transfer->getRouteKey()])
        ->assertSee('Dommages')
        ->assertSee('Rayure porte avant')
        ->assertSee('Déjà présent')
        ->set('damageForms.departure.zone', 'rear_bumper')
        ->set('damageForms.departure.description', 'Bosse pare-chocs')
        ->set('damageForms.departure.severity', 'moderate')
        ->call('addTransferDamage', 'departure')
        ->assertNotified('Dommage noté.')
        ->assertSee('Ajouté au départ')
        // L'arrivée revient à l'agence d'arrivée.
        ->set('damageForms.arrival.zone', 'roof')
        ->set('damageForms.arrival.description', 'Grêle sur le toit')
        ->call('addTransferDamage', 'arrival')
        ->assertNotified('Action non autorisée : les dommages de cette étape du transfert.');

    Livewire::actingAs($this->agentSousse)->test(ViewTransfer::class, ['record' => $transfer->getRouteKey()])
        ->set('damageForms.arrival.zone', 'roof')
        ->set('damageForms.arrival.description', 'Ab')
        ->call('addTransferDamage', 'arrival')
        ->assertNotified('Le champ description doit contenir au moins 3 caractères.')
        ->set('damageForms.arrival.description', 'Grêle sur le toit')
        ->call('addTransferDamage', 'arrival')
        ->assertSee('Grêle sur le toit')
        ->assertSee('Nouveau');

    $arrival = TransferDamage::query()->where('stage', 'arrival')->sole();
    Livewire::actingAs($this->agentSousse)->test(ViewTransfer::class, ['record' => $transfer->getRouteKey()])
        ->call('removeTransferDamage', $arrival->id)
        ->assertNotified('Dommage retiré.')
        ->assertDontSee('Grêle sur le toit');
});

it('fige aussi l\'état de départ quand l\'absence de signature de l\'agent est motivée (C5d)', function () {
    $transfer = departedTransfer();
    $record = app(RecordTransferDamage::class);

    expect(TransferDamages::departureConfirmed($transfer))->toBeFalse();

    app(SignTransfer::class)->markMissing($transfer, 'departure', 'agent', 'Agent appelé en urgence au comptoir', $this->agentSfax);

    expect(TransferDamages::departureConfirmed($transfer))->toBeTrue()
        ->and(fn () => $record->add($transfer, 'departure', ['zone' => 'hood', 'description' => 'Oubli', 'severity' => 'minor'], $this->agentSfax))
        ->toThrow(TransferException::class, 'Action non autorisée');
});

it('reprend le dernier retour validé fait dans une autre agence et ignore un retour non validé plus récent (C5d)', function () {
    $customer = Customer::factory()->create(['origin_agency_id' => $this->sousse->id]);
    $contract = fn (string $number, string $endsAt): Contract => Contract::query()->create([
        'number' => $number, 'agency_id' => $this->sousse->id, 'return_agency_id' => $this->sousse->id, 'vehicle_id' => $this->vehicle->id,
        'vehicle_category_id' => $this->vehicle->vehicle_category_id, 'customer_id' => $customer->id, 'starts_at' => '2027-04-01 09:00',
        'ends_at' => $endsAt, 'status' => ContractStatus::Returned, 'mileage_policy' => Contract::MILEAGE_UNLIMITED,
        'fuel_policy' => Contract::FUEL_SAME_LEVEL, 'daily_rate_amount' => '100.000', 'rental_amount' => '300.000',
        'options_amount' => '0.000', 'total_amount' => '300.000', 'quote' => [],
    ]);
    $damage = fn (Inspection $inspection, string $description) => InspectionDamage::query()->create([
        'inspection_id' => $inspection->id, 'zone' => 'trunk', 'x' => '50.00', 'y' => '90.00', 'description' => $description, 'severity' => 'minor', 'is_new' => true,
    ]);

    // Retour validé à Sousse, puis un retour plus récent encore en saisie (non validé).
    $validated = Inspection::query()->create(['contract_id' => $contract('CTR-2027-00011', '2027-04-20 18:00')->id, 'type' => InspectionType::Return, 'mileage' => 41800, 'fuel_eighths' => 8]);
    $damage($validated, 'Rayure coffre relevée à Sousse');
    $validated->forceFill(['validated_at' => '2027-04-20 18:30'])->save();
    $draft = Inspection::query()->create(['contract_id' => $contract('CTR-2027-00012', '2027-04-30 18:00')->id, 'type' => InspectionType::Return, 'mileage' => 41950, 'fuel_eighths' => 8]);
    $damage($draft, 'Dommage d\'un retour non validé');

    // Départ fait par l'agent de Sfax, qui ne voit pas les contrats de Sousse (AgencyScope).
    $approved = approvedTransfer();
    $this->actingAs($this->agentSfax);
    $transfer = app(DepartTransfer::class)->handle($approved, [
        'mileage' => 42010, 'fuel_eighths' => 6, 'driver_kind' => 'employee', 'driver_name' => 'Karim Trabelsi',
        'planned_arrival_at' => '2027-05-03 14:00', 'photos' => [transferPhotoUpload()],
    ], $this->agentSfax);

    expect(Contract::query()->whereKey($validated->contract_id)->exists())->toBeFalse()
        ->and(TransferDamage::query()->where('transfer_id', $transfer->id)->pluck('description')->all())->toBe(['Rayure coffre relevée à Sousse']);
});
