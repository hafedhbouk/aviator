<?php

use App\Domain\Fines\Actions\DecideFine;
use App\Domain\Fines\Actions\RecordFine;
use App\Domain\Fines\Exceptions\FineException;
use App\Domain\Fines\FineAlerts;
use App\Domain\Fines\FineProgress;
use App\Domain\Fines\FineRegister;
use App\Domain\Notifications\MyNotifications;
use App\Domain\Rental\Actions\OpenContract;
use App\Domain\Rental\Actions\RecordInspection;
use App\Domain\Rental\Actions\RegisterReturn;
use App\Domain\Rental\Actions\SaveContractDriver;
use App\Domain\Rental\Actions\StartRental;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Enums\FineMatchState;
use App\Enums\FineStatus;
use App\Enums\InspectionType;
use App\Filament\Resources\Fines\FineResource;
use App\Filament\Resources\Fines\Pages\CreateFine;
use App\Filament\Resources\Fines\Pages\ListFines;
use App\Filament\Resources\Fines\Pages\ViewFine;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Fine;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Notifications\FineDueNotification;
use App\Settings\FleetSettings;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use App\Support\Sequences\SequenceAllocator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Avenant « Évolutions du parc », lot E6 : amendes. Contrat retrouvé d'après la date et
 * l'heure de l'infraction (contrats réellement partis, marge Q136), vérification près d'un
 * départ ou d'un retour, hors location à l'agence qui détenait le véhicule ; décisions sans
 * refacturation (Q135) ; paiement ; alerte avant l'échéance (Q140) ; registre et droits.
 */

beforeEach(function () {
    customersFoundByAllUsers();
    CarbonImmutable::setTestNow('2027-03-01 09:00');
    Storage::fake(PrivateFiles::DISK);

    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->agentSfax = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);

    $this->category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine']);
    $season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $this->admin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $this->category->id, 'season_id' => $season->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '100,000']],
    ], $this->admin);
    $this->vehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $this->category->id, 'mileage' => 42000])->refresh();
    foreach (['insurance', 'technical_inspection'] as $type) {
        VehicleDocument::query()->create(['vehicle_id' => $this->vehicle->id, 'type' => $type, 'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31']);
    }
    $this->customer = Customer::factory()->create(['origin_agency_id' => $this->sfax->id, 'first_name' => 'Amine', 'last_name' => 'Ben Salah']);

    $sequences = app(SequenceAllocator::class);
    $sequences->prepare(OpenContract::sequence());
    $sequences->prepare(RecordFine::sequence());
    // Les avis arrivent après coup : l'horloge est au 01/04, après les infractions de mars.
    CarbonImmutable::setTestNow('2027-04-01 09:00');
});

afterEach(fn () => CarbonImmutable::setTestNow());

function fineSignature(): string
{
    $image = imagecreatetruecolor(200, 80);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
    imageline($image, 5, 70, 190, 10, (int) imagecolorallocate($image, 0, 0, 0));
    ob_start();
    imagepng($image);

    return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
}

/**
 * Contrat parti à $departAt, restitué à $returnAt (null : encore en cours) ; l'horloge
 * revient ensuite au 01/04/2027.
 */
