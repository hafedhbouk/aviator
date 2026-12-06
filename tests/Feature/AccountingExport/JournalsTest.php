<?php

use App\Domain\AccountingExport\Actions\GenerateJournal;
use App\Domain\AccountingExport\ExportMonth;
use App\Domain\AccountingExport\JournalRow;
use App\Domain\AccountingExport\Journals\CreditNotesJournal;
use App\Domain\AccountingExport\Journals\DepositsJournal;
use App\Domain\AccountingExport\Journals\ExpensesJournal;
use App\Domain\AccountingExport\Journals\PaymentsJournal;
use App\Domain\AccountingExport\Journals\SalesJournal;
use App\Domain\AccountingExport\JournalWriter;
use App\Domain\AccountingExport\Percent;
use App\Domain\Billing\Actions\CreateCreditNote;
use App\Domain\Billing\Actions\IssueInvoice;
use App\Domain\Billing\Actions\ValidateInvoice;
use App\Domain\Billing\Cash\CashRegister;
use App\Domain\Billing\Deposits\DepositDesk;
use App\Domain\Billing\Payments\RecordPayment;
use App\Domain\Expenses\Actions\RecordExpense;
use App\Enums\AccountingJournal;
use App\Enums\ContractStatus;
use App\Enums\ExportFormat;
use App\Enums\ExportPeriodStatus;
use App\Enums\InvoiceLineNature;
use App\Enums\InvoiceType;
use App\Models\Agency;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\ExportFile;
use App\Models\ExportPeriod;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\PaymentMethod;
use App\Models\Supplier;
use App\Models\TaxCode;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Settings\ExportSettings;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\FiscalReferenceSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/*
 * Phase 8, lot L8 : journaux comptables (référentiel v1.0 §9, D71 à D75). Mois de mars 2027
 * à Sfax : facture de la §5 (location, GPS, siège enfant, timbre), avoir partiel, virement
 * imputé en partie (acompte), caution reçue puis restituée, dépense ; facture de Sousse
 * pour la portée. Colonnes du référentiel, une ligne par taux, identifiants stables, aucune
 * coordonnée de client, même SHA-256 à la régénération.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-10 09:00');
    Storage::fake(PrivateFiles::DISK);
    $this->seed(FiscalReferenceSeeder::class);
    $this->seed(PaymentMethodSeeder::class);
    PaymentMethod::query()->update(['is_active' => true]);
    Company::query()->forceCreate(['id' => Company::SINGLETON_ID, 'legal_name' => 'Aviator SARL', 'invoice_legal_mentions' => 'Mentions de test']);

    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->customer = Customer::factory()->create(['origin_agency_id' => $this->sfax->id, 'phone' => '+216 21 333 444', 'email' => 'client@example.test']);
    $vehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => VehicleCategory::factory()->create()->id, 'plate_number' => '226 TU 3318']);
    $this->contract = Contract::query()->create([
        'number' => 'CTR-2027-00001', 'agency_id' => $this->sfax->id, 'return_agency_id' => $this->sfax->id, 'vehicle_id' => $vehicle->id,
        'vehicle_category_id' => $vehicle->vehicle_category_id, 'customer_id' => $this->customer->id, 'starts_at' => '2027-03-10 09:00',
        'ends_at' => '2027-03-13 09:00', 'departed_at' => '2027-03-10 09:00', 'status' => ContractStatus::Active,
        'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL, 'daily_rate_amount' => '100.000',
        'rental_amount' => '300.000', 'options_amount' => '0.000', 'total_amount' => '300.000', 'quote' => [], 'deposit_expected_amount' => '500.000',
    ]);
    app(CashRegister::class)->open($this->sfax, '0', $this->agent);

    // Facture de la §5 : 115,000 HT, 21,850 TVA, 1,000 timbre, 137,850 à payer.
    $this->invoice = journalInvoice($this->sfax->id, [['RENTAL', '100.000', 'Location', InvoiceLineNature::Rental], ['GPS', '10.000', 'GPS', InvoiceLineNature::Option], ['CHILD_SEAT', '5.000', 'Siège enfant', InvoiceLineNature::Option]], $this->contract->id);
    $this->sousseInvoice = journalInvoice($this->sousse->id, [['RENTAL', '200.000', 'Location', InvoiceLineNature::Rental]]);

    // Caution reçue en espèces le jour du départ (caisse ouverte).
    $desk = app(DepositDesk::class);
    $this->deposit = $desk->receive($this->contract, ['amount' => '500,000', 'payment_method_id' => journalMethod('cash')], $this->agent);

    CarbonImmutable::setTestNow('2027-03-11 10:00');
    $rental = (int) $this->invoice->lines()->where('label', 'Location')->value('id');
    $this->creditNote = app(CreateCreditNote::class)->handle($this->invoice, [$rental => '42,017'], 'Geste commercial accordé au client', $this->admin);

    $this->payment = app(RecordPayment::class)->handle([
        'agency_id' => $this->sfax->id, 'customer_id' => $this->customer->id, 'payment_method_id' => journalMethod('transfer'),
        'amount' => '200,000', 'reference' => 'VIR-778', 'bank_name' => 'Banque fictive', 'allocations' => [$this->invoice->id => '87,850'],
    ], $this->agent);

    CarbonImmutable::setTestNow('2027-03-13 10:00');
    $this->contract->forceFill(['status' => ContractStatus::Returned, 'returned_at' => now()])->save();
    $this->refund = $desk->refund($this->deposit, null, ['payment_method_id' => journalMethod('transfer'), 'reference' => 'VIR-901', 'bank_name' => 'Banque fictive'], $this->agent);

    $garage = Supplier::query()->create(['type' => 'garage', 'name' => 'Garage Ennour', 'tax_id' => '1588012/C/A/M/000', 'is_active' => true]);
    $this->expense = app(RecordExpense::class)->handle([
        'vehicle_id' => $vehicle->id, 'nature' => 'repair', 'supplier_id' => $garage->id, 'document_number' => 'FA-118', 'spent_on' => '2027-03-12',
        'amount_excl_tax' => '168.000', 'tax_rate' => '19', 'payment_method_id' => journalMethod('cheque'), 'charge_month' => '2027-03-01',
    ], $this->admin);

    CarbonImmutable::setTestNow('2027-04-02 10:00');
    $this->march = ExportMonth::of('2027-03');
});

afterEach(fn () => CarbonImmutable::setTestNow());

function journalMethod(string $code): int
{
    return (int) PaymentMethod::query()->where('code', $code)->value('id');
}

/**
 * @param  list<array{0: string, 1: string, 2: string, 3: InvoiceLineNature}>  $lines
 */
