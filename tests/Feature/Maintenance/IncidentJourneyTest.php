<?php

use App\Domain\Availability\AvailabilityQuery;
use App\Domain\Availability\Period;
use App\Domain\Maintenance\Actions\CancelMaintenanceOrder;
use App\Domain\Maintenance\Actions\DeclareIncident;
use App\Domain\Maintenance\Actions\OpenIncidentRepair;
use App\Domain\Maintenance\Actions\PlanMaintenanceOrder;
use App\Domain\Maintenance\Actions\RecordIncidentStep;
use App\Domain\Maintenance\Actions\SetMaintenanceAmount;
use App\Domain\Maintenance\Actions\SettleIncident;
use App\Domain\Maintenance\Actions\StartMaintenanceOrder;
use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Maintenance\IncidentBalance;
use App\Domain\Maintenance\IncidentPieces;
use App\Domain\Maintenance\IncidentProgress;
use App\Domain\Maintenance\IncidentReminders;
use App\Domain\Notifications\MyNotifications;
use App\Domain\Rental\Actions\ManageDamageFile;
use App\Domain\Rental\Actions\OpenContract;
use App\Domain\Rental\Actions\RecordInspection;
use App\Domain\Rental\Actions\RegisterReturn;
use App\Domain\Rental\Actions\SaveContractDriver;
use App\Domain\Rental\Actions\StartRental;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Enums\DamageDocumentKind;
use App\Enums\IncidentStatus;
use App\Enums\IncidentStepKind;
use App\Enums\InspectionType;
use App\Enums\MaintenanceType;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Incidents\Pages\ViewIncident;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\DamageFile;
use App\Models\DamageFileDocument;
use App\Models\Incident;
use App\Models\IncidentStep;
use App\Models\InspectionPhoto;
use App\Models\MaintenanceOrder;
use App\Models\SentAlert;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Notifications\IncidentReminderNotification;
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
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Avenant « Évolutions du parc », lot E5 : sinistre de bout en bout. Réparation rattachée au
 * sinistre qui retire réellement le véhicule du planning (AvailabilityQuery), journal daté
 * des étapes (D142) et sa pièce privée, relance de l'assureur (Q139, une fois par échéance),
 * bilan (réparations, franchise, indemnité, reste à charge, immobilisation), fiche du sinistre.
 */

beforeEach(function () {
    customersFoundByAllUsers();
    CarbonImmutable::setTestNow('2027-03-10 10:00');
    Storage::fake(PrivateFiles::DISK);
    // Compteurs créés avant la transaction du test : celui des sinistres verrouillé ne bloque
    // pas la création de celui des ordres (SequenceAllocator::prepare).
    app(SequenceAllocator::class)->prepare(PlanMaintenanceOrder::sequence());
    app(SequenceAllocator::class)->prepare(DeclareIncident::sequence());
    app(SequenceAllocator::class)->prepare(OpenContract::sequence());

    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->agentSfax = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);
    $this->insurer = Supplier::query()->create(['type' => 'insurer', 'name' => 'Assurances Horizon', 'is_active' => true]);
    $this->garage = Supplier::query()->create(['type' => 'garage', 'name' => 'Garage Ben Salah', 'tax_id' => '1234567A', 'is_active' => true]);
    $this->category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine', 'insurance_excess_amount' => '1000.000']);
    $this->vehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $this->category->id, 'mileage' => 42000])->refresh();

    foreach (['insurance', 'technical_inspection'] as $type) {
        VehicleDocument::query()->create(['vehicle_id' => $this->vehicle->id, 'type' => $type, 'supplier_id' => $type === 'insurance' ? $this->insurer->id : null, 'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31']);
    }
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * @param  array<string, mixed>  $data
 */
function journeyIncident(array $data = []): Incident
{
    return app(DeclareIncident::class)->handle($data + [
        'vehicle_id' => test()->vehicle->id, 'occurred_at' => '2027-03-10 09:15', 'location' => 'Sfax',
        'description' => 'Choc à l\'avant gauche en manœuvre, véhicule roulant.',
    ], test()->agentSfax);
}

/**
 * @param  array<string, mixed>  $data
 */
function journeyRepair(Incident $incident, array $data = []): MaintenanceOrder
{
    return app(OpenIncidentRepair::class)->handle($incident, $data + [
        'supplier_id' => test()->garage->id,
        'planned_start_at' => '2027-03-15 08:00', 'planned_end_at' => '2027-03-18 18:00',
        'description' => 'Remplacement de l\'aile et du phare avant gauche',
    ], test()->agentSfax)->order;
}

/** @return list<int> */
function journeyAvailableIds(string $from, string $to): array
{
    return array_column(app(AvailabilityQuery::class)->vehicles(test()->sfax->id, test()->category->id, Period::between($from, $to)), 'vehicle_id');
}

