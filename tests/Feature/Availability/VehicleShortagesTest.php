<?php

use App\Domain\Availability\Actions\SaveReservation;
use App\Domain\Availability\VehicleShortages;
use App\Domain\Maintenance\Actions\PlanMaintenanceOrder;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Domain\Transfers\Actions\RequestTransfer;
use App\Filament\Pages\Planning;
use App\Filament\Resources\Transfers\Pages\CreateTransfer;
use App\Filament\Resources\Transfers\TransferResource;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Settings\FleetSettings;
use App\Support\Authorization\Role;
use App\Support\Sequences\SequenceAllocator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Complément « Évolutions du parc », lot C5a (Q145) : manque de véhicules au planning. Une
 * réservation confirmée sans véhicule, prise quand un véhicule était libre (Q36), perd ce
 * véhicule (ici une intervention planifiée) : elle est signalée, avec les véhicules libres des
 * autres agences et un lien « Demander un transfert » prérempli. Affichage seul.
 */

beforeEach(function () {
    customersFoundByAllUsers();
    CarbonImmutable::setTestNow('2027-03-01 08:00');
    // Compteurs créés avant la transaction du test (SequenceAllocator::prepare), comme dans IncidentJourneyTest.
    app(SequenceAllocator::class)->prepare(PlanMaintenanceOrder::sequence());
    app(SequenceAllocator::class)->prepare(RequestTransfer::sequence());

    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->tunis = Agency::factory()->create(['code' => 'TUN', 'name' => 'Tunis']);
    $this->agentSfax = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);
    $this->garage = Supplier::query()->create(['type' => 'garage', 'name' => 'Garage Ben Salah', 'tax_id' => '1234567A', 'is_active' => true]);

    $this->category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine', 'preparation_buffer_minutes' => 60]);
    $season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $this->admin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $this->category->id, 'season_id' => $season->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '100,000']],
    ], $this->admin);

    $this->sfaxCar = shortageVehicle($this->sfax, 'Sfax');
    $this->sousseCar = shortageVehicle($this->sousse, 'Sousse');

    $customer = Customer::factory()->create(['origin_agency_id' => $this->sfax->id, 'first_name' => 'Amel', 'last_name' => 'Trabelsi']);
    // Prise quand la citadine de Sfax était libre (Q36 : pas de surréservation).
    $this->reservation = app(SaveReservation::class)->handle(null, [
        'customer_id' => $customer->id, 'agency_id' => $this->sfax->id, 'vehicle_category_id' => $this->category->id,
        'vehicle_id' => null, 'starts_at' => '2027-03-04 09:00', 'ends_at' => '2027-03-06 09:00',
    ], $this->agentSfax);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function shortageVehicle(Agency $agency, string $name, string $insuranceUntil = '2027-12-31', string $inspectionUntil = '2027-12-31'): Vehicle
{
    $vehicle = Vehicle::factory()->create(['agency_id' => $agency->id, 'vehicle_category_id' => test()->category->id, 'model' => $name])->refresh();
    foreach (['insurance' => $insuranceUntil, 'technical_inspection' => $inspectionUntil] as $type => $until) {
        VehicleDocument::query()->create(['vehicle_id' => $vehicle->id, 'type' => $type, 'valid_from' => '2027-01-01', 'valid_until' => $until]);
    }

    return $vehicle;
}

/** La citadine de Sfax part au garage pendant la réservation. */
function shortageRepair(): void
{
    app(PlanMaintenanceOrder::class)->handle([
        'vehicle_id' => test()->sfaxCar->id, 'type' => 'repair', 'supplier_id' => test()->garage->id,
        'planned_start_at' => '2027-03-03 08:00', 'planned_end_at' => '2027-03-07 18:00',
        'description' => 'Remplacement de l\'embrayage',
    ], test()->agentSfax);
}

/** @return list<string> */
function shortageNumbers(): array
{
    return array_map(fn ($shortage): string => $shortage->reservation->number, app(VehicleShortages::class)->among(Reservation::query()->withoutGlobalScopes()));
}

it('ne signale rien tant qu\'un véhicule reste libre pour la réservation', function () {
    expect(shortageNumbers())->toBe([]);
});

it('signale la réservation qui a perdu son véhicule, avec les véhicules libres des autres agences', function () {
    shortageRepair();

    $shortages = app(VehicleShortages::class)->among(Reservation::query()->withoutGlobalScopes());

    expect($shortages)->toHaveCount(1)
        ->and($shortages[0]->reservation->id)->toBe($this->reservation->id)
        ->and(array_column($shortages[0]->candidates, 'vehicle_id'))->toBe([$this->sousseCar->id])
        ->and($shortages[0]->candidates[0]['agency_name'])->toBe('Sousse')
        ->and($shortages[0]->candidates[0]['inspection_due'])->toBeFalse();
});