function journalInvoice(int $agencyId, array $lines, ?int $contractId = null): Invoice
{
    $invoice = Invoice::query()->create(['agency_id' => $agencyId, 'type' => InvoiceType::Invoice, 'customer_id' => test()->customer->id, 'contract_id' => $contractId]);

    foreach ($lines as $index => [$code, $amount, $label, $nature]) {
        InvoiceLine::query()->create([
            'invoice_id' => $invoice->id, 'position' => $index + 1, 'nature' => $nature, 'tax_code_id' => TaxCode::query()->where('code', $code)->value('id'),
            'label' => $label, 'quantity' => '1.000', 'unit_amount_excl_tax' => $amount, 'total_excl_tax_amount' => $amount,
        ]);
    }

    return app(IssueInvoice::class)->handle(app(ValidateInvoice::class)->handle($invoice, test()->admin), test()->admin);
}

/**
 * Lignes d'un journal sous forme lisible : identifiant => cellules mises en forme (D72).
 *
 * @param  list<JournalRow>  $rows
 * @return array<string, list<string>>
 */
function journalCells(array $rows): array
{
    $format = fn (mixed $cell): string => match (true) {
        $cell === null => '',
        $cell instanceof Money => $cell->toDecimalString(),
        $cell instanceof CarbonImmutable => $cell->format('d/m/Y'),
        $cell instanceof Percent => $cell->format(),
        default => (string) $cell,
    };
    $out = [];

    foreach ($rows as $row) {
        $out[$row->id] = array_map($format, $row->cells);
    }

    ksort($out);

    return $out;
}