function journeyUpload(string $name = 'devis.pdf'): string
{
    $path = PrivateFiles::UPLOAD_DIRECTORY.'/'.$name;
    Storage::disk(PrivateFiles::DISK)->put($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF");

    return $path;
}

it('ouvre une réparation rattachée au sinistre qui retire le véhicule du planning sur sa période', function () {
    $incident = journeyIncident();
    // Expertise : le véhicule sort de l'indisponibilité due au sinistre.
    app(SettleIncident::class)->assess($incident, ['estimated_amount' => '1800.000'], $this->admin);

    expect(journeyAvailableIds('2027-03-16 09:00', '2027-03-17 09:00'))->toContain($this->vehicle->id);

    $order = journeyRepair($incident->fresh());

    expect($order->incident_id)->toBe($incident->id)
        ->and($order->type)->toBe(MaintenanceType::Repair)
        ->and($order->vehicle_id)->toBe($this->vehicle->id)
        ->and($incident->fresh()->repairOrders()->pluck('id')->all())->toBe([$order->id])
        // Bloqué pendant la réparation, libre après.
        ->and(journeyAvailableIds('2027-03-16 09:00', '2027-03-17 09:00'))->not->toContain($this->vehicle->id)
        ->and(journeyAvailableIds('2027-03-20 09:00', '2027-03-22 09:00'))->toContain($this->vehicle->id);
});

it('refuse la réparation d\'un sinistre clos ou hors de l\'agence', function () {
    $incident = journeyIncident();

    expect(fn () => app(OpenIncidentRepair::class)->handle($incident, [
        'planned_start_at' => '2027-03-15 08:00', 'planned_end_at' => '2027-03-18 18:00', 'description' => 'Réparation de la carrosserie avant',
    ], $this->agentSousse))->toThrow(MaintenanceException::class);

    app(SettleIncident::class)->close($incident, $this->admin);

    expect(fn () => journeyRepair($incident->fresh()))->toThrow(MaintenanceException::class)
        ->and(MaintenanceOrder::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('date chaque étape au journal, avec son auteur et sa pièce privée', function () {
    $incident = journeyIncident();

    $step = app(RecordIncidentStep::class)->handle($incident, [
        'kind' => 'quote_received', 'occurred_on' => '2027-03-10', 'note' => 'Devis 1 850 DT', 'file' => [journeyUpload()],
    ], $this->agentSfax);

    expect($step->kind)->toBe(IncidentStepKind::QuoteReceived)
        ->and($step->occurred_on->toDateString())->toBe('2027-03-10')
        ->and($step->created_by)->toBe($this->agentSfax->id)
        ->and($step->file_path)->toStartWith("incidents/{$incident->id}/steps/")
        ->and(Storage::disk(PrivateFiles::DISK)->exists((string) $step->file_path))->toBeTrue();

    // Pièce servie après la policy du sinistre : l'agence du sinistre oui, une autre agence 404.
    $url = route('filament.admin.private-files.incident-step', ['step' => $step->id]);
    $this->actingAs($this->agentSfax)->get($url)->assertOk();
    $this->actingAs($this->agentSousse)->get($url)->assertNotFound();
});

it('refuse une étape datée avant le sinistre ou dans le futur, hors de l\'agence ou sur un sinistre clos', function () {
    $incident = journeyIncident();
    $record = app(RecordIncidentStep::class);

    expect(fn () => $record->handle($incident, ['kind' => 'expert_visit', 'occurred_on' => '2027-03-09'], $this->agentSfax))->toThrow(ValidationException::class)
        ->and(fn () => $record->handle($incident, ['kind' => 'expert_visit', 'occurred_on' => '2027-03-11'], $this->agentSfax))->toThrow(ValidationException::class)
        ->and(fn () => $record->handle($incident, ['kind' => 'unknown', 'occurred_on' => '2027-03-10'], $this->agentSfax))->toThrow(ValidationException::class)
        ->and(fn () => $record->handle($incident, ['kind' => 'expert_visit', 'occurred_on' => '2027-03-10'], $this->agentSousse))->toThrow(MaintenanceException::class);

    // Après l'expertise, l'agence ne complète plus le sinistre, le siège note encore.
    app(SettleIncident::class)->assess($incident, ['estimated_amount' => '900.000'], $this->admin);
    expect(fn () => $record->handle($incident->fresh(), ['kind' => 'other', 'occurred_on' => '2027-03-10'], $this->agentSfax))->toThrow(MaintenanceException::class);
    $record->handle($incident->fresh(), ['kind' => 'other', 'occurred_on' => '2027-03-10'], $this->admin);

    app(SettleIncident::class)->close($incident->fresh(), $this->admin);
    expect(fn () => $record->handle($incident->fresh(), ['kind' => 'other', 'occurred_on' => '2027-03-10'], $this->admin))->toThrow(MaintenanceException::class)
        ->and(IncidentStep::query()->count())->toBe(1);
});

it('relance l\'assureur une fois par échéance, aux gestionnaires de la maintenance seulement', function () {
    Notification::fake();
    $incident = journeyIncident();
    $reminders = app(IncidentReminders::class);

    // Délai par défaut : 15 jours après la déclaration (Q139).
    expect(app(FleetSettings::class)->incident_reminder_days)->toBe(15)
        ->and($reminders->run(CarbonImmutable::parse('2027-03-24')))->toBe(0)
        ->and($reminders->run(CarbonImmutable::parse('2027-03-25')))->toBe(1)
        ->and($reminders->run(CarbonImmutable::parse('2027-03-26')))->toBe(0);

    Notification::assertSentTo($this->admin, IncidentReminderNotification::class, fn (IncidentReminderNotification $notification): bool => $notification->incidentId === $incident->id && $notification->since === '10/03/2027');
    Notification::assertNotSentTo([$this->agentSfax, $this->agentSousse], IncidentReminderNotification::class);
    expect(SentAlert::query()->where('event', IncidentReminders::EVENT)->sole()->due_on->toDateString())->toBe('2027-03-25');

    // La relance notée au journal fait partir le délai suivant.
    CarbonImmutable::setTestNow('2027-03-26 10:00');
    app(RecordIncidentStep::class)->handle($incident, ['kind' => 'insurer_reminded', 'occurred_on' => '2027-03-26'], $this->admin);
    expect($reminders->run(CarbonImmutable::parse('2027-04-09')))->toBe(0)
        ->and($reminders->run(CarbonImmutable::parse('2027-04-10')))->toBe(1);

    // Une étape sans lien avec l'assureur ne repousse rien ; une fois indemnisé, plus de relance.
    app(SettleIncident::class)->assess($incident->fresh(), ['estimated_amount' => '900.000'], $this->admin);
    app(SettleIncident::class)->indemnify($incident->fresh(), ['indemnified_amount' => '700.000'], $this->admin);
    expect($reminders->run(CarbonImmutable::parse('2027-06-01')))->toBe(0);
});

it('propose de couper le push des relances aux seuls gestionnaires de la maintenance', function () {
    $keys = fn ($user): array => array_column(app(MyNotifications::class)->groups($user), 'key');

    expect($keys($this->admin))->toContain('incident_reminders')
        ->and($keys($this->agentSfax))->not->toContain('incident_reminders');
});

it('ne relance rien quand le délai est à 0', function () {
    Notification::fake();
    journeyIncident();
    $settings = app(FleetSettings::class);
    $settings->incident_reminder_days = 0;
    $settings->save();

    expect(app(IncidentReminders::class)->run(CarbonImmutable::parse('2027-06-01')))->toBe(0);
    Notification::assertNothingSent();
});

it('fait le bilan : réparations, franchise, indemnité, reste à charge et jours d\'immobilisation', function () {
    // Contrat restitué avec un dommage nouveau chiffré 650 DT : dossier de dommage et frais au client.
    $agent = $this->agentSfax;
    $admin = $this->admin;
    $season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $admin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $this->category->id, 'season_id' => $season->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '100,000']],
    ], $admin);
    $customer = Customer::factory()->create(['origin_agency_id' => $this->sfax->id]);
    $inspections = app(RecordInspection::class);
    $contract = app(OpenContract::class)->atCounter([
        'customer_id' => $customer->id, 'agency_id' => $this->sfax->id, 'vehicle_id' => $this->vehicle->id,
        'starts_at' => '2027-03-10 10:00', 'ends_at' => '2027-03-13 10:00',
    ], $agent);
    app(SaveContractDriver::class)->handle($contract, [
        'first_name' => 'Amel', 'last_name' => 'Trabelsi', 'license_number' => '12/345678',
        'birth_date' => '1990-01-15', 'license_issued_on' => '2010-01-15', 'license_expires_on' => '2032-01-15', 'is_primary' => true,
    ], $agent);
    $departure = $inspections->open($contract, InspectionType::Departure, $agent);
    $inspections->update($departure, ['mileage' => 42100, 'fuel_eighths' => 8], $agent);
    $inspections->sign($departure, journeySignature(), $agent);
    app(StartRental::class)->handle($contract, $agent);

    CarbonImmutable::setTestNow('2027-03-13 10:00');
    $return = $inspections->open($contract->fresh(), InspectionType::Return, $agent);
    $inspections->update($return, ['mileage' => 42500, 'fuel_eighths' => 8], $agent);
    $inspections->sign($return, journeySignature(), $agent);
    $damage = $inspections->addDamage($return, ['zone' => 'front_left', 'x' => '10', 'y' => '30', 'description' => 'Aile enfoncée', 'severity' => 'major'], $agent);
    app(RegisterReturn::class)->handle($contract->fresh(), ['damage_amounts' => [$damage->id => '650,000']], $agent);
    $file = app(ManageDamageFile::class)->open($contract->fresh(), $damage->id, $agent);

    $incident = journeyIncident(['contract_id' => $contract->id, 'damage_file_id' => $file->id, 'occurred_at' => '2027-03-12 18:00']);

    // Avant tout montant : rien à calculer, bilan provisoire ; immobilisé depuis la déclaration.
    CarbonImmutable::setTestNow('2027-03-14 10:00');
    $first = IncidentBalance::for($incident->fresh());
    expect($first->repairs)->toBeNull()
        ->and($first->remaining)->toBeNull()
        ->and($first->provisional)->toBeTrue()
        ->and((string) $first->deductible)->toBe('650.000')
        ->and($first->immobilisedDays)->toBe('2');

    // Expertise le 14 (le véhicule redevient disponible), réparation du 15 au 18 avec un devis de 1 800 DT HT.
    app(SettleIncident::class)->assess($incident->fresh(), ['estimated_amount' => '2000.000'], $admin);
    $order = journeyRepair($incident->fresh());
    app(SetMaintenanceAmount::class)->handle($order, ['amount_kind' => 'quote', 'amount' => '1800.000', 'charge_month' => '2027-03-15', 'file' => [journeyUpload()]], $admin);
    CarbonImmutable::setTestNow('2027-03-15 08:00');
    app(StartMaintenanceOrder::class)->handle($order->fresh(), $admin);

    CarbonImmutable::setTestNow('2027-03-17 08:00');
    $during = IncidentBalance::for($incident->fresh());
    expect((string) $during->repairs)->toBe('1800.000')
        ->and($during->repairsFromEstimate)->toBeFalse()
        ->and((string) $during->remaining)->toBe('1150.000')
        ->and($during->provisional)->toBeTrue()
        // 13 et 14 mars (sinistre), puis 15, 16 et 17 mars (réparation en cours).
        ->and($during->immobilisedDays)->toBe('5');

    app(SettleIncident::class)->indemnify($incident->fresh(), ['indemnified_amount' => '1000.000'], $admin);
    $settled = IncidentBalance::for($incident->fresh());
    expect((string) $settled->indemnity)->toBe('1000.000')
        // 1 800 − 1 000 − 650.
        ->and((string) $settled->remaining)->toBe('150.000')
        ->and($settled->provisional)->toBeFalse();
});