it('ne propose ni un véhicule sans assurance, ni un véhicule déjà demandé, ni celui dont l\'agence a besoin', function () {
    shortageRepair();
    $uninsured = shortageVehicle($this->tunis, 'Tunis sans assurance', insuranceUntil: '2027-02-28');
    $inspectionDue = shortageVehicle($this->tunis, 'Tunis visite échue', inspectionUntil: '2027-02-28');

    $candidates = app(VehicleShortages::class)->among(Reservation::query()->withoutGlobalScopes())[0]->candidates;
    expect(array_column($candidates, 'vehicle_id'))->toBe([$this->sousseCar->id, $inspectionDue->id])
        ->and($candidates[1]['inspection_due'])->toBeTrue()
        ->and(array_column($candidates, 'vehicle_id'))->not->toContain($uninsured->id);

    // Déjà demandé par une autre agence : plus proposé.
    app(RequestTransfer::class)->handle([
        'vehicle_id' => $inspectionDue->id, 'to_agency_id' => $this->sousse->id,
        'needed_on' => '2027-03-02', 'distance_km' => 270, 'reason' => 'Renfort pour Sousse',
    ], $this->agentSousse);
    // Sousse a besoin de sa seule citadine pour sa propre réservation : plus proposée.
    app(SaveReservation::class)->handle(null, [
        'customer_id' => Customer::factory()->create(['origin_agency_id' => $this->sousse->id])->id,
        'agency_id' => $this->sousse->id, 'vehicle_category_id' => $this->category->id,
        'vehicle_id' => null, 'starts_at' => '2027-03-05 09:00', 'ends_at' => '2027-03-08 09:00',
    ], $this->agentSousse);

    expect(app(VehicleShortages::class)->among(Reservation::query()->withoutGlobalScopes())[0]->candidates)->toBe([]);
});

it('suit l\'horizon réglé : au-delà, ou à 0, rien n\'est signalé', function () {
    shortageRepair();

    $settings = app(FleetSettings::class);
    // Départ le 04/03 à 09:00 : hors des 3 prochains jours depuis le 01/03 à 08:00, dans les 4.
    $settings->shortage_horizon_days = 3;
    $settings->save();
    expect(shortageNumbers())->toBe([]);

    $settings->shortage_horizon_days = 4;
    $settings->save();
    expect(shortageNumbers())->toBe([$this->reservation->number]);

    $settings->shortage_horizon_days = 0;
    $settings->save();
    expect(shortageNumbers())->toBe([]);
});

it('affiche le manque au planning de l\'agence, avec le lien de transfert prérempli, et pas aux autres agences', function () {
    shortageRepair();

    $url = TransferResource::getUrl('create', [
        'vehicle_id' => $this->sousseCar->id, 'to_agency_id' => $this->sfax->id,
        'needed_on' => '2027-03-04', 'reservation' => $this->reservation->number,
    ]);

    $this->actingAs($this->agentSfax)->get(Planning::getUrl())->assertOk()
        ->assertSee('Manque de véhicules : 1 réservation sans véhicule libre')
        ->assertSee($this->reservation->number)
        ->assertSee('libre à Sousse')
        ->assertSee(e($url), false);

    // Sousse ne voit pas la réservation de Sfax (RG-13).
    $this->actingAs($this->agentSousse)->get(Planning::getUrl())->assertOk()
        ->assertDontSee('Manque de véhicules')->assertDontSee($this->reservation->number);

    // Le lien préremplit la demande ; la demande reste contrôlée par RequestTransfer.
    $this->actingAs($this->agentSfax);
    $this->get($url)->assertOk();
    Livewire::withQueryParams(['vehicle_id' => $this->sousseCar->id, 'to_agency_id' => $this->sfax->id, 'needed_on' => '2027-03-04', 'reservation' => $this->reservation->number])
        ->test(CreateTransfer::class)
        ->assertSchemaStateSet([
            'to_agency_id' => $this->sfax->id,
            'vehicle_id' => $this->sousseCar->id,
            'needed_on' => '2027-03-04',
            'reason' => "Réservation {$this->reservation->number} sans véhicule libre (manque signalé au planning).",
        ]);
});

it('ne préremplit rien de ce que l\'utilisateur ne peut pas demander', function () {
    // L'agent de Sousse ne demande pas pour Sfax ; date passée et réservation d'une autre agence ignorées.
    $this->actingAs($this->agentSousse);
    Livewire::withQueryParams(['vehicle_id' => $this->sfaxCar->id, 'to_agency_id' => $this->sfax->id, 'needed_on' => '2027-03-04', 'reservation' => $this->reservation->number])
        ->test(CreateTransfer::class)
        ->assertSchemaStateSet(['to_agency_id' => $this->sousse->id, 'needed_on' => '2027-03-02'])
        ->assertSchemaStateSet(['vehicle_id' => null, 'reason' => null]);

    Livewire::withQueryParams(['vehicle_id' => $this->sfaxCar->id, 'to_agency_id' => $this->sousse->id, 'needed_on' => '2027-02-20', 'reservation' => $this->reservation->number])
        ->test(CreateTransfer::class)
        ->assertSchemaStateSet(['to_agency_id' => $this->sousse->id, 'vehicle_id' => $this->sfaxCar->id, 'needed_on' => '2027-03-02', 'reason' => null]);
});
