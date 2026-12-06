<?php

use App\Domain\Maintenance\Actions\DeclareIncident;
use App\Domain\Maintenance\Actions\SettleIncident;
use App\Domain\Maintenance\Actions\SetVehicleAside;
use App\Domain\Maintenance\Actions\UpdateIncident;
use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Maintenance\Immobilisations;
use App\Enums\IncidentStatus;
use App\Enums\UnavailabilityReason;
use App\Enums\VehicleStatus;
use App\Filament\Resources\Incidents\IncidentResource;
use App\Filament\Resources\Incidents\Pages\CreateIncident;
use App\Filament\Resources\Incidents\Pages\ViewIncident;
use App\Models\Agency;
use App\Models\Incident;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Models\VehicleUnavailability;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Phase 8, lot L4 : sinistres (G-06, D69, D76) et immobilisations (G-07). Déclaration
 * par l'agence sur son véhicule, refus sur un autre ; véhicule non loué « Indisponible »
 * jusqu'à l'expertise ; mise à l'écart manuelle ; jours d'immobilisation (Q102).
 * Le cas du véhicule loué (statut changé au retour) est dans ContractReturnTest.
 */

beforeEach(function () {
    customersFoundByAllUsers();
    CarbonImmutable::setTestNow('2027-03-10 10:00');
    Storage::fake(PrivateFiles::DISK);

    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->agentSfax = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);
    $this->insurer = Supplier::query()->create(['type' => 'insurer', 'name' => 'Assurances Horizon', 'is_active' => true]);
    $category = VehicleCategory::factory()->create();
    $this->vehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $category->id])->refresh();
    $this->sousseVehicle = Vehicle::factory()->create(['agency_id' => $this->sousse->id, 'vehicle_category_id' => $category->id])->refresh();

    foreach ([$this->vehicle, $this->sousseVehicle] as $vehicle) {
        VehicleDocument::query()->create(['vehicle_id' => $vehicle->id, 'type' => 'insurance', 'supplier_id' => $this->insurer->id, 'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31']);
        VehicleDocument::query()->create(['vehicle_id' => $vehicle->id, 'type' => 'technical_inspection', 'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31']);
    }
});

afterEach(fn () => CarbonImmutable::setTestNow());

function declareIncident(array $data = [], $actor = null): Incident
{
    return app(DeclareIncident::class)->handle($data + [
        'vehicle_id' => test()->vehicle->id, 'occurred_at' => '2027-03-10 09:15', 'location' => 'Sfax, parking de l\'agence',
        'description' => 'Rayure et choc sur la portière arrière, véhicule à l\'arrêt.',
    ], $actor ?? test()->agentSfax);
}

it('lets the agency declare an incident on its vehicle, numbered SN-, with the vehicle insurer', function () {
    $incident = declareIncident();

    expect($incident->number)->toBe('SN-2027-00001')
        ->and($incident->status)->toBe(IncidentStatus::Open)
        ->and($incident->agency_id)->toBe($this->sfax->id)
        ->and($incident->insurer_supplier_id)->toBe($this->insurer->id)
        ->and($incident->contract_id)->toBeNull()
        ->and($this->vehicle->refresh()->status)->toBe(VehicleStatus::Unavailable);
});

