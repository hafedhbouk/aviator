<?php

use App\Enums\ContractStatus;
use App\Enums\VehicleStatus;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Support\Authorization\Role;
use App\Support\Ui\StatusPresenter;
use App\Support\Ui\Tone;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Listes habillées (04-tableaux-graphiques §1) : pastilles de statut avec compteurs,
 * statut glyphe + libellé, vignette du véhicule, états dérivés (C4).
 */

it('affiche les pastilles de statut avec compteurs et les statuts en pastille', function (): void {
    $sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $category = VehicleCategory::factory()->create(['name' => 'SUV compact']);
    // Statut par défaut (le statut ne s'écrit que par VehicleStatusService).
    $vehicles = Vehicle::factory()->count(2)->create(['agency_id' => $sousse->id, 'vehicle_category_id' => $category->id, 'color' => 'Rouge']);

    expect($vehicles[0]->refresh()->status)->toBe(VehicleStatus::Available);

    $this->actingAs(withTwoFactor(userWithProfile(Role::Admin)))
        ->get(VehicleResource::getUrl())
        ->assertOk()
        ->assertSee('● Disponible')
        ->assertSee('▲ En maintenance')
        ->assertSee('× Sorti du parc')
        ->assertSee('av-badge', false)
        ->assertSee('bg-success-50', false)
        ->assertSee('#B23A32', false)
        ->assertSee('Non renseignée')
        ->assertSee('+ Ajouter un véhicule');
});

it('affiche un contrat en cours dont le retour est dépassé comme « Retour en retard »', function (): void {
    CarbonImmutable::setTestNow('2027-03-10 10:00');

    $contract = new Contract(['status' => ContractStatus::Active]);
    $contract->ends_at = CarbonImmutable::parse('2027-03-09 18:00');
    $late = StatusPresenter::contract($contract);

    $contract->ends_at = CarbonImmutable::parse('2027-03-11 18:00');
    $onTime = StatusPresenter::contract($contract);

    expect([$late->label(), $late->glyph(), $late->tone()])->toBe(['Retour en retard', '!', Tone::Danger])
        ->and($onTime)->toBe(ContractStatus::Active);

    CarbonImmutable::setTestNow();
});