it('writes one sales line per tax code and rate, plus the stamp, with the referential columns (§9.1, D71)', function () {
    $journal = app(SalesJournal::class);
    $rows = journalCells($journal->rows($this->march, $this->sfax->id));
    $id = $this->invoice->id;
    $head = ['10/03/2027', (string) $this->invoice->number, 'Sfax', 'CL-'.str_pad((string) $this->customer->id, 6, '0', STR_PAD_LEFT), $this->customer->displayName(), '', 'Particulier', 'CTR-2027-00001', '226 TU 3318'];

    expect($journal->columns())->toHaveCount(18)
        ->and(array_keys($rows))->toBe(["F-{$id}-CHILD_SEAT-19", "F-{$id}-GPS-19", "F-{$id}-RENTAL-19", "F-{$id}-TIMBRE"])
        ->and($rows["F-{$id}-RENTAL-19"])->toBe([...$head, 'Location', 'RENTAL', '100.000', '19', '19.000', '119.000', '', '137.850', 'Émise'])
        ->and($rows["F-{$id}-GPS-19"])->toBe([...$head, 'Option', 'GPS', '10.000', '19', '1.900', '11.900', '', '137.850', 'Émise'])
        ->and($rows["F-{$id}-TIMBRE"])->toBe([...$head, 'Timbre fiscal', 'TIMBRE', '', '', '', '', '1.000', '137.850', 'Émise'])
        // Avoir jamais dans les ventes (Q100) ; aucune coordonnée du client (D13).
        ->and(json_encode($rows))->not->toContain((string) $this->creditNote->number)
        ->and(json_encode($rows))->not->toContain('333 444')
        ->and(json_encode($rows))->not->toContain('client@example.test');

    // Consolidé : la facture de Sousse en plus.
    expect(array_keys(journalCells($journal->rows($this->march, null))))->toContain("F-{$this->sousseInvoice->id}-RENTAL-19")
        ->and(journalCells($journal->rows(ExportMonth::of('2027-02'), null)))->toBe([]);
});

it('writes credit notes in their own journal, one line per rate (§9.5)', function () {
    $rows = journalCells(app(CreditNotesJournal::class)->rows($this->march, $this->sfax->id));
    $note = $this->creditNote;

    expect($rows)->toBe([
        "AV-{$note->id}-RENTAL-19" => [(string) $note->number, '11/03/2027', (string) $this->invoice->number, $this->customer->displayName(), 'Sfax', 'Geste commercial accordé au client', '42.017', '7.983', '', '50.000', 'Validée'],
    ]);
});

it('writes one payment line per allocation plus the unallocated part, in TND (§9.2, E17)', function () {
    $allocation = $this->payment->allocations()->sole();
    $rows = journalCells(app(PaymentsJournal::class)->rows($this->march, $this->sfax->id));
    $cells = fn (string $invoice, string $amount): array => ['11/03/2027', $invoice, 'Sfax', $this->customer->displayName(), 'Virement', 'VIR-778', $amount, 'TND', '', 'Banque fictive'];

    expect($rows)->toBe([
        "E-{$this->payment->id}-{$allocation->id}" => $cells((string) $this->invoice->number, '87.850'),
        "E-{$this->payment->id}-NI" => $cells('', '112.150'),
    ]);
});

it('writes deposit operations apart from sales and payments (§9.3, F-07)', function () {
    $rows = journalCells(app(DepositsJournal::class)->rows($this->march, $this->sfax->id));
    $head = ['CTR-2027-00001', $this->customer->displayName(), 'Sfax', '500.000'];

    expect($rows)->toBe([
        "C-{$this->refund->id}" => ['13/03/2027', ...$head, '500.000', '', 'Virement', '', 'non', 'Restitution'],
        "C-RECU-{$this->deposit->id}" => ['10/03/2027', ...$head, '', '', 'Espèces', '', '', 'Reçue'],
    ])
        ->and(json_encode(journalCells(app(PaymentsJournal::class)->rows($this->march, null))))->not->toContain('500.000');
});

it('writes one expense line per recorded expense of the charge month (§9.4)', function () {
    $rows = journalCells(app(ExpensesJournal::class)->rows($this->march, null));

    expect($rows)->toBe([
        "D-{$this->expense->id}" => ['12/03/2027', 'FA-118', 'Garage Ennour', '1588012/C/A/M/000', 'Sfax', 'Réparations', '168.000', '19', '31.920', '199.920', 'Chèque', '226 TU 3318'],
    ]);
});

it('writes a UTF-8 CSV with BOM and the Q82 defaults, then follows the settings (D72)', function () {
    $file = app(GenerateJournal::class)->handle('2027-03', AccountingJournal::Expenses, $this->sfax->id, ExportFormat::Csv, $this->admin);
    $csv = Storage::disk(PrivateFiles::DISK)->get($file->path);

    expect($file->path)->toBe('exports/2027-03/aviator_depenses_2027-03_sfax_v1.csv')
        ->and($csv)->toStartWith("\u{FEFF}Identifiant;Date dépense;Numéro pièce;Fournisseur")
        ->and($csv)->toContain("D-{$this->expense->id};12/03/2027;FA-118;Garage Ennour;1588012/C/A/M/000;Sfax;Réparations;168,000;19;31,920;199,920;Chèque;226 TU 3318\r\n")
        ->and($file->rows_count)->toBe(1)
        ->and($file->sha256)->toBe(hash('sha256', (string) $csv))
        ->and(ExportPeriod::query()->sole()->status)->toBe(ExportPeriodStatus::Exported);

    $settings = app(ExportSettings::class);
    $settings->csv_separator = ',';
    $settings->decimal_separator = '.';
    $settings->date_format = 'Y-m-d';
    $settings->save();

    $csv = app(JournalWriter::class)->render(['Montant'], [new JournalRow('X-1', CarbonImmutable::parse('2027-03-12'), [Money::of('1250.5')])], ExportFormat::Csv, $this->march);
    expect($csv)->toBe("\u{FEFF}Identifiant,Montant\r\nX-1,1250.500\r\n");
});