function fineContract(string $departAt, ?string $returnAt): Contract
{
    $agent = test()->agentSfax;
    $inspections = app(RecordInspection::class);
    CarbonImmutable::setTestNow($departAt);
    $end = CarbonImmutable::parse($returnAt ?? $departAt)->addDays(3)->toDateTimeString();
    $contract = app(OpenContract::class)->atCounter([
        'customer_id' => test()->customer->id, 'agency_id' => test()->sfax->id, 'vehicle_id' => test()->vehicle->id,
        'starts_at' => $departAt, 'ends_at' => $end,
    ], $agent);
    app(SaveContractDriver::class)->handle($contract, [
        'first_name' => 'Amine', 'last_name' => 'Ben Salah', 'license_number' => '12/345678',
        'birth_date' => '1990-01-15', 'license_issued_on' => '2010-01-15', 'license_expires_on' => '2032-01-15', 'is_primary' => true,
    ], $agent);
    app(SaveContractDriver::class)->handle($contract, [
        'first_name' => 'Sarra', 'last_name' => 'Ben Salah', 'license_number' => '13/998877',
        'birth_date' => '1992-05-02', 'license_issued_on' => '2012-06-01', 'license_expires_on' => '2031-06-01', 'is_primary' => false,
    ], $agent);
    $departure = $inspections->open($contract, InspectionType::Departure, $agent);
    $inspections->update($departure, ['mileage' => test()->vehicle->fresh()->mileage + 10, 'fuel_eighths' => 8], $agent);
    $inspections->sign($departure, fineSignature(), $agent);
    app(StartRental::class)->handle($contract, $agent);

    if ($returnAt !== null) {
        CarbonImmutable::setTestNow($returnAt);
        $return = $inspections->open($contract->fresh(), InspectionType::Return, $agent);
        $inspections->update($return, ['mileage' => test()->vehicle->fresh()->mileage + 300, 'fuel_eighths' => 8], $agent);
        $inspections->sign($return, fineSignature(), $agent);
        app(RegisterReturn::class)->handle($contract->fresh(), [], $agent);
    }

    CarbonImmutable::setTestNow('2027-04-01 09:00');

    return $contract->fresh();
}

/**
 * @param  array<string, mixed>  $data
 */
function recordFine(array $data = [], $actor = null): Fine
{
    return app(RecordFine::class)->handle($data + [
        'notice_number' => '2027-118452', 'authority' => 'Garde nationale', 'nature' => 'Excès de vitesse',
        'offence_at' => '2027-03-04 15:47', 'location' => 'Route de la Corniche, Sousse',
        'vehicle_id' => test()->vehicle->id, 'amount' => '50,000', 'due_on' => '2027-04-15',
    ], $actor ?? test()->admin);
}

function fineUpload(): string
{
    $path = PrivateFiles::UPLOAD_DIRECTORY.'/avis.pdf';
    Storage::disk(PrivateFiles::DISK)->put($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF");

    return $path;
}

it('retrouve le contrat en cours au moment de l\'infraction, loin du départ et du retour', function () {
    $contract = fineContract('2027-03-02 10:00', '2027-03-07 18:00');

    $fine = recordFine(['file' => [fineUpload()]]);

    expect($fine->number)->toBe('AM-2027-00001')
        ->and($fine->match_state)->toBe(FineMatchState::Found)
        ->and($fine->contract_id)->toBe($contract->id)
        ->and($fine->agency_id)->toBe($this->sfax->id)
        ->and($fine->plate_number)->toBe($this->vehicle->plate_number)
        ->and((string) $fine->amount)->toBe('50.000')
        ->and($fine->status)->toBe(FineStatus::Pending)
        ->and($fine->file_path)->toStartWith("fines/{$fine->id}/");
});

it('demande une vérification près d\'un départ ou d\'un retour, puis rattache le contrat choisi', function () {
    $contract = fineContract('2027-03-04 14:30', '2027-03-07 18:00');

    // Infraction à 15:47, départ à 14:30 : moins de 2 h (Q136).
    $fine = recordFine();
    expect($fine->match_state)->toBe(FineMatchState::ToCheck)
        ->and($fine->contract_id)->toBeNull()
        ->and($fine->agency_id)->toBe($this->sfax->id);

    $fine = app(DecideFine::class)->assignContract($fine, $contract->id, $this->admin);
    expect($fine->match_state)->toBe(FineMatchState::Found)
        ->and($fine->contract_id)->toBe($contract->id);

    // Un contrat d'un autre véhicule est refusé.
    $other = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $this->category->id]);
    $foreign = recordFine(['notice_number' => 'X-2', 'vehicle_id' => $other->id]);
    expect(fn () => app(DecideFine::class)->assignContract($foreign, $contract->id, $this->admin))->toThrow(FineException::class);
});