it('affiche réparations, bilan, journal, relance et sinistralité, et note une étape depuis la fiche', function () {
    $incident = journeyIncident();
    app(SettleIncident::class)->assess($incident, ['estimated_amount' => '900.000'], $this->admin);
    $order = journeyRepair($incident->fresh());
    $older = journeyIncident(['occurred_at' => '2026-06-01 10:00']);

    $page = Livewire::actingAs($this->admin)->test(ViewIncident::class, ['record' => $incident->getRouteKey()])
        ->assertSee('Réparations')->assertSee($order->number)->assertSee('Devis à saisir')
        ->assertSee('Bilan du sinistre')->assertSee('Réparations (estimation de l’expert)')
        ->assertSee('Journal des étapes')->assertSee('relance prévue le 25/03/2027')
        ->assertSee('Sinistralité du véhicule')->assertSee('2 sinistre(s) sur les 24 derniers mois.')->assertSee($older->number);

    $page->callAction('recordStep', ['kind' => 'expert_visit', 'occurred_on' => '2027-03-10', 'note' => 'Expert du cabinet Horizon'])
        ->assertHasNoActionErrors()
        ->assertSee('Passage de l\'expert')->assertSee('Expert du cabinet Horizon');

    expect(IncidentStep::query()->where('incident_id', $incident->id)->sole()->created_by)->toBe($this->admin->id);
});

