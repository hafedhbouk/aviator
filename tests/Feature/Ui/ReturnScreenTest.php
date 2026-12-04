<?php

use App\Enums\ChargeNature;
use App\Enums\ContractStatus;
use App\Filament\Resources\Contracts\ContractResource;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\ContractCharge;
use App\Models\Customer;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Restitution (BO-Restitution) : comparaison, frais figés et total, caution, étapes ;
 * contrat en cours renvoyé vers l'état des lieux de retour ; portée par agence (RG-13).
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-13 10:00');
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);
    $customer = Customer::factory()->create(['origin_agency_id' => $this->sfax->id, 'first_name' => 'Sami', 'last_name' => 'Jaziri']);
    $vehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => VehicleCategory::factory()->create()->id]);

    $this->contract = Contract::query()->create([
        'number' => 'CTR-2027-00011', 'agency_id' => $this->sfax->id, 'return_agency_id' => $this->sfax->id, 'vehicle_id' => $vehicle->id,
        'vehicle_category_id' => $vehicle->vehicle_category_id, 'customer_id' => $customer->id, 'starts_at' => '2027-03-10 09:00',
        'ends_at' => '2027-03-12 18:00', 'departed_at' => '2027-03-10 09:00', 'returned_at' => '2027-03-13 09:30', 'status' => ContractStatus::Returned,
        'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL, 'daily_rate_amount' => '160.000',
        'rental_amount' => '480.000', 'options_amount' => '0.000', 'total_amount' => '480.000', 'quote' => [], 'deposit_expected_amount' => '1000.000',
    ]);
    ContractCharge::query()->create([
        'contract_id' => $this->contract->id, 'nature' => ChargeNature::LateReturn, 'label' => 'Retard de restitution',
        'quantity' => '1.000', 'unit_amount' => '160.000', 'amount' => '160.000', 'calculation' => [],
    ]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('montre la comparaison, les frais figés et les étapes de la caution', function (): void {
    $this->actingAs($this->agent)->get(ContractResource::getUrl('return', ['record' => $this->contract]))
        ->assertOk()
        ->assertSee('Restitution · CTR-2027-00011')
        ->assertSee('Comparaison départ et retour (D-06)')
        ->assertSee('après le retour prévu')
        ->assertSee('Frais calculés (D-09)')
        ->assertSee('Retard de restitution')
        ->assertSee('Total des frais HT')
        ->assertSee('160,000 DT')
        ->assertSee('facture complémentaire')
        ->assertSee('Clôturer le contrat')
        ->assertSee('Aucune caution reçue pour ce contrat.');
});

it('renvoie un contrat en cours vers l’état des lieux de retour', function (): void {
    $this->contract->forceFill(['status' => ContractStatus::Active, 'returned_at' => null])->save();

    $this->actingAs($this->agent)->get(ContractResource::getUrl('return', ['record' => $this->contract]))
        ->assertOk()
        ->assertSee('Retour pas encore enregistré')
        ->assertSee('Enregistrer le retour')
        ->assertDontSee('Clôturer le contrat');
});

it('propose la restitution depuis la fiche du contrat restitué', function (): void {
    $this->actingAs($this->agent)->get(ContractResource::getUrl('view', ['record' => $this->contract]))
        ->assertOk()
        ->assertSee('Restitution →')
        ->assertSee(ContractResource::getUrl('return', ['record' => $this->contract]), false);
});

it('n’ouvre pas la restitution d’une autre agence', function (): void {
    $this->actingAs($this->agentSousse)->get(ContractResource::getUrl('return', ['record' => $this->contract]))
        ->assertNotFound();
});
