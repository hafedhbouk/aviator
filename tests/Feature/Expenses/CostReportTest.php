<?php

use App\Domain\Expenses\Actions\CancelExpense;
use App\Domain\Expenses\Actions\RecordExpense;
use App\Domain\Expenses\CostReport;
use App\Domain\Expenses\CostReportExport;
use App\Domain\Expenses\ExpensePeriod;
use App\Domain\Fleet\Financing\Actions\SaveFinancing;
use App\Domain\Fleet\Financing\FinancingCharges;
use App\Domain\Fleet\VehicleStatusService;
use App\Enums\FinancingMode;
use App\Enums\VehicleStatus;
use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Models\Agency;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Settings\StatisticsSettings;
use App\Support\Authorization\Role;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;

uses(RefreshDatabase::class);

/*
 * Phase 8, lot L7 : rapports de coûts (G-08). Jeu connu de mars 2027 : un leasing (1 000 HT
 * par mois), un crédit (225 d'intérêts le premier mois), cinq dépenses enregistrées et une
 * annulée, un véhicule immobilisé. Chaque charge comptée une seule fois (D67, scénario 15).
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-10 10:00');

    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $category = VehicleCategory::factory()->create();
    $vehicle = fn (int $agency, string $brand, FinancingMode $mode): Vehicle => Vehicle::factory()->create([
        'agency_id' => $agency, 'vehicle_category_id' => $category->id, 'brand' => $brand, 'model' => 'Test', 'financing_mode' => $mode,
    ])->refresh();
    $this->leased = $vehicle($this->sfax->id, 'Tucson', FinancingMode::Leasing);
    $this->credited = $vehicle($this->sousse->id, 'Logan', FinancingMode::Credit);
    $this->idle = $vehicle($this->sfax->id, 'Clio', FinancingMode::Leasing);

    $lessor = Supplier::query()->create(['type' => 'leasing_company', 'name' => 'Leasing fictif', 'is_active' => true]);
    $bank = Supplier::query()->create(['type' => 'bank', 'name' => 'Banque fictive', 'is_active' => true]);
    $this->garage = Supplier::query()->create(['type' => 'garage', 'name' => 'Garage Ennour', 'is_active' => true]);

    $save = app(SaveFinancing::class);
    $save->handle($this->leased, null, [
        'type' => 'leasing', 'supplier_id' => $lessor->id, 'reference' => 'LS-1', 'starts_on' => '2027-02-15', 'first_due_on' => '2027-03-15',
        'ends_on' => '2030-02-15', 'monthly_amount_excl_tax' => '1 000,000', 'monthly_amount_incl_tax' => '1 190,000',
    ], $this->admin);
    $save->handle($this->credited, null, [
        'type' => 'credit', 'supplier_id' => $bank->id, 'reference' => 'CR-1', 'starts_on' => '2027-02-01', 'first_due_on' => '2027-03-01',
        'principal_amount' => '30 000,000', 'interest_rate' => '9', 'installments_count' => '36',
    ], $this->admin);

    $record = app(RecordExpense::class);
    $expense = fn (array $data) => $record->handle([
        'supplier_id' => $this->garage->id, 'spent_on' => '2027-03-05', 'tax_rate' => '19', 'charge_month' => '2027-03-01', ...$data,
    ], $this->admin);
    $expense(['vehicle_id' => $this->leased->id, 'nature' => 'repair', 'document_number' => 'F1', 'amount_excl_tax' => '300.000']);
    $expense(['vehicle_id' => $this->leased->id, 'nature' => 'insurance', 'document_number' => 'F2', 'amount_excl_tax' => '200.000']);
    $expense(['vehicle_id' => $this->credited->id, 'nature' => 'maintenance', 'document_number' => 'F3', 'amount_excl_tax' => '100.000']);
    $expense(['vehicle_id' => $this->credited->id, 'nature' => 'uncovered_incident', 'document_number' => 'F4', 'amount_excl_tax' => '70.000']);
    $expense(['agency_id' => $this->sfax->id, 'nature' => 'other', 'supplier_id' => null, 'document_number' => 'F5', 'amount_excl_tax' => '40.000']);
    app(CancelExpense::class)->handle($expense(['vehicle_id' => $this->leased->id, 'nature' => 'repair', 'document_number' => 'F6', 'amount_excl_tax' => '999.000']), 'Doublon de saisie', $this->admin);

    CarbonImmutable::setTestNow('2027-03-08 10:00');
    app(VehicleStatusService::class)->transition($this->idle, VehicleStatus::Maintenance, actor: $this->admin, reason: 'Vidange');
    CarbonImmutable::setTestNow('2027-03-10 10:00');
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('totals the month by nature, financing included once (scénario 15)', function () {
    $report = app(CostReport::class)->build(ExpensePeriod::of('month', '2027-03'));
    $natures = array_map(fn (array $row): array => [$row['amount']->toDecimalString(), $row['percent']], array_column($report['natures'], null, 'key'));

    expect($report['total']->toDecimalString())->toBe('1935.000')
        ->and($natures)->toBe([
            'leasing' => ['1000.000', 52], 'credit' => ['225.000', 12], 'repairs' => ['300.000', 16], 'insurance' => ['200.000', 10],
            'maintenance' => ['100.000', 5], 'incidents' => ['70.000', 4], 'other' => ['40.000', 2],
        ])
        ->and($report['unassigned']->toDecimalString())->toBe('40.000')
        // Même règle que les statistiques : les financements de mars, lus par FinancingCharges.
        ->and(array_map(fn ($money) => $money->toDecimalString(), app(FinancingCharges::class)->forMonth(CarbonImmutable::parse('2027-03-01'))))
        ->toBe([$this->leased->id => '1000.000', $this->credited->id => '225.000']);
});

it('ranks the vehicles by total cost, with their immobilisation days', function () {
    $report = app(CostReport::class)->build(ExpensePeriod::of('month', '2027-03'));
    $rows = array_map(fn (array $row): array => [
        $row['vehicle']->brand, $row['financing']->toDecimalString(), $row['maintenance']->toDecimalString(), $row['repairs']->toDecimalString(),
        $row['insurance']->toDecimalString(), $row['other']->toDecimalString(), $row['days'], $row['total']->toDecimalString(), $row['alert'],
    ], $report['vehicles']);

    expect($rows)->toBe([
        ['Tucson', '1000.000', '0.000', '300.000', '200.000', '0.000', '0', '1500.000', false],
        ['Logan', '225.000', '100.000', '70.000', '0.000', '0.000', '0', '395.000', false],
        ['Clio', '0.000', '0.000', '0.000', '0.000', '0.000', '3', '0.000', false],
    ]);

    // Sur l'année : les dix loyers imputés de mars à décembre 2027, chacun une fois.
    $year = app(CostReport::class)->build(ExpensePeriod::of('year', '2027-03'));
    expect($year['natures'][0]['amount']->toDecimalString())->toBe('10000.000');
});

it('filters by agency and by supplier, and flags repairs above the I-10 threshold only when it is set', function () {
    $sousse = app(CostReport::class)->build(ExpensePeriod::of('month', '2027-03'), $this->sousse->id);
    $garage = app(CostReport::class)->build(ExpensePeriod::of('month', '2027-03'), null, $this->garage->id);

    expect($sousse['total']->toDecimalString())->toBe('395.000')
        ->and(array_map(fn (array $row): string => $row['vehicle']->brand, $sousse['vehicles']))->toBe(['Logan'])
        ->and($garage['total']->toDecimalString())->toBe('670.000');

    $settings = app(StatisticsSettings::class);
    $settings->repair_alert_threshold = '250';
    $settings->save();
    $flagged = app(CostReport::class)->build(ExpensePeriod::of('month', '2027-03'));

    expect(array_map(fn (array $row): bool => $row['alert'], $flagged['vehicles']))->toBe([true, false, false]);
});

it('exports the report to Excel for the head office only', function () {
    $file = app(CostReportExport::class)->export($this->admin, ExpensePeriod::of('month', '2027-03'));

    $reader = new Reader;
    $reader->open($file['path']);
    $sheets = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        $rows = [];
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
        $sheets[$sheet->getName()] = $rows;
    }
    $reader->close();
    unlink($file['path']);

    expect(array_keys($sheets))->toBe(['Par nature', 'Par véhicule', 'Dépenses'])
        ->and($sheets['Par nature'][3])->toBe(['Loyers de leasing', '1000.000', 52])
        ->and(end($sheets['Par nature']))->toBe(['dont frais sans véhicule', '40.000'])
        ->and($sheets['Par véhicule'][1][0])->toContain('Tucson')
        ->and($sheets['Par véhicule'][1][8])->toBe('1500.000')
        ->and($sheets['Dépenses'])->toHaveCount(7)
        ->and($file['name'])->toStartWith('rapport-couts-2027-03-month-');

    $agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    expect(fn () => app(CostReportExport::class)->export($agent, ExpensePeriod::of('month', '2027-03')))->toThrow(AuthorizationException::class);
});

it('shows the nature bars, the vehicle table and the export on the expenses page', function () {
    $this->actingAs($this->admin);

    Livewire::test(ListExpenses::class)
        ->assertSee("Total HT · mars 2027 <span class=\"ms-1\">1\u{202F}935,000 DT</span>", escape: false)
        ->assertSeeInOrder(['Par nature · mars 2027', 'Loyers de leasing', "1\u{202F}000,000 DT", '52 %', 'Intérêts de crédit', '225,000 DT'])
        ->assertSeeInOrder(['Par véhicule · coût total (G-08)', 'Tucson Test', "1\u{202F}500,000 DT", 'Logan Test', '395,000 DT', 'Clio Test', '3 j'])
        ->assertSee('dont 40,000 DT de frais d\'agence sans véhicule', escape: false)
        ->assertDontSee('au-dessus du seuil de 12 mois')
        ->callAction('exportReport')
        ->assertFileDownloaded();
});

it('keeps a transferred vehicle in the agency report for that agency expenses, its financing staying with its new agency', function () {
    $this->leased->forceFill(['current_agency_id' => $this->sousse->id])->save();

    $sfax = app(CostReport::class)->build(ExpensePeriod::of('month', '2027-03'), $this->sfax->id);
    $tucson = collect($sfax['vehicles'])->first(fn (array $row): bool => $row['vehicle']->brand === 'Tucson');
    $perVehicle = collect($sfax['vehicles'])->reduce(fn (Money $sum, array $row): Money => $sum->plus($row['total']), Money::zero());

    expect($tucson)->not->toBeNull()
        ->and($tucson['repairs']->toDecimalString())->toBe('300.000')
        ->and($tucson['financing']->toDecimalString())->toBe('0.000')
        ->and($perVehicle->plus($sfax['unassigned'])->toDecimalString())->toBe($sfax['total']->toDecimalString());
});