it('ne montre à l\'agent que les sinistres du véhicule de ses agences (lot E9, RG-13)', function () {
    $incident = journeyIncident();
    $elsewhere = journeyIncident(['occurred_at' => '2026-06-01 10:00']);
    // Le véhicule est passé par Sousse : ce sinistre-là appartient à l'agence de Sousse.
    Incident::query()->withoutGlobalScopes()->whereKey($elsewhere->id)->update(['agency_id' => $this->sousse->id]);

    Livewire::actingAs($this->agentSfax)->test(ViewIncident::class, ['record' => $incident->getRouteKey()])
        ->assertSee('Sinistralité du véhicule')->assertSee($incident->number)->assertDontSee($elsewhere->number);
    Livewire::actingAs($this->admin)->test(ViewIncident::class, ['record' => $incident->getRouteKey()])
        ->assertSee($elsewhere->number);
});

it('ouvre une réparation depuis la fiche du sinistre', function () {
    $incident = journeyIncident();

    Livewire::actingAs($this->agentSfax)->test(ViewIncident::class, ['record' => $incident->getRouteKey()])
        ->callAction('openRepair', [
            'supplier_id' => $this->garage->id, 'planned_start_at' => '2027-03-15 08:00', 'planned_end_at' => '2027-03-18 18:00',
            'description' => 'Remplacement de l\'aile avant gauche',
        ])
        ->assertHasNoActionErrors();

    $order = MaintenanceOrder::query()->withoutGlobalScopes()->sole();
    expect($order->incident_id)->toBe($incident->id)
        ->and($order->supplier_id)->toBe($this->garage->id)
        ->and($incident->fresh()->status)->toBe(IncidentStatus::Open);
});

function journeySignature(): string
{
    $image = imagecreatetruecolor(200, 80);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
    imageline($image, 5, 70, 190, 10, (int) imagecolorallocate($image, 0, 0, 0));
    ob_start();
    imagepng($image);

    return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
}

it('date chaque étape du sinistre sur la frise et marque « sans objet » une étape sautée (lot C1)', function () {
    $incident = journeyIncident();
    expect(progressRows(app(IncidentProgress::class)->for($incident->fresh())))->toBe([
        ['Déclaré', 'done', '10/03 10:00', null],
        ['Expertisé', 'current', null, null],
        ['Indemnisé', 'todo', null, null],
        ['Clos', 'todo', null, null],
    ]);

    CarbonImmutable::setTestNow('2027-03-12 11:30');
    app(SettleIncident::class)->assess($incident, ['estimated_amount' => '900.000'], $this->admin);
    CarbonImmutable::setTestNow('2027-03-20 16:00');
    app(SettleIncident::class)->indemnify($incident->fresh(), ['indemnified_amount' => '700.000'], $this->admin);
    expect(progressRows(app(IncidentProgress::class)->for($incident->fresh())))->toBe([
        ['Déclaré', 'done', '10/03 10:00', null],
        ['Expertisé', 'done', '12/03 11:30', null],
        ['Indemnisé', 'done', '20/03 16:00', null],
        ['Clos', 'current', null, null],
    ]);

    CarbonImmutable::setTestNow('2027-03-22 09:00');
    app(SettleIncident::class)->close($incident->fresh(), $this->admin);
    expect(progressRows(app(IncidentProgress::class)->for($incident->fresh()))[3])->toBe(['Clos', 'done', '22/03 09:00', null]);

    Livewire::actingAs($this->admin)->test(ViewIncident::class, ['record' => $incident->getRouteKey()])
        ->assertSeeHtml('aria-label="Étapes du sinistre"')->assertSee('12/03/2027')->assertSee('20/03/2027')->assertSee('22/03/2027');

    // Clos sans expertise ni indemnité : ces deux étapes sont sans objet.
    $direct = journeyIncident(['occurred_at' => '2027-03-21 08:00']);
    app(SettleIncident::class)->close($direct, $this->admin);
    expect(progressRows(app(IncidentProgress::class)->for($direct->fresh())))->toBe([
        ['Déclaré', 'done', '22/03 09:00', null],
        ['Expertisé', 'skipped', null, null],
        ['Indemnisé', 'skipped', null, null],
        ['Clos', 'done', '22/03 09:00', null],
    ]);

    // Journal d'audit purgé (Q77) : l'indemnité montre que les étapes ont eu lieu, sans leur date.
    Activity::query()->where('subject_type', $incident->getMorphClass())->where('subject_id', $incident->id)->delete();
    expect(progressRows(app(IncidentProgress::class)->for($incident->fresh())))->toBe([
        ['Déclaré', 'done', '10/03 10:00', null],
        ['Expertisé', 'done', null, null],
        ['Indemnisé', 'done', null, null],
        ['Clos', 'done', '22/03 09:00', null],
    ]);
});

