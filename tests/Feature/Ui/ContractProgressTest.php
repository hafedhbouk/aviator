<?php

use App\Enums\ContractStatus;
use App\Filament\Resources\Contracts\ContractProgress;
use App\Filament\Resources\Contracts\ContractResource;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Barre des 7 étapes du contrat en brouillon (BO-Contrat-Wizard, décision C15) : lue dans
 * l'état du contrat, sans modifier le parcours ; absente une fois le contrat démarré.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-10 08:30');
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $customer = Customer::factory()->create(['origin_agency_id' => $this->sfax->id, 'first_name' => 'Sami', 'last_name' => 'Jaziri']);
    $vehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => VehicleCategory::factory()->create()->id]);

    $this->contract = Contract::query()->create([
        'number' => 'CTR-2027-00021', 'agency_id' => $this->sfax->id, 'return_agency_id' => $this->sfax->id, 'vehicle_id' => $vehicle->id,
        'vehicle_category_id' => $vehicle->vehicle_category_id, 'customer_id' => $customer->id, 'starts_at' => '2027-03-10 09:00',
        'ends_at' => '2027-03-12 18:00', 'status' => ContractStatus::Draft,
        'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL, 'daily_rate_amount' => '160.000',
        'rental_amount' => '480.000', 'options_amount' => '0.000', 'total_amount' => '480.000', 'quote' => [], 'deposit_expected_amount' => '1000.000',
    ]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('place en cours la première étape incomplète d’un brouillon', function (): void {
    $states = array_column(ContractProgress::steps($this->contract), 'state');

    // Client fait, conducteur principal absent (en cours), caution et état des lieux à venir.
    expect($states)->toBe(['done', 'current', 'done', 'done', 'todo', 'done', 'todo']);
});

it('affiche la barre sur la fiche d’un brouillon', function (): void {
    $this->actingAs($this->agent)->get(ContractResource::getUrl('view', ['record' => $this->contract]))
        ->assertOk()
        ->assertSee('Étapes du contrat')
        ->assertSee('Étape 2 sur 7')
        ->assertSee('aria-current="step"', false)
        ->assertSee('Ajoutez le conducteur principal');
});

it('marque toutes les étapes faites et masque la barre après le départ', function (): void {
    $this->contract->forceFill(['status' => ContractStatus::Active, 'departed_at' => '2027-03-10 09:00'])->save();

    expect(array_unique(array_column(ContractProgress::steps($this->contract), 'state')))->toBe(['done']);

    $this->actingAs($this->agent)->get(ContractResource::getUrl('view', ['record' => $this->contract]))
        ->assertOk()
        ->assertDontSee('Étapes du contrat');
});