it('ne propose à l\'agent que les contrats à vérifier de ses agences (lot E9, RG-13)', function () {
    $contract = fineContract('2027-03-04 14:30', '2027-03-07 18:00');
    $fine = recordFine();
    expect($fine->match_state)->toBe(FineMatchState::ToCheck);

    Livewire::actingAs($this->agentSfax)->test(ViewFine::class, ['record' => $fine->getRouteKey()])->assertSee($contract->number);

    // Le contrat relève d'une autre agence que l'amende : l'agent de Sfax n'en voit plus le numéro.
    Contract::query()->withoutGlobalScopes()->whereKey($contract->id)->update(['agency_id' => $this->sousse->id]);

    Livewire::actingAs($this->agentSfax)->test(ViewFine::class, ['record' => $fine->getRouteKey()])->assertDontSee($contract->number);
    Livewire::actingAs($this->admin)->test(ViewFine::class, ['record' => $fine->getRouteKey()])->assertSee($contract->number);
});

it('suit la marge réglée : à 0 h, le même contrat est trouvé sans vérification', function () {
    $settings = app(FleetSettings::class);
    $settings->fines_margin_hours = 0;
    $settings->save();
    $contract = fineContract('2027-03-04 14:30', '2027-03-07 18:00');

    expect(recordFine()->contract_id)->toBe($contract->id);
});

it('attribue une amende hors location à l\'agence qui détenait le véhicule', function () {
    fineContract('2027-03-02 10:00', '2027-03-03 18:00');

    $fine = recordFine(['offence_at' => '2027-03-10 08:00']);

    expect($fine->match_state)->toBe(FineMatchState::OutOfRental)
        ->and($fine->contract_id)->toBeNull()
        ->and($fine->agency_id)->toBe($this->sfax->id);
});

it('trouve un contrat encore en cours, non restitué', function () {
    $running = fineContract('2027-03-02 10:00', null);

    expect(recordFine()->contract_id)->toBe($running->id);
});