/**
 * @return list<array{string, string, string, list<string>}> pièce, état, note, sources
 */
function journeyPieces(Incident $incident): array
{
    return array_map(fn (array $piece): array => [$piece['key'], $piece['state'], $piece['note'], array_column($piece['sources'], 'type')],
        app(IncidentPieces::class)->for($incident->fresh()));
}

it('coche les pièces du dossier au fil des étapes du sinistre (lot C3)', function () {
    $incident = journeyIncident();

    // À la déclaration : le constat est attendu, le devis et la facture plus tard, pas de photos sans contrat.
    expect(journeyPieces($incident))->toBe([
        ['report', IncidentPieces::MISSING, 'À joindre', []],
        ['quote', IncidentPieces::LATER, 'Attendue plus tard · à l’expertise', []],
        ['invoice', IncidentPieces::LATER, 'Attendue plus tard · à la fin de la réparation', []],
        ['photos', IncidentPieces::NOT_APPLICABLE, 'Sinistre sans contrat', []],
    ]);

    // Expertise : le devis devient attendu ; il est coché avec la pièce de l'étape « Devis reçu ».
    app(SettleIncident::class)->assess($incident, ['estimated_amount' => '900.000'], $this->admin);
    expect(journeyPieces($incident)[1])->toBe(['quote', IncidentPieces::MISSING, 'À joindre', []]);

    // Sinistre expertisé : le journal est tenu par le siège.
    app(RecordIncidentStep::class)->handle($incident->fresh(), ['kind' => 'quote_received', 'occurred_on' => '2027-03-10', 'file' => [journeyUpload()]], $this->admin);
    // Étape sans pièce : ne coche rien.
    app(RecordIncidentStep::class)->handle($incident->fresh(), ['kind' => 'repair_done', 'occurred_on' => '2027-03-10'], $this->admin);

    expect(journeyPieces($incident)[1])->toBe(['quote', IncidentPieces::PRESENT, 'Jointe', ['incident-step']])
        // Réparation terminée (étape notée) : la facture est attendue.
        ->and(journeyPieces($incident)[2])->toBe(['invoice', IncidentPieces::MISSING, 'À joindre', []]);

    // Facture saisie sur la réparation rattachée, avec son justificatif.
    $order = journeyRepair($incident->fresh());
    app(SetMaintenanceAmount::class)->handle($order, ['amount_kind' => 'invoice', 'amount' => '850.000', 'charge_month' => '2027-03-15', 'file' => [journeyUpload('facture.pdf')]], $this->admin);
    expect(journeyPieces($incident)[2])->toBe(['invoice', IncidentPieces::PRESENT, 'Jointe', ['maintenance-order']]);

    // Sinistre clos sans réparation : facture sans objet ; constat joint dès la déclaration.
    $closed = journeyIncident(['report_file' => [journeyUpload('constat.pdf')]]);
    app(SettleIncident::class)->close($closed, $this->admin);
    expect(journeyPieces($closed)[0])->toBe(['report', IncidentPieces::PRESENT, 'Jointe', ['incident-report']])
        ->and(journeyPieces($closed)[2])->toBe(['invoice', IncidentPieces::NOT_APPLICABLE, 'Sinistre clos sans réparation', []]);
});

