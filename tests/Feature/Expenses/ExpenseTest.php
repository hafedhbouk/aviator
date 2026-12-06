<?php

use App\Domain\Expenses\Actions\CancelExpense;
use App\Domain\Expenses\Actions\RecordExpense;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Expenses\ExpenseFromDocument;
use App\Domain\Expenses\ExpenseLedger;
use App\Domain\Expenses\ExpensePeriod;
use App\Enums\ExpenseNature;
use App\Enums\ExpenseStatus;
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

uses(RefreshDatabase::class);

/*
 * Phase 8, lot L6 : dépenses (G-04, RG-17, E18, D67, D68). TVA recopiée de la pièce, TTC
 * contrôlé, doublons, un seul mois d'imputation, annulation motivée, dépense depuis un
 * document du véhicule sans double comptage, lecture par période.
 */

beforeEach(function () {
    Storage::fake(PrivateFiles::DISK);
    CarbonImmutable::setTestNow('2027-03-10 10:00');

    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->agentSfax = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $category = VehicleCategory::factory()->create();
    $this->vehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $category->id])->refresh();
    $this->sousseVehicle = Vehicle::factory()->create(['agency_id' => $this->sousse->id, 'vehicle_category_id' => $category->id])->refresh();
    $this->garage = Supplier::query()->create(['type' => 'garage', 'name' => 'Garage Ennour', 'is_active' => true]);
    $this->insurer = Supplier::query()->create(['type' => 'insurer', 'name' => 'Assurances Salama', 'is_active' => true]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * @param  array<string, mixed>  $overrides
 */
function expenseData(array $overrides = []): array
{
    return [
        'vehicle_id' => test()->vehicle->id, 'nature' => 'repair', 'supplier_id' => test()->garage->id,
        'document_number' => 'FA-118', 'spent_on' => '2027-03-08', 'amount_excl_tax' => '250.000', 'tax_rate' => '19',
        'charge_month' => '2027-03-20', ...$overrides,
    ];
}

function expenseUpload(): string
{
    $path = PrivateFiles::UPLOAD_DIRECTORY.'/'.uniqid().'-facture.pdf';
    Storage::disk(PrivateFiles::DISK)->put($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");

    return $path;
}

it('copies the VAT of the supplier document, checks the TTC and keeps one charge month (D68, RG-17)', function () {
    $record = app(RecordExpense::class);

    $expense = $record->handle(expenseData(), $this->admin);
    expect($expense->tax_amount->toDecimalString())->toBe('47.500')
        ->and($expense->amount_incl_tax->toDecimalString())->toBe('297.500')
        ->and($expense->charge_month->toDateString())->toBe('2027-03-01')
        ->and($expense->agency_id)->toBe($this->sfax->id);

    // TVA de la pièce corrigée au millime : TTC = HT + TVA.
    $corrected = $record->handle(expenseData(['document_number' => 'FA-119', 'amount_excl_tax' => '33.333', 'tax_rate' => '7', 'tax_amount' => '2.334']), $this->admin);
    expect($corrected->tax_amount->toDecimalString())->toBe('2.334')
        ->and($corrected->amount_incl_tax->toDecimalString())->toBe('35.667');

    // TTC saisi : contrôlé.
    expect(fn () => $record->handle(expenseData(['document_number' => 'FA-120', 'amount_incl_tax' => '297.000']), $this->admin))
        ->toThrow(ExpenseException::class, 'Le TTC saisi ne correspond pas');
    expect($record->handle(expenseData(['document_number' => 'FA-121', 'amount_incl_tax' => '297.500']), $this->admin)->amount_incl_tax->toDecimalString())
        ->toBe('297.500')
        ->and(Expense::query()->count())->toBe(3);
});

it('refuses a duplicate, accepts a second rate of the same document and a new entry after cancellation', function () {
    $record = app(RecordExpense::class);
    $first = $record->handle(expenseData(), $this->admin);

    expect(fn () => $record->handle(expenseData(), $this->admin))->toThrow(ExpenseException::class, 'Dépense déjà enregistrée');

    // Pièce à deux taux : une dépense par taux, même n° de pièce.
    $record->handle(expenseData(['tax_rate' => '7']), $this->admin);

    app(CancelExpense::class)->handle($first, 'Montant HT mal saisi', $this->admin);
    $record->handle(expenseData(), $this->admin);

    expect(Expense::query()->count())->toBe(3)
        ->and(Expense::query()->where('status', ExpenseStatus::Recorded->value)->count())->toBe(2);
});

it('cancels with a reason only, never deletes, and stops counting the expense', function () {
    $expense = app(RecordExpense::class)->handle(expenseData(), $this->admin);
    $cancel = app(CancelExpense::class);
    $march = ExpensePeriod::of('month', '2027-03');

    expect(app(ExpenseLedger::class)->total($march)->toDecimalString())->toBe('250.000')
        ->and(fn () => $cancel->handle($expense, ' ', $this->admin))->toThrow(ExpenseException::class, 'Motif d\'annulation obligatoire')
        ->and(fn () => $cancel->handle($expense, 'Erreur de saisie', $this->agentSfax))->toThrow(ExpenseException::class, 'Action non autorisée');

    $cancel->handle($expense, 'Erreur de saisie', $this->admin);

    expect($expense->refresh()->status)->toBe(ExpenseStatus::Cancelled)
        ->and($expense->cancellation_reason)->toBe('Erreur de saisie')
        ->and($expense->cancelled_by)->toBe($this->admin->id)
        ->and(fn () => $cancel->handle($expense, 'Encore une fois', $this->admin))->toThrow(ExpenseException::class, 'déjà annulée')
        ->and(app(ExpenseLedger::class)->total($march)->toDecimalString())->toBe('0.000')
        ->and(Expense::query()->count())->toBe(1);
});

it('records the expense of a vehicle document once, linked to it, without counting the document amount (D67)', function () {
    $document = VehicleDocument::query()->create([
        'vehicle_id' => $this->vehicle->id, 'type' => 'insurance', 'supplier_id' => $this->insurer->id, 'reference' => 'POL-2027-55',
        'valid_from' => '2027-02-15', 'valid_until' => '2028-02-14', 'amount' => '1200.000',
    ]);

    $defaults = ExpenseFromDocument::defaults($document);
    expect($defaults)->toMatchArray([
        'vehicle_id' => $this->vehicle->id, 'nature' => ExpenseNature::Insurance->value, 'supplier_id' => $this->insurer->id,
        'document_number' => 'POL-2027-55', 'spent_on' => '2027-02-15', 'amount_excl_tax' => '1200.000', 'charge_month' => '2027-02-01',
    ]);

    $record = app(RecordExpense::class);
    $expense = $record->handle([...$defaults, 'amount_excl_tax' => '1000.000', 'tax_rate' => '0'], $this->admin, null, $document);

    expect($expense->vehicle_document_id)->toBe($document->id)
        ->and($document->refresh()->expense?->id)->toBe($expense->id)
        // Seule la dépense compte : 1 000 HT, pas les 1 200 du document.
        ->and(app(ExpenseLedger::class)->total(ExpensePeriod::of('year', '2027-02'))->toDecimalString())->toBe('1000.000');

    expect(fn () => $record->handle([...$defaults, 'document_number' => 'POL-BIS', 'tax_rate' => '0'], $this->admin, null, $document))
        ->toThrow(ExpenseException::class, 'déjà rattachée à ce document');

    // Annulée, la dépense reste liée : pas de seconde dépense du document (clé unique).
    app(CancelExpense::class)->handle($expense, 'Prime mal recopiée', $this->admin);
    expect(fn () => $record->handle([...$defaults, 'document_number' => 'POL-BIS', 'tax_rate' => '0'], $this->admin, null, $document))
        ->toThrow(ExpenseException::class, 'déjà rattachée à ce document')
        ->and(fn () => $record->handle([...$defaults, 'vehicle_id' => $this->sousseVehicle->id, 'tax_rate' => '0'], $this->admin, null, $document))
        ->toThrow(ExpenseException::class, 'véhicule du document');
});

it('refuses the agency user and stores the receipt in the expense folder', function () {
    expect(fn () => app(RecordExpense::class)->handle(expenseData(), $this->agentSfax))->toThrow(ExpenseException::class, 'saisie d\'une dépense');

    $expense = app(RecordExpense::class)->handle(expenseData(['file' => expenseUpload()]), $this->admin);

    expect($expense->file_path)->toStartWith("expenses/{$expense->id}/")
        ->and(Storage::disk(PrivateFiles::DISK)->exists((string) $expense->file_path))->toBeTrue();

    $url = route('filament.admin.private-files.expense', ['expense' => $expense->id]);
    $this->actingAs($this->admin)->get($url)->assertOk();
    $this->actingAs($this->agentSfax)->get($url)->assertNotFound();
});

it('reads a month, a quarter or a year of charge months, by agency and supplier', function () {
    $record = app(RecordExpense::class);
    $record->handle(expenseData(['document_number' => 'A', 'charge_month' => '2027-01-31', 'amount_excl_tax' => '100.000']), $this->admin);
    $record->handle(expenseData(['document_number' => 'B', 'charge_month' => '2027-03-01', 'amount_excl_tax' => '200.000']), $this->admin);
    $record->handle(expenseData(['document_number' => 'C', 'charge_month' => '2027-04-01', 'amount_excl_tax' => '400.000']), $this->admin);
    $record->handle(expenseData(['document_number' => 'D', 'vehicle_id' => $this->sousseVehicle->id, 'supplier_id' => $this->insurer->id, 'charge_month' => '2027-03-05', 'amount_excl_tax' => '800.000']), $this->admin);
    $ledger = app(ExpenseLedger::class);

    expect(ExpensePeriod::of('quarter', '2027-02')->label())->toBe('1ᵉʳ trimestre 2027')
        ->and(ExpensePeriod::of('month', 'nimporte')->from->toDateString())->toBe('2027-03-01')
        ->and($ledger->total(ExpensePeriod::of('month', '2027-03'))->toDecimalString())->toBe('1000.000')
        ->and($ledger->total(ExpensePeriod::of('quarter', '2027-02'))->toDecimalString())->toBe('1100.000')
        ->and($ledger->total(ExpensePeriod::of('year', '2027-07'))->toDecimalString())->toBe('1500.000')
        ->and($ledger->total(ExpensePeriod::of('year', '2027-07'), $this->sousse->id)->toDecimalString())->toBe('800.000')
        ->and($ledger->total(ExpensePeriod::of('year', '2027-07'), null, $this->garage->id)->toDecimalString())->toBe('700.000')
        ->and(array_map(fn ($money) => $money->toDecimalString(), $ledger->bySupplier(ExpensePeriod::of('month', '2027-03'))))
        ->toBe([$this->garage->id => '200.000', $this->insurer->id => '800.000']);
});
