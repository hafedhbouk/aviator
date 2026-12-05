<?php

use App\Domain\Expenses\Actions\RecordExpense;
use App\Enums\ExpenseStatus;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Filament\Resources\Vehicles\Pages\ViewVehicle;
use App\Filament\Resources\Vehicles\RelationManagers\DocumentsRelationManager;
use App\Models\Agency;
use App\Models\Expense;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Phase 8, lot L6 : écran « Dépenses et fournisseurs » (BO-Depenses). Saisie par la modale,
 * doublon refusé à l'écran, annulation motivée, période et filtres, fournisseurs, dépense
 * depuis un document du véhicule ; page réservée au siège (D70).
 */

beforeEach(function () {
    Storage::fake(PrivateFiles::DISK);
    CarbonImmutable::setTestNow('2027-03-10 10:00');

    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->agentSfax = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $category = VehicleCategory::factory()->create();
    $this->vehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $category->id, 'brand' => 'Kia', 'model' => 'Sportage'])->refresh();
    $this->garage = Supplier::query()->create(['type' => 'garage', 'name' => 'Garage Ennour', 'tax_id' => '1588012/C/A/M/000', 'phone' => '+216 74 211 650', 'is_active' => true]);

    $record = app(RecordExpense::class);
    $this->march = $record->handle(['vehicle_id' => $this->vehicle->id, 'nature' => 'repair', 'supplier_id' => $this->garage->id, 'document_number' => 'FA-1',
        'spent_on' => '2027-03-02', 'amount_excl_tax' => '1180.000', 'tax_rate' => '19', 'charge_month' => '2027-03-01'], $this->admin);
    $this->february = $record->handle(['agency_id' => $this->sousse->id, 'nature' => 'other', 'document_number' => 'Q-7',
        'spent_on' => '2027-02-20', 'amount_excl_tax' => '35.000', 'tax_rate' => '0', 'charge_month' => '2027-02-01', 'description' => 'Lavage'], $this->admin);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('shows the head office the expenses of the month, the total and the suppliers; refuses the agency', function () {
    $this->actingAs($this->admin);

    Livewire::test(ListExpenses::class)
        ->assertSee('Dépenses par véhicule')
        ->assertSee('Total HT · mars 2027')
        ->assertSee("1\u{202F}180,000 DT")
        ->assertCanSeeTableRecords([$this->march])
        ->assertCanNotSeeTableRecords([$this->february])
        ->assertSee('Garage Ennour')
        ->assertSee('MF 1588012/C/A/M/000');

    $this->actingAs($this->agentSfax)->get(ExpenseResource::getUrl('index'))->assertForbidden();
});

it('switches to the quarter and filters by agency and supplier', function () {
    $this->actingAs($this->admin);

    Livewire::test(ListExpenses::class)
        ->call('setPeriod', 'quarter')
        ->assertSee('Total HT · 1ᵉʳ trimestre 2027')
        ->assertSee("1\u{202F}215,000 DT")
        ->assertCanSeeTableRecords([$this->march, $this->february])
        ->set('agency', $this->sousse->id)
        ->assertCanSeeTableRecords([$this->february])
        ->assertCanNotSeeTableRecords([$this->march])
        ->set('agency', null)
        ->set('supplier', $this->garage->id)
        ->assertCanSeeTableRecords([$this->march])
        ->assertCanNotSeeTableRecords([$this->february]);
});

it('records an expense from the modal and shows a duplicate as a refusal', function () {
    $this->actingAs($this->admin);
    $data = ['vehicle_id' => $this->vehicle->id, 'nature' => 'maintenance', 'supplier_id' => $this->garage->id, 'document_number' => 'FA-2',
        'spent_on' => '2027-03-09', 'amount_excl_tax' => '180,000', 'tax_rate' => '19', 'amount_incl_tax' => '214,200', 'charge_month' => '2027-03-09'];

    Livewire::test(ListExpenses::class)
        ->callAction('record', $data)
        ->assertHasNoActionErrors()
        ->assertNotified('Dépense enregistrée : 180,000 DT HT, imputée sur 03/2027.');

    Livewire::test(ListExpenses::class)
        ->callAction('record', $data)
        ->assertNotified('Dépense déjà enregistrée : même fournisseur, même pièce (FA-2), même taux et même montant (RG-17).');

    expect(Expense::query()->where('document_number', 'FA-2')->sole()->amount_incl_tax->toDecimalString())->toBe('214.200');
});

it('cancels an expense from the table with a reason', function () {
    $this->actingAs($this->admin);

    Livewire::test(ListExpenses::class)
        ->callTableAction('cancel', $this->march, ['reason' => 'Facture en double'])
        ->assertHasNoTableActionErrors()
        ->assertSee('Annulée : Facture en double')
        ->assertSee('Total HT · mars 2027');

    expect($this->march->refresh()->status)->toBe(ExpenseStatus::Cancelled);
});

it('creates and edits a supplier from the page', function () {
    $this->actingAs($this->admin);

    Livewire::test(ListExpenses::class)
        ->callAction('createSupplier', ['type' => 'garage', 'name' => 'Pneus Cap Bon', 'tax_id' => '1704551/D/A/M/000', 'is_active' => true])
        ->assertHasNoActionErrors()
        ->callAction('editSupplier', ['type' => 'garage', 'name' => 'Garage Ennour', 'phone' => '+216 74 000 000', 'is_active' => true], ['supplier' => $this->garage->id])
        ->assertHasNoActionErrors()
        ->assertSee('Pneus Cap Bon');

    expect($this->garage->refresh()->phone)->toBe('+216 74 000 000');
});

it('records the expense of a vehicle document from the vehicle page, once', function () {
    $document = VehicleDocument::query()->create([
        'vehicle_id' => $this->vehicle->id, 'type' => 'road_tax', 'reference' => 'VIG-2027', 'valid_from' => '2027-03-05', 'valid_until' => '2028-03-04', 'amount' => '240.000',
    ]);

    $this->actingAs($this->agentSfax);
    Livewire::test(DocumentsRelationManager::class, ['ownerRecord' => $this->vehicle, 'pageClass' => ViewVehicle::class])
        ->assertTableActionHidden('recordExpense', $document);

    $this->actingAs($this->admin);
    Livewire::test(DocumentsRelationManager::class, ['ownerRecord' => $this->vehicle, 'pageClass' => ViewVehicle::class])
        ->mountTableAction('recordExpense', $document)
        ->assertTableActionDataSet(['nature' => 'road_tax', 'document_number' => 'VIG-2027', 'amount_excl_tax' => '240,000', 'charge_month' => '2027-03-01'])
        ->setTableActionData(['tax_rate' => '0'])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors()
        ->assertSee('Dépense enregistrée (03/2027)')
        ->assertTableActionHidden('recordExpense', $document);

    expect($document->refresh()->expense?->amount_excl_tax->toDecimalString())->toBe('240.000');
});
