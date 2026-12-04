<?php

use App\Domain\Availability\Actions\SaveReservation;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Enums\ReservationStatus;
use App\Filament\Resources\Reservations\Pages\ViewReservation;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Fiche de réservation (BO-Resa-Detail) : cartes, historique du journal d'audit,
 * annulation avec motifs en cartes qui pré-remplissent le texte (C13).
 */

beforeEach(function () {
    customersFoundByAllUsers();

    CarbonImmutable::setTestNow('2027-03-01 08:00');
    $admin = withTwoFactor(userWithProfile(Role::Admin));
    $sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $sfax->id]);
    $category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine']);
    $season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $admin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $category->id, 'season_id' => $season->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '100,000']],
    ], $admin);
    $vehicle = Vehicle::factory()->create(['agency_id' => $sfax->id, 'vehicle_category_id' => $category->id]);
    foreach (['insurance', 'technical_inspection'] as $type) {
        VehicleDocument::query()->create(['vehicle_id' => $vehicle->id, 'type' => $type, 'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31']);
    }
    $customer = Customer::factory()->create(['origin_agency_id' => $sfax->id, 'first_name' => 'Amel', 'last_name' => 'Trabelsi']);

    $this->reservation = app(SaveReservation::class)->handle(null, [
        'customer_id' => $customer->id, 'agency_id' => $sfax->id, 'vehicle_category_id' => $category->id,
        'vehicle_id' => $vehicle->id, 'starts_at' => '2027-03-03 09:00', 'ends_at' => '2027-03-05 09:00',
    ], $this->agent);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('affiche les cartes et l’historique de la réservation', function (): void {
    $this->actingAs($this->agent)->get(ReservationResource::getUrl('view', ['record' => $this->reservation]))
        ->assertOk()
        ->assertSee('Assurance et visite technique valides à la date de départ')
        ->assertSee('Période et agences')
        ->assertSee('AT')
        ->assertSee('Estimation (C-06)')
        ->assertSee('Total HT estimé')
        ->assertSee('Historique')
        ->assertSee('Créée');
});

it('pré-remplit le motif d’annulation depuis une carte', function (): void {
    $this->actingAs($this->agent);

    Livewire::test(ViewReservation::class, ['record' => $this->reservation->getRouteKey()])
        ->mountAction('cancel')
        ->fillForm(['motive' => 'duplicate'])
        ->assertActionDataSet(['reason' => 'Réservation en double'])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($this->reservation->refresh())
        ->status->toBe(ReservationStatus::Cancelled)
        ->cancellation_reason->toBe('Réservation en double');

    $this->get(ReservationResource::getUrl('view', ['record' => $this->reservation]))
        ->assertSee('Réservation annulée')
        ->assertSee('Motif : Réservation en double');
});