it('gives the same file and SHA-256 when nothing changed, a new version otherwise (E20, D74)', function () {
    $generate = app(GenerateJournal::class);

    foreach ([ExportFormat::Csv, ExportFormat::Xlsx] as $format) {
        $first = $generate->handle('2027-03', AccountingJournal::Sales, null, $format, $this->admin);
        CarbonImmutable::setTestNow('2027-04-03 15:47');
        $again = $generate->handle('2027-03', AccountingJournal::Sales, null, $format, $this->admin);
        // Rendu direct, une heure plus tard : mêmes octets, même empreinte.
        CarbonImmutable::setTestNow('2027-04-03 16:47');
        $bytes = app(JournalWriter::class)->render(app(SalesJournal::class)->columns(), app(SalesJournal::class)->rows($this->march, null), $format, $this->march);

        expect($again->id)->toBe($first->id)
            ->and($first->version)->toBe(1)
            ->and(hash('sha256', $bytes))->toBe($first->sha256)
            ->and($first->rows_count)->toBe(6); // Sfax : 3 taux + timbre ; Sousse : 1 taux + timbre.
    }

    // Une dépense de plus dans le mois : nouvelle version, l'ancienne est conservée.
    $first = $generate->handle('2027-03', AccountingJournal::Expenses, null, ExportFormat::Csv, $this->admin);
    app(RecordExpense::class)->handle(['agency_id' => $this->sfax->id, 'nature' => 'other', 'spent_on' => '2027-03-30', 'amount_excl_tax' => '20', 'tax_rate' => '0', 'charge_month' => '2027-03-01'], $this->admin);
    $second = $generate->handle('2027-03', AccountingJournal::Expenses, null, ExportFormat::Csv, $this->admin);

    expect($second->version)->toBe(2)
        ->and($second->path)->toBe('exports/2027-03/aviator_depenses_2027-03_consolide_v2.csv')
        ->and($second->sha256)->not->toBe($first->sha256)
        ->and(Storage::disk(PrivateFiles::DISK)->exists($first->path))->toBeTrue()
        ->and(ExportFile::query()->where('journal', 'expenses')->count())->toBe(2);
});

it('refuses the agency user and a month to come (D75)', function () {
    expect(fn () => app(GenerateJournal::class)->handle('2027-03', AccountingJournal::Sales, $this->sfax->id, ExportFormat::Csv, $this->agent))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(GenerateJournal::class)->handle('2027-05', AccountingJournal::Sales, null, ExportFormat::Csv, $this->admin))
        ->toThrow(InvalidArgumentException::class)
        ->and(ExportFile::query()->count())->toBe(0);
});

it('neutralizes free text starting like a formula, never an amount (CSV and XLSX injection)', function () {
    $month = ExportMonth::of('2027-03');
    $row = new JournalRow('V-1', CarbonImmutable::parse('2027-03-05'), ['=HYPERLINK("http://x")', '+216 98', '-1+1', '@SUM(A1)', 'Garage Ben Salah', Money::of('-12.500')]);
    $csv = app(JournalWriter::class)->render(['Client', 'Téléphone', 'Libellé', 'Référence', 'Fournisseur', 'Montant'], [$row], ExportFormat::Csv, $month);
    $cells = str_getcsv(explode("\r\n", substr($csv, 3))[1], ';', '"', '');

    expect($cells)->toBe(['V-1', '\'=HYPERLINK("http://x")', "'+216 98", "'-1+1", "'@SUM(A1)", 'Garage Ben Salah', '-12,500']);

    // XLSX : la cellule reste du texte, aucune formule dans la feuille.
    $path = (string) tempnam(sys_get_temp_dir(), 'inj');
    file_put_contents($path, app(JournalWriter::class)->render(['Client'], [new JournalRow('V-1', CarbonImmutable::parse('2027-03-05'), ['=1+1'])], ExportFormat::Xlsx, $month));
    $zip = new ZipArchive;
    $zip->open($path);
    $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    @unlink($path);

    expect($sheet)->not->toContain('<f>')->toContain('&#039;=1+1');
});