it('joint d’office les photos du départ et du retour du contrat au dossier du sinistre (lot C3)', function () {
    $agent = $this->agentSfax;
    $season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $this->admin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $this->category->id, 'season_id' => $season->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '100,000']],
    ], $this->admin);
    $contract = app(OpenContract::class)->atCounter([
        'customer_id' => Customer::factory()->create(['origin_agency_id' => $this->sfax->id])->id, 'agency_id' => $this->sfax->id,
        'vehicle_id' => $this->vehicle->id, 'starts_at' => '2027-03-10 10:00', 'ends_at' => '2027-03-13 10:00',
    ], $agent);
    app(SaveContractDriver::class)->handle($contract, [
        'first_name' => 'Amel', 'last_name' => 'Trabelsi', 'license_number' => '12/345678',
        'birth_date' => '1990-01-15', 'license_issued_on' => '2010-01-15', 'license_expires_on' => '2032-01-15', 'is_primary' => true,
    ], $agent);
    $inspections = app(RecordInspection::class);
    $departure = $inspections->open($contract, InspectionType::Departure, $agent);
    $inspections->update($departure, ['mileage' => 42100, 'fuel_eighths' => 8], $agent);
    $front = $inspections->addPhoto($departure, journeyPhoto(), $agent, 'Avant');
    $inspections->addPhoto($departure, journeyPhoto(), $agent, 'Arrière');
    $inspections->sign($departure, journeySignature(), $agent);
    app(StartRental::class)->handle($contract, $agent);
    CarbonImmutable::setTestNow('2027-03-13 10:00');
    $return = $inspections->open($contract->fresh(), InspectionType::Return, $agent);
    $back = $inspections->addPhoto($return, journeyPhoto(), $agent, 'Avant');

    $incident = journeyIncident(['contract_id' => $contract->id, 'occurred_at' => '2027-03-12 18:00']);

    expect(journeyPieces($incident)[3])->toBe(['photos', IncidentPieces::PRESENT, 'Jointes d’office : 2 au départ, 1 au retour', ['contract-photos']]);

    $this->actingAs($this->admin);
    Livewire::test(ViewIncident::class, ['record' => $incident->getRouteKey()])
        ->assertSee('Pièces du dossier')
        ->assertSee('Photos de l’état des lieux du contrat')
        ->assertSee(route('filament.admin.private-files.inspection-photo', ['photo' => $front->id]), false)
        ->assertSee(route('filament.admin.private-files.inspection-photo', ['photo' => $back->id]), false)
        ->assertSee(route('filament.admin.documents.photo-file', ['contract' => $contract->id]), false)
        ->assertSee('Jointes d’office : 2 au départ, 1 au retour');
});

function journeyPhoto(): string
{
    $image = imagecreatetruecolor(400, 300);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 30, 120, 130));
    ob_start();
    imagejpeg($image);
    $path = PrivateFiles::UPLOAD_DIRECTORY.'/'.uniqid('photo', true).'.jpg';
    Storage::disk(PrivateFiles::DISK)->put($path, (string) ob_get_clean());

    return $path;
}

/**
 * Contrat de Sfax restitué le 13/03 (relecture du lot C3) : photos « Avant » au départ et au
 * retour si demandé, dommage nouveau au retour et son dossier de dommage, avec les pièces voulues.
 *
 * @param  list<DamageDocumentKind>  $documents
 * @return array{contract: Contract, file: DamageFile, photos: list<InspectionPhoto>, documents: list<DamageFileDocument>}
 */
function journeyDossier(bool $photos = true, array $documents = []): array
{
    $agent = test()->agentSfax;
    $season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], test()->admin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => test()->category->id, 'season_id' => $season->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '100,000']],
    ], test()->admin);
    $contract = app(OpenContract::class)->atCounter([
        'customer_id' => Customer::factory()->create(['origin_agency_id' => test()->sfax->id])->id, 'agency_id' => test()->sfax->id,
        'vehicle_id' => test()->vehicle->id, 'starts_at' => '2027-03-10 10:00', 'ends_at' => '2027-03-13 10:00',
    ], $agent);
    app(SaveContractDriver::class)->handle($contract, [
        'first_name' => 'Amel', 'last_name' => 'Trabelsi', 'license_number' => '12/345678',
        'birth_date' => '1990-01-15', 'license_issued_on' => '2010-01-15', 'license_expires_on' => '2032-01-15', 'is_primary' => true,
    ], $agent);
    $inspections = app(RecordInspection::class);
    $taken = [];
    $departure = $inspections->open($contract, InspectionType::Departure, $agent);
    $inspections->update($departure, ['mileage' => 42100, 'fuel_eighths' => 8], $agent);
    if ($photos) {
        $taken[] = $inspections->addPhoto($departure, journeyPhoto(), $agent, 'Avant');
    }
    $inspections->sign($departure, journeySignature(), $agent);
    app(StartRental::class)->handle($contract, $agent);

    CarbonImmutable::setTestNow('2027-03-13 10:00');
    $return = $inspections->open($contract->fresh(), InspectionType::Return, $agent);
    $inspections->update($return, ['mileage' => 42500, 'fuel_eighths' => 8], $agent);
    if ($photos) {
        $taken[] = $inspections->addPhoto($return, journeyPhoto(), $agent, 'Avant');
    }
    $inspections->sign($return, journeySignature(), $agent);
    $damage = $inspections->addDamage($return, ['zone' => 'front_left', 'x' => '10', 'y' => '30', 'description' => 'Aile enfoncée', 'severity' => 'major'], $agent);
    app(RegisterReturn::class)->handle($contract->fresh(), ['damage_amounts' => [$damage->id => '650,000']], $agent);
    $file = app(ManageDamageFile::class)->open($contract->fresh(), $damage->id, $agent);
    $attached = array_map(fn (DamageDocumentKind $kind): DamageFileDocument => app(ManageDamageFile::class)->attach($file, $kind, journeyUpload($kind->value.'.pdf'), $agent), $documents);

    return ['contract' => $contract->fresh(), 'file' => $file, 'photos' => $taken, 'documents' => $attached];
}

/**
 * Sinistre de Sfax rattaché au contrat et au dossier de dommage de journeyDossier(), expertisé,
 * avec une réparation rattachée dont la facture est saisie avec son justificatif.
 *
 * @return array{incident: Incident, order: MaintenanceOrder, contract: Contract, photos: list<InspectionPhoto>, documents: list<DamageFileDocument>}
 */