it('refuse la saisie hors siège, un avis déjà saisi, une infraction future et une échéance antérieure', function () {
    expect(fn () => recordFine([], $this->agentSfax))->toThrow(FineException::class);

    $first = recordFine();
    expect(fn () => recordFine())->toThrow(FineException::class, $first->number)
        ->and(fn () => recordFine(['notice_number' => 'N-2', 'offence_at' => '2027-04-02 10:00']))->toThrow(FineException::class)
        ->and(fn () => recordFine(['notice_number' => 'N-3', 'due_on' => '2027-03-01']))->toThrow(ValidationException::class)
        ->and(fn () => recordFine(['notice_number' => 'N-4', 'amount' => '0']))->toThrow(ValidationException::class)
        ->and(Fine::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('décide de la suite sans refacturation, puis note le paiement d\'une amende à la charge d\'Aviator', function () {
    fineContract('2027-03-02 10:00', '2027-03-07 18:00');
    $decide = app(DecideFine::class);
    $fine = recordFine();

    // Aucune décision « refacturée » : la valeur n'existe pas (Q135).
    expect(fn () => $decide->decide($fine, ['status' => 'rebilled'], $this->admin))->toThrow(FineException::class)
        ->and(fn () => $decide->decide($fine, ['status' => 'charged_to_aviator'], $this->agentSfax))->toThrow(FineException::class)
        ->and(fn () => $decide->markPaid($fine, '2027-04-01', $this->admin))->toThrow(FineException::class);

    $fine = $decide->decide($fine, ['status' => 'contested', 'note' => 'Photo radar illisible'], $this->admin);
    expect($fine->status)->toBe(FineStatus::Contested)
        ->and($fine->decided_by)->toBe($this->admin->id);

    $fine = $decide->decide($fine, ['status' => 'charged_to_aviator'], $this->admin);
    $fine = $decide->markPaid($fine, '2027-04-01', $this->admin);
    expect($fine->status)->toBe(FineStatus::Paid)
        ->and($fine->paid_on->toDateString())->toBe('2027-04-01')
        ->and(fn () => $decide->decide($fine, ['status' => 'cancelled'], $this->admin))->toThrow(FineException::class);

    // Désignation : seulement avec un contrat ; décision enregistrée, sans document (Q134).
    $outside = recordFine(['notice_number' => 'N-9', 'offence_at' => '2027-03-20 08:00']);
    expect(fn () => $decide->decide($outside, ['status' => 'driver_designated'], $this->admin))->toThrow(FineException::class);
    $designated = $decide->decide(recordFine(['notice_number' => 'N-10']), ['status' => 'driver_designated'], $this->admin);
    expect($designated->status)->toBe(FineStatus::DriverDesignated)
        ->and($designated->status->decisions())->toBe([]);
});

it('alerte le siège avant l\'échéance, une fois, et plus après le paiement', function () {
    Notification::fake();
    $fine = recordFine(['due_on' => '2027-04-15']);
    $alerts = app(FineAlerts::class);

    // 7 jours avant par défaut (Q140).
    expect($alerts->run(CarbonImmutable::parse('2027-04-07')))->toBe(0)
        ->and($alerts->run(CarbonImmutable::parse('2027-04-08')))->toBe(1)
        ->and($alerts->run(CarbonImmutable::parse('2027-04-09')))->toBe(0);
    Notification::assertSentTo([$this->superAdmin, $this->admin], FineDueNotification::class, fn (FineDueNotification $n): bool => $n->fineId === $fine->id && $n->dueOn === '15/04/2027');
    Notification::assertNotSentTo([$this->agentSfax], FineDueNotification::class);

    $paid = recordFine(['notice_number' => 'N-2', 'due_on' => '2027-04-16']);
    app(DecideFine::class)->decide($paid, ['status' => 'charged_to_aviator'], $this->admin);
    app(DecideFine::class)->markPaid($paid->fresh(), '2027-04-01', $this->admin);
    expect($alerts->run(CarbonImmutable::parse('2027-04-10')))->toBe(0);
});

it('propose de couper le push des échéances d\'amendes au seul siège', function () {
    $keys = fn ($user): array => array_column(app(MyNotifications::class)->groups($user), 'key');

    expect($keys($this->admin))->toContain('fines')
        ->and($keys($this->agentSfax))->not->toContain('fines');
});

it('résume le registre dans la portée de l\'utilisateur', function () {
    recordFine(['due_on' => '2027-04-05']);
    $charged = recordFine(['notice_number' => 'N-2', 'amount' => '30,000', 'due_on' => '2027-05-30']);
    app(DecideFine::class)->decide($charged, ['status' => 'charged_to_aviator'], $this->admin);

    $this->actingAs($this->admin);
    $summary = app(FineRegister::class)->summary(CarbonImmutable::parse('2027-04-01'));
    expect($summary['pending'])->toBe(1)
        ->and($summary['due_soon'])->toBe(1)
        ->and((string) $summary['charged'])->toBe('30.000');

    $this->actingAs($this->agentSousse);
    expect(app(FineRegister::class)->summary(CarbonImmutable::parse('2027-04-01'))['pending'])->toBe(0);
});

it('saisit l\'avis à l\'écran et affiche le conducteur retrouvé', function () {
    fineContract('2027-03-02 10:00', '2027-03-07 18:00');

    Livewire::actingAs($this->admin)->test(CreateFine::class)
        ->fillForm([
            'notice_number' => '2027-118452', 'authority' => 'Garde nationale', 'vehicle_id' => $this->vehicle->id,
            'offence_at' => '2027-03-04 15:47', 'nature' => 'Excès de vitesse', 'location' => 'Sousse',
            'amount' => '50,000', 'due_on' => '2027-04-15',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $fine = Fine::query()->sole();

    Livewire::actingAs($this->admin)->test(ViewFine::class, ['record' => $fine->getRouteKey()])
        ->assertSee('Qui conduisait le 04/03/2027 à 15:47 ?')
        ->assertSee('Contrat trouvé')->assertSee('Amine Ben Salah')->assertSee('Conducteur additionnel')->assertSee('Sarra Ben Salah')
        ->assertSee('Échéance de paiement dans 14 jour(s)')
        ->assertSee('Refacturation au client : non disponible')
        ->callAction('decide', ['status' => 'driver_designated', 'note' => 'Désigné par courrier'])
        ->assertHasNoActionErrors();

    expect($fine->fresh()->status)->toBe(FineStatus::DriverDesignated);

    Livewire::actingAs($this->admin)->test(ListFines::class)
        ->assertSee('0 à traiter')->assertCanSeeTableRecords([$fine]);
});

it('réserve la fiche et l\'avis scanné aux agences concernées et les actions au siège', function () {
    $fine = recordFine(['file' => [fineUpload()]]);
    $file = route('filament.admin.private-files.fine', ['fine' => $fine->id]);

    $this->actingAs($this->agentSfax)->get(FineResource::getUrl('view', ['record' => $fine]))->assertOk();
    $this->actingAs($this->agentSfax)->get($file)->assertOk();
    $this->actingAs($this->agentSousse)->get(FineResource::getUrl('view', ['record' => $fine]))->assertNotFound();
    $this->actingAs($this->agentSousse)->get($file)->assertNotFound();

    Livewire::actingAs($this->agentSfax)->test(ViewFine::class, ['record' => $fine->getRouteKey()])
        ->assertActionHidden('decide')->assertActionHidden('assignContract')->assertActionHidden('markPaid');
});

it('suit l\'amende sur une frise : contrat, décision avec son libellé, paiement, ou fin « Annulée » (lot C1)', function () {
    fineContract('2027-03-02 10:00', '2027-03-07 18:00');
    $decide = app(DecideFine::class);
    $fine = recordFine();
    expect(progressRows(app(FineProgress::class)->for($fine->fresh())))->toBe([
        ['Reçue', 'done', '01/04 09:00', null],
        ['Contrat retrouvé', 'done', '01/04 09:00', null],
        ['Décision', 'current', null, null],
        ['Payée', 'todo', null, null],
    ]);

    // Contestée : l'amende reste à l'étape de la décision.
    CarbonImmutable::setTestNow('2027-04-02 10:00');
    $fine = $decide->decide($fine, ['status' => 'contested', 'note' => 'Photo radar illisible'], $this->admin);
    expect(array_slice(progressRows(app(FineProgress::class)->for($fine->fresh())), 2))->toBe([
        ['Décision', 'current', '02/04 10:00', 'Contestée'],
        ['Payée', 'todo', null, null],
    ]);

    CarbonImmutable::setTestNow('2027-04-05 15:00');
    $fine = $decide->decide($fine, ['status' => 'charged_to_aviator'], $this->admin);
    expect(array_slice(progressRows(app(FineProgress::class)->for($fine->fresh())), 2))->toBe([
        ['Décision', 'done', '05/04 15:00', 'À la charge d\'Aviator'],
        ['Payée', 'current', null, null],
    ]);
    $fine = $decide->markPaid($fine, '2027-04-05', $this->admin);
    expect(progressRows(app(FineProgress::class)->for($fine->fresh()))[3])->toBe(['Payée', 'done', '05/04 00:00', null]);

    // Conducteur désigné : rien à payer pour Aviator.
    $designated = $decide->decide(recordFine(['notice_number' => 'N-10']), ['status' => 'driver_designated'], $this->admin);
    expect(array_slice(progressRows(app(FineProgress::class)->for($designated->fresh())), 2))->toBe([
        ['Décision', 'done', '05/04 15:00', 'Conducteur désigné'],
        ['Payée', 'skipped', null, null],
    ]);

    // Hors location, puis annulée : la frise s'arrête aux étapes franchies.
    $outside = recordFine(['notice_number' => 'N-9', 'offence_at' => '2027-03-20 08:00']);
    expect(progressRows(app(FineProgress::class)->for($outside->fresh()))[1])->toBe(['Contrat retrouvé', 'skipped', null, 'Hors location']);
    $outside = $decide->decide($outside, ['status' => 'cancelled', 'note' => 'Avis adressé par erreur'], $this->admin);
    expect(progressRows(app(FineProgress::class)->for($outside->fresh())))->toBe([
        ['Reçue', 'done', '05/04 15:00', null],
        ['Contrat retrouvé', 'skipped', null, 'Hors location'],
        ['Annulée', 'end', '05/04 15:00', null],
    ]);

    Livewire::actingAs($this->admin)->test(ViewFine::class, ['record' => $outside->getRouteKey()])
        ->assertSeeHtml('aria-label="Étapes de l’amende"')->assertSee('sans objet')->assertSee('Annulée');
});
