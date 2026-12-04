<?php

use App\Domain\Rental\Actions\OpenContract;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Enums\ContractStatus;
use App\Filament\Pages\DailyMovements;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Support\Authorization\Role;
use App\Support\Sequences\SequenceAllocator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Lot UI-4c : « Aujourd'hui » (BO-Dashboard-Agence, R-Agence-Tablette). Contrats ouverts
 * par le domaine ; l'état « en cours » et le retard sont posés comme données d'affichage.
 */

beforeEach(function () {
    customersFoundByAllUsers();

    CarbonImmutable::setTestNow('2027-03-10 08:30');

    $admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);
    $category = VehicleCategory::factory()->create(['code' => 'SUV', 'name' => 'SUV']);
    $season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $admin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $category->id, 'season_id' => $season->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '160,000']],
    ], $admin);

    $vehicle = function () use ($category): Vehicle {
        $vehicle = Vehicle::factory()->create(['agency_id' => $this->sousse->id, 'vehicle_category_id' => $category->id])->refresh();
        foreach (['insurance', 'technical_inspection'] as $type) {
            VehicleDocument::query()->create(['vehicle_id' => $vehicle->id, 'type' => $type, 'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31']);
        }

        return $vehicle;
    };

    app(SequenceAllocator::class)->prepare(OpenContract::sequence());
    $customer = Customer::factory()->create(['origin_agency_id' => $this->sousse->id, 'first_name' => 'Sami', 'last_name' => 'Jaziri']);
    $this->late = app(OpenContract::class)->atCounter([
        'customer_id' => $customer->id, 'agency_id' => $this->sousse->id, 'vehicle_id' => $vehicle()->id,
        'starts_at' => '2027-03-10 09:00', 'ends_at' => '2027-03-12 09:00',
    ], $this->agent);
    $this->late->forceFill([
        'status' => ContractStatus::Active, 'starts_at' => '2027-03-07 09:00',
        'departed_at' => '2027-03-07 09:05', 'ends_at' => '2027-03-09 17:00',
    ])->save();

    $other = Customer::factory()->create(['origin_agency_id' => $this->sousse->id, 'first_name' => 'Leïla', 'last_name' => 'Gharbi']);
    $this->draft = app(OpenContract::class)->atCounter([
        'customer_id' => $other->id, 'agency_id' => $this->sousse->id, 'vehicle_id' => $vehicle()->id,
        'starts_at' => '2027-03-10 14:00', 'ends_at' => '2027-03-12 14:00',
    ], $this->agent);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('affiche le titre du jour, le retard en bandeau et les actions de ligne', function (): void {
    $this->actingAs($this->agent)->get(DailyMovements::getUrl())
        ->assertOk()
        ->assertSee('Aujourd’hui · mercredi 10 mars')
        ->assertSee('Agence de Sousse')
        ->assertSee('1 retour en retard')
        ->assertSee('Sami Jaziri')
        ->assertSee('En retard')
        ->assertSee('Enregistrer le retour')
        ->assertSee('Leïla Gharbi')
        ->assertSee('Ouvrir le brouillon')
        ->assertSee('Disponibles')
        ->assertSee('role="tab"', false)
        ->assertSee('Encaisser')
        ->assertSee('Nouveau contrat');
});

it('met les retards en tête de la liste unique de la tablette', function (): void {
    $html = $this->actingAs($this->agent)->get(DailyMovements::getUrl())->getContent();
    $list = substr($html, (int) strpos($html, 'Tous les mouvements'));

    expect(strpos($list, $this->late->number))->toBeLessThan(strpos($list, $this->draft->number));
});