function journeyLinkedIncident(): array
{
    $dossier = journeyDossier(true, [DamageDocumentKind::Report]);
    $incident = journeyIncident(['contract_id' => $dossier['contract']->id, 'damage_file_id' => $dossier['file']->id, 'occurred_at' => '2027-03-12 18:00']);
    app(SettleIncident::class)->assess($incident, ['estimated_amount' => '900.000'], test()->admin);
    $order = journeyRepair($incident->fresh());
    app(SetMaintenanceAmount::class)->handle($order, ['amount_kind' => 'invoice', 'amount' => '850.000', 'charge_month' => '2027-03-15', 'file' => [journeyUpload('facture.pdf')]], test()->admin);

    return ['incident' => $incident->fresh(), 'order' => $order->fresh()] + $dossier;
}

/**
 * Liens de la fiche par pièce, tels que la page les prépare pour l'utilisateur connecté.
 *
 * @return array<string, list<string|null>>
 */
function journeyLinks(ViewIncident $page): array
{
    $links = [];
    foreach ($page->pieces() as $index => $piece) {
        $links[['report', 'quote', 'invoice', 'photos'][$index]] = array_column($piece['links'], 'url');
    }

    return $links;
}

it('ne donne à l’agent du sinistre aucun lien vers les pièces d’un contrat ou d’une réparation d’une autre agence (relecture C3)', function () {
    $linked = journeyLinkedIncident();
    // Le contrat (donc son dossier de dommage) et la réparation relèvent de Sousse ; le sinistre reste à Sfax.
    Contract::query()->withoutGlobalScopes()->whereKey($linked['contract']->id)->update(['agency_id' => $this->sousse->id]);
    MaintenanceOrder::query()->withoutGlobalScopes()->whereKey($linked['order']->id)->update(['agency_id' => $this->sousse->id]);
    $hidden = [
        route('filament.admin.private-files.inspection-photo', ['photo' => $linked['photos'][0]->id]),
        route('filament.admin.private-files.inspection-photo', ['photo' => $linked['photos'][1]->id]),
        route('filament.admin.documents.photo-file', ['contract' => $linked['contract']->id]),
        route('filament.admin.private-files.damage-document', ['document' => $linked['documents'][0]->id]),
        route('filament.admin.private-files.maintenance-order', ['order' => $linked['order']->id]),
    ];

    $agentPage = Livewire::actingAs($this->agentSfax)->test(ViewIncident::class, ['record' => $linked['incident']->getRouteKey()])
        ->assertSee('Pièces du dossier')->assertDontSee('Photos de l’état des lieux du contrat');
    foreach ($hidden as $url) {
        $agentPage->assertDontSee($url, false);
    }
    $page = $agentPage->instance();
    expect($page->contractPhotos())->toBeNull()
        ->and(journeyLinks($page))->toBe(['report' => [null], 'quote' => [], 'invoice' => [null], 'photos' => [null]])
        // Les pièces restent indiquées jointes, nommées sans lien.
        ->and(array_column($page->pieces(), 'note'))->toBe(['Jointe', 'À joindre', 'Jointe', 'Jointes d’office : 1 au départ, 1 au retour']);

    // Le siège voit tout.
    $adminPage = Livewire::actingAs($this->admin)->test(ViewIncident::class, ['record' => $linked['incident']->getRouteKey()]);
    foreach ($hidden as $url) {
        $adminPage->assertSee($url, false);
    }
});

it('donne à l’agent de l’agence du contrat les liens vers les photos, le dossier de dommage et la réparation (relecture C3)', function () {
    $linked = journeyLinkedIncident();

    $agentPage = Livewire::actingAs($this->agentSfax)->test(ViewIncident::class, ['record' => $linked['incident']->getRouteKey()])
        ->assertSee('Photos de l’état des lieux du contrat')
        ->assertSee(route('filament.admin.private-files.inspection-photo', ['photo' => $linked['photos'][0]->id]), false)
        ->assertSee(route('filament.admin.private-files.inspection-photo', ['photo' => $linked['photos'][1]->id]), false)
        ->assertSee(route('filament.admin.documents.photo-file', ['contract' => $linked['contract']->id]), false);
    $page = $agentPage->instance();

    expect($page->contractPhotos())->not->toBeNull()
        ->and(journeyLinks($page))->toBe([
            'report' => [route('filament.admin.private-files.damage-document', ['document' => $linked['documents'][0]->id])],
            'quote' => [],
            'invoice' => [route('filament.admin.private-files.maintenance-order', ['order' => $linked['order']->id])],
            'photos' => [ContractResource::getUrl('photos', ['record' => $linked['contract']])],
        ]);
});

it('coche constat, devis et facture joints au dossier de dommage rattaché, avec leur lien (relecture C3)', function () {
    $dossier = journeyDossier(false, [DamageDocumentKind::Report, DamageDocumentKind::Quote, DamageDocumentKind::RepairInvoice]);
    $incident = journeyIncident(['contract_id' => $dossier['contract']->id, 'damage_file_id' => $dossier['file']->id, 'occurred_at' => '2027-03-12 18:00']);

    expect(array_slice(journeyPieces($incident), 0, 3))->toBe([
        ['report', IncidentPieces::PRESENT, 'Jointe', ['damage-document']],
        ['quote', IncidentPieces::PRESENT, 'Jointe', ['damage-document']],
        ['invoice', IncidentPieces::PRESENT, 'Jointe', ['damage-document']],
    ]);

    $page = Livewire::actingAs($this->admin)->test(ViewIncident::class, ['record' => $incident->getRouteKey()]);
    $urls = array_map(fn (DamageFileDocument $document): string => route('filament.admin.private-files.damage-document', ['document' => $document->id]), $dossier['documents']);
    foreach ($urls as $url) {
        $page->assertSee($url, false);
    }
    expect(journeyLinks($page->instance()))->toMatchArray(['report' => [$urls[0]], 'quote' => [$urls[1]], 'invoice' => [$urls[2]]]);
});

