<?php

use App\Domain\Fleet\Financing\Actions\MarkInstallmentPaid;
use App\Domain\Fleet\Financing\Actions\SaveFinancing;
use App\Enums\FinancingMode;
use App\Enums\FinancingOutcome;
use App\Filament\Resources\VehicleFinancings\FinancingBoard;
use App\Filament\Resources\VehicleFinancings\Pages\ViewVehicleFinancing;
use App\Filament\Resources\VehicleFinancings\VehicleFinancingResource;
use App\Models\Agency;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Fiche d'un financement (BO-Leasing) : tuiles lues dans l'échéancier enregistré, conditions,
 * carte « Fin du leasing » qui ouvre la décision existante (SettleFinancing) préremplie.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-11-25 10:00');
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $lessor = Supplier::query()->create(['type' => 'leasing', 'name' => 'Société de leasing fictive', 'is_active' => true]);
    $vehicle = Vehicle::factory()->create([
        'agency_id' => $sfax->id, 'vehicle_category_id' => VehicleCategory::factory()->create()->id, 'financing_mode' => FinancingMode::Leasing,
    ])->refresh();

    $this->financing = app(SaveFinancing::class)->handle($vehicle, null, [
        'type' => 'leasing', 'supplier_id' => $lessor->id, 'reference' => 'LS-2026-001',
        'starts_on' => '2026-01-15', 'first_due_on' => '2026-02-15', 'ends_on' => '2027-01-15',
        'initial_payment_amount' => '12 000,000', 'monthly_amount_excl_tax' => '1 000,000',
        'monthly_amount_incl_tax' => '1 190,000', 'residual_value_amount' => '5 000,000', 'purchase_option_on' => '2027-01-15',
    ], $this->admin);

    foreach ($this->financing->installments()->orderBy('sequence')->limit(2)->get() as $installment) {
        app(MarkInstallmentPaid::class)->handle($installment, CarbonImmutable::parse('2026-03-01'), $this->admin);
    }
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('lit les tuiles dans l’échéancier enregistré', function (): void {
    $board = new FinancingBoard($this->financing->refresh());

    expect($board->paidCount())->toBe(2)
        ->and($board->paidExclTax()->toDecimalString())->toBe('2000.000')
        ->and($board->remainingExclTax()->toDecimalString())->toBe(number_format(($board->count() - 2) * 1000, 3, '.', ''))
        ->and($board->committedExclTax()->toDecimalString())->toBe(number_format(12000 + $board->count() * 1000, 3, '.', ''));
});

it('affiche la fiche du leasing comme la maquette', function (): void {
    $this->actingAs($this->admin)->get(VehicleFinancingResource::getUrl('view', ['record' => $this->financing]))
        ->assertOk()
        ->assertSee('Contrat de leasing LS-2026-001')
        ->assertSee('Société de leasing fictive')
        ->assertSee('Conditions du contrat')
        ->assertSee('Fin du leasing le 15/01/2027')
        ->assertSee('Lever l’option d’achat')
        ->assertSee('Restituer le véhicule')
        ->assertSee('Frise des échéances');
});

it('ouvre la décision de fin préremplie depuis la carte', function (): void {
    $this->actingAs($this->admin);

    Livewire::test(ViewVehicleFinancing::class, ['record' => $this->financing->getRouteKey()])
        ->mountAction('settle', ['outcome' => FinancingOutcome::OptionExercised->value])
        ->assertActionDataSet(['outcome' => FinancingOutcome::OptionExercised->value]);
});