it('refuses an incident on a vehicle of another agency, an estimate from the agency and a future date', function () {
    expect(fn () => declareIncident(['vehicle_id' => $this->sousseVehicle->id]))->toThrow(MaintenanceException::class)
        ->and(fn () => declareIncident(['estimated_amount' => '500.000']))->toThrow(MaintenanceException::class)
        ->and(fn () => declareIncident(['occurred_at' => '2027-03-10 12:00']))->toThrow(MaintenanceException::class);

    expect(Incident::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and($this->sousseVehicle->refresh()->status)->toBe(VehicleStatus::Available);
});

it('keeps the vehicle unavailable until the expertise, then follows indemnity and closing', function () {
    $incident = declareIncident();
    $settle = app(SettleIncident::class);

    expect(fn () => $settle->assess($incident, ['estimated_amount' => '950.000'], $this->agentSfax))->toThrow(MaintenanceException::class);

    $settle->assess($incident, ['estimated_amount' => '950.000', 'report_reference' => 'DCL-2027-118'], $this->admin);
    expect($incident->refresh()->status)->toBe(IncidentStatus::Assessed)
        ->and($incident->estimated_amount?->toDecimalString())->toBe('950.000')
        ->and($this->vehicle->refresh()->status)->toBe(VehicleStatus::Available);

    expect(fn () => app(UpdateIncident::class)->handle($incident, ['occurred_at' => '2027-03-10 09:15', 'description' => 'Complément après expertise'], $this->agentSfax))
        ->toThrow(MaintenanceException::class);

    $settle->indemnify($incident, ['indemnified_amount' => '700.000'], $this->admin);
    $settle->close($incident, $this->admin);

    expect($incident->refresh()->status)->toBe(IncidentStatus::Closed)
        ->and($incident->indemnified_amount?->toDecimalString())->toBe('700.000')
        ->and(fn () => $settle->close($incident, $this->admin))->toThrow(MaintenanceException::class);
});

it('keeps the vehicle unavailable while another cause remains open', function () {
    $first = declareIncident();
    $aside = app(SetVehicleAside::class)->handle($this->vehicle, ['reason' => 'administrative', 'notes' => 'Carte grise en duplicata'], $this->admin);

    app(SettleIncident::class)->close($first, $this->admin);
    expect($this->vehicle->refresh()->status)->toBe(VehicleStatus::Unavailable);

    app(SetVehicleAside::class)->end($aside, $this->admin);
    expect($this->vehicle->refresh()->status)->toBe(VehicleStatus::Available)
        ->and(fn () => app(SetVehicleAside::class)->end($aside->refresh(), $this->admin))->toThrow(MaintenanceException::class);
});

it('sets a vehicle aside by the head office only, never a rented or in-maintenance one', function () {
    expect(fn () => app(SetVehicleAside::class)->handle($this->vehicle, ['reason' => 'other', 'notes' => 'Vérification'], $this->agentSfax))
        ->toThrow(MaintenanceException::class);

    $aside = app(SetVehicleAside::class)->handle($this->vehicle, ['reason' => 'other', 'notes' => 'Contrôle de la climatisation'], $this->admin);
    expect($aside->reason)->toBe(UnavailabilityReason::Other)
        ->and($this->vehicle->refresh()->status)->toBe(VehicleStatus::Unavailable);

    $this->sousseVehicle->forceFill(['status' => VehicleStatus::Maintenance])->saveQuietly();
    expect(fn () => app(SetVehicleAside::class)->handle($this->sousseVehicle, ['reason' => 'other', 'notes' => 'Vérification'], $this->admin))
        ->toThrow(MaintenanceException::class);
    expect(VehicleUnavailability::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('counts immobilisation days by reason from the status history (G-07, Q102)', function () {
    $incident = declareIncident();
    CarbonImmutable::setTestNow('2027-03-12 16:00');
    app(SettleIncident::class)->assess($incident, ['estimated_amount' => '300.000'], $this->admin);

    CarbonImmutable::setTestNow('2027-03-20 08:00');
    app(SetVehicleAside::class)->handle($this->vehicle, ['reason' => 'administrative', 'notes' => 'Duplicata de la carte grise'], $this->admin);

    CarbonImmutable::setTestNow('2027-03-21 12:00');
    $periods = app(Immobilisations::class)->between(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-04-01'), [$this->vehicle->id]);

    expect($periods)->toHaveCount(2)
        ->and($periods[0]->reason)->toBe(UnavailabilityReason::Incident)
        ->and($periods[0]->days)->toBe('3') // 10, 11 et 12 mars entamés
        ->and($periods[0]->endsAt?->toDateTimeString())->toBe('2027-03-12 16:00:00')
        ->and($periods[1]->reason)->toBe(UnavailabilityReason::Administrative)
        ->and($periods[1]->endsAt)->toBeNull()
        ->and($periods[1]->days)->toBe('2');

    config(['aviator.immobilisation.count_started_days' => false]);
    $exact = app(Immobilisations::class)->between(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-04-01'), [$this->vehicle->id]);
    expect($exact[0]->days)->toBe('2.3')
        ->and(app(Immobilisations::class)->current())->toHaveCount(1);
});

it('declares from the screen, prefilled from the vehicle, and hides another agency incident', function () {
    $other = declareIncident(['vehicle_id' => $this->sousseVehicle->id], $this->agentSousse);
    $this->actingAs($this->agentSfax);

    Livewire::withQueryParams(['vehicle' => $this->vehicle->id])
        ->test(CreateIncident::class)
        ->assertFormSet(['vehicle_id' => $this->vehicle->id, 'insurer_supplier_id' => $this->insurer->id])
        ->assertFormFieldHidden('estimated_amount')
        ->fillForm(['occurred_at' => '2027-03-10 09:00', 'description' => 'Choc à l\'arrière en marche arrière.'])
        ->call('create')
        ->assertHasNoFormErrors();

    $incident = Incident::query()->where('vehicle_id', $this->vehicle->id)->sole();

    Livewire::test(ViewIncident::class, ['record' => $incident->getRouteKey()])
        ->assertSee('Sinistre SN-2027-00002')
        ->assertActionVisible('edit')
        ->assertActionHidden('assess')
        ->assertActionHidden('close');

    $this->get(IncidentResource::getUrl('view', ['record' => $other]))->assertNotFound();

    $this->actingAs($this->admin);
    Livewire::test(ViewIncident::class, ['record' => $incident->getRouteKey()])
        ->callAction('assess', ['estimated_amount' => '1 250,500'])
        ->assertHasNoActionErrors();
    expect($incident->refresh()->estimated_amount?->toDecimalString())->toBe('1250.500');
});