it('coche le devis d’une réparation rattachée et la facture de l’étape « Réparation terminée » (relecture C3)', function () {
    $incident = journeyIncident();
    $order = journeyRepair($incident);
    app(SetMaintenanceAmount::class)->handle($order, ['amount_kind' => 'quote', 'amount' => '800.000', 'charge_month' => '2027-03-15', 'file' => [journeyUpload()]], $this->admin);
    app(RecordIncidentStep::class)->handle($incident->fresh(), ['kind' => 'repair_done', 'occurred_on' => '2027-03-10', 'file' => [journeyUpload('facture.pdf')]], $this->agentSfax);
    $step = IncidentStep::query()->where('incident_id', $incident->id)->sole();

    expect(journeyPieces($incident)[1])->toBe(['quote', IncidentPieces::PRESENT, 'Jointe', ['maintenance-order']])
        ->and(journeyPieces($incident)[2])->toBe(['invoice', IncidentPieces::PRESENT, 'Jointe', ['incident-step']]);

    $page = Livewire::actingAs($this->admin)->test(ViewIncident::class, ['record' => $incident->getRouteKey()])->instance();
    expect(journeyLinks($page))->toMatchArray([
        'quote' => [route('filament.admin.private-files.maintenance-order', ['order' => $order->id])],
        'invoice' => [route('filament.admin.private-files.incident-step', ['step' => $step->id])],
    ]);
});

it('ignore une réparation annulée, compte deux sources et demande le devis d’une réparation ouverte (relecture C3)', function () {
    // Réparation ouverte sur un sinistre encore ouvert : le devis est attendu.
    $open = journeyIncident();
    journeyRepair($open);
    expect(journeyPieces($open)[1])->toBe(['quote', IncidentPieces::MISSING, 'À joindre', []]);

    // Réparation annulée, même avec sa facture : rien de coché, ni devis ni facture attendus.
    $cancelled = journeyIncident(['occurred_at' => '2027-03-09 08:00']);
    $order = journeyRepair($cancelled, ['planned_start_at' => '2027-03-20 08:00', 'planned_end_at' => '2027-03-22 18:00']);
    app(SetMaintenanceAmount::class)->handle($order, ['amount_kind' => 'invoice', 'amount' => '850.000', 'charge_month' => '2027-03-15', 'file' => [journeyUpload('facture.pdf')]], $this->admin);
    app(CancelMaintenanceOrder::class)->handle($order->fresh(), 'Garage indisponible, réparation reportée', $this->admin);
    expect(journeyPieces($cancelled)[1])->toBe(['quote', IncidentPieces::LATER, 'Attendue plus tard · à l’expertise', []])
        ->and(journeyPieces($cancelled)[2])->toBe(['invoice', IncidentPieces::LATER, 'Attendue plus tard · à la fin de la réparation', []]);

    // Clos avec seulement cette réparation annulée : facture sans objet.
    app(SettleIncident::class)->close($cancelled->fresh(), $this->admin);
    expect(journeyPieces($cancelled)[2])->toBe(['invoice', IncidentPieces::NOT_APPLICABLE, 'Sinistre clos sans réparation', []]);

    // Deux sources pour le devis : étape « Devis reçu » avec pièce et devis saisi sur la réparation.
    $twice = journeyIncident(['occurred_at' => '2027-03-08 08:00']);
    $repair = journeyRepair($twice, ['planned_start_at' => '2027-03-25 08:00', 'planned_end_at' => '2027-03-26 18:00']);
    app(RecordIncidentStep::class)->handle($twice->fresh(), ['kind' => 'quote_received', 'occurred_on' => '2027-03-10', 'file' => [journeyUpload()]], $this->agentSfax);
    app(SetMaintenanceAmount::class)->handle($repair, ['amount_kind' => 'quote', 'amount' => '800.000', 'charge_month' => '2027-03-15', 'file' => [journeyUpload('devis-garage.pdf')]], $this->admin);
    expect(journeyPieces($twice)[1])->toBe(['quote', IncidentPieces::PRESENT, '2 pièces jointes', ['incident-step', 'maintenance-order']]);
});

it('demande les photos d’un contrat qui n’en a pas, sans lien (relecture C3)', function () {
    $dossier = journeyDossier(false);
    $incident = journeyIncident(['contract_id' => $dossier['contract']->id, 'occurred_at' => '2027-03-12 18:00']);

    expect(journeyPieces($incident)[3])->toBe(['photos', IncidentPieces::MISSING, 'Aucune photo au départ ni au retour du contrat', []]);

    $page = Livewire::actingAs($this->admin)->test(ViewIncident::class, ['record' => $incident->getRouteKey()])
        ->assertSee('Aucune photo au départ ni au retour du contrat')
        ->assertDontSee(route('filament.admin.documents.photo-file', ['contract' => $dossier['contract']->id]), false);
    expect(journeyLinks($page->instance())['photos'])->toBe([]);
});
