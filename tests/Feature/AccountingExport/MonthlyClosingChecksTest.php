<?php

use App\Domain\AccountingExport\Actions\AcknowledgeClosingCheck;
use App\Domain\AccountingExport\Actions\ClosePeriod;
use App\Domain\AccountingExport\Actions\GenerateJournal;
use App\Domain\AccountingExport\ClosingCheck;
use App\Domain\AccountingExport\ClosingChecks;
use App\Domain\AccountingExport\Exceptions\ExportPeriodException;
use App\Domain\AccountingExport\ExportMonth;
use App\Domain\Billing\Actions\IssueInvoice;
use App\Domain\Billing\Actions\ManageLineJustifications;
use App\Domain\Billing\Actions\ValidateInvoice;
use App\Domain\Billing\Cash\CashRegister;
use App\Domain\Billing\Deposits\DepositDesk;
use App\Domain\Billing\Payments\RecordPayment;
use App\Domain\Expenses\Actions\RecordExpense;
use App\Enums\AccountingJournal;
use App\Enums\ClosingCheckLevel;
use App\Enums\ClosingCheckState;
use App\Enums\ContractStatus;
use App\Enums\ExportFormat;
use App\Enums\ExportPeriodStatus;
use App\Enums\InvoiceLineNature;
use App\Enums\InvoiceType;
use App\Enums\JustificationKind;
use App\Models\Agency;
use App\Models\ClosingCheckAcknowledgement;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\ExportPeriod;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\PaymentMethod;
use App\Models\TaxCode;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use Carbon\CarbonImmutable;
use Database\Seeders\FiscalReferenceSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Phase 9, lot L13 : clôture mensuelle (E26, D89), les 12 points du référentiel fiscal
 * (§11). Chaque contrôle ajouté sur un cas conforme et un cas en défaut ; cases
 * « Vérifié » (droits, journal, effet sur la clôture). Mois de mars 2027 à Sfax. Les
 * défauts impossibles par le domaine (TVA, imputation, justificatif retiré) sont créés
 * directement en base, comme une écriture faite hors de l'application.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-10 09:00');
    Storage::fake(PrivateFiles::DISK);
    $this->seed(FiscalReferenceSeeder::class);
    $this->seed(PaymentMethodSeeder::class);
    PaymentMethod::query()->update(['is_active' => true]);
    Company::query()->forceCreate(['id' => Company::SINGLETON_ID, 'legal_name' => 'Aviator SARL', 'invoice_legal_mentions' => 'Mentions de test']);

    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->customer = Customer::factory()->create(['origin_agency_id' => $this->sfax->id]);
    $this->march = ExportMonth::of('2027-03');
});

afterEach(fn () => CarbonImmutable::setTestNow());

function monthlyMethod(string $code): int
{
    return (int) PaymentMethod::query()->where('code', $code)->value('id');
}

/**
 * Facture validée et émise : une ligne par code fiscal, justificatif joint aux codes qui
 * l'exigent (comme au comptoir).
 *
 * @param  array<string, string>  $lines  code => montant HT
 */
function monthlyInvoice(array $lines = ['RENTAL' => '100.000'], ?int $contractId = null, InvoiceType $type = InvoiceType::Invoice): Invoice
{
    $invoice = Invoice::query()->create(['agency_id' => test()->sfax->id, 'type' => $type, 'customer_id' => test()->customer->id, 'contract_id' => $contractId]);
    $position = 1;

    foreach ($lines as $code => $amount) {
        $line = InvoiceLine::query()->create([
            'invoice_id' => $invoice->id, 'position' => $position++, 'nature' => InvoiceLineNature::Rental, 'tax_code_id' => TaxCode::query()->where('code', $code)->value('id'),
            'label' => 'Ligne '.$code, 'quantity' => '1.000', 'unit_amount_excl_tax' => $amount, 'total_excl_tax_amount' => $amount,
        ]);

        if ($code !== 'RENTAL') {
            $path = PrivateFiles::UPLOAD_DIRECTORY.'/preuve-'.$line->id.'.pdf';
            Storage::disk(PrivateFiles::DISK)->put($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
            app(ManageLineJustifications::class)->attachDocument($line, JustificationKind::ClaimReport, $path, 'Constat', test()->agent);
        }
    }

    return app(IssueInvoice::class)->handle(app(ValidateInvoice::class)->handle($invoice->refresh(), test()->admin), test()->admin);
}

function monthlyContract(): Contract
{
    $vehicle = Vehicle::factory()->create(['agency_id' => test()->sfax->id, 'vehicle_category_id' => VehicleCategory::factory()->create()->id]);

    return Contract::query()->create([
        'number' => 'CTR-2027-'.str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT), 'agency_id' => test()->sfax->id, 'return_agency_id' => test()->sfax->id,
        'vehicle_id' => $vehicle->id, 'vehicle_category_id' => $vehicle->vehicle_category_id, 'customer_id' => test()->customer->id,
        'starts_at' => '2027-03-10 09:00', 'ends_at' => '2027-03-13 09:00', 'departed_at' => '2027-03-10 09:00', 'status' => ContractStatus::Active,
        'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL, 'daily_rate_amount' => '100.000',
        'rental_amount' => '300.000', 'options_amount' => '0.000', 'total_amount' => '300.000', 'quote' => [], 'deposit_expected_amount' => '500.000',
    ]);
}

function monthlyReturnContract(Contract $contract, string $at = '2027-03-13 10:00'): void
{
    $contract->forceFill(['status' => ContractStatus::Returned, 'returned_at' => $at])->save();
}

function monthlyPayInFull(Invoice $invoice): void
{
    app(RecordPayment::class)->handle([
        'agency_id' => test()->sfax->id, 'customer_id' => test()->customer->id, 'payment_method_id' => monthlyMethod('transfer'),
        'amount' => $invoice->refresh()->total_due_amount->toDecimalString(), 'reference' => 'VIR-'.$invoice->id, 'bank_name' => 'Banque fictive',
        'allocations' => [$invoice->id => $invoice->total_due_amount->toDecimalString()],
    ], test()->agent);
}

function monthlyCheck(string $key): ClosingCheck
{
    return collect(app(ClosingChecks::class)->run(test()->march))->sole(fn (ClosingCheck $check): bool => $check->key === $key);
}

it('range les contrôles selon les 12 points du référentiel, devises sans objet', function (): void {
    $checks = app(ClosingChecks::class)->run($this->march);

    expect(collect($checks)->pluck('topic')->unique()->values()->all())->toBe(array_keys(ClosingChecks::TOPICS))
        ->and(monthlyCheck(ClosingChecks::FOREIGN_CURRENCY)->state())->toBe(ClosingCheckState::NotApplicable)
        ->and(monthlyCheck(ClosingChecks::FOREIGN_CURRENCY)->text())->toContain('dinar uniquement (D26)')
        ->and(collect($checks)->every(fn (ClosingCheck $check): bool => $check->passed()))->toBeTrue();
});

it('bloque quand la TVA du journal des ventes diffère de celle des factures', function (): void {
    $invoice = monthlyInvoice();
    expect(monthlyCheck(ClosingChecks::VAT_MISMATCH)->passed())->toBeTrue()
        ->and(monthlyCheck(ClosingChecks::VAT_MISMATCH)->text())->toContain('19,000');

    DB::table('invoice_taxes')->where('invoice_id', $invoice->id)->update(['tax_amount' => '18.000']);

    expect(monthlyCheck(ClosingChecks::VAT_MISMATCH)->blocks())->toBeTrue()
        ->and(monthlyCheck(ClosingChecks::VAT_MISMATCH)->text())->toContain('journal 18,000 DT, factures 19,000 DT');
});

it('bloque une imputation supérieure au reste dû', function (): void {
    $invoice = monthlyInvoice();
    monthlyPayInFull($invoice);
    expect(monthlyCheck(ClosingChecks::OVER_ALLOCATION)->passed())->toBeTrue();

    DB::table('invoices')->where('id', $invoice->id)->update(['paid_amount' => '500.000']);

    expect(monthlyCheck(ClosingChecks::OVER_ALLOCATION)->blocks())->toBeTrue()
        ->and(monthlyCheck(ClosingChecks::OVER_ALLOCATION)->text())->toContain('Facture '.$invoice->number);
});

it('bloque un code fiscal conditionnel sans justificatif', function (): void {
    $invoice = monthlyInvoice(['RENTAL' => '100.000', 'VEHICLE_DAMAGE_COMPENSATION' => '250.000']);
    expect(monthlyCheck(ClosingChecks::CONDITIONAL_WITHOUT_JUSTIFICATION)->passed())->toBeTrue();

    DB::table('invoice_line_justifications')->whereIn('invoice_line_id', $invoice->lines()->pluck('id'))->delete();

    expect(monthlyCheck(ClosingChecks::CONDITIONAL_WITHOUT_JUSTIFICATION)->blocks())->toBeTrue()
        ->and(monthlyCheck(ClosingChecks::CONDITIONAL_WITHOUT_JUSTIFICATION)->ids)->toBe([$invoice->id]);
});

it('signale à vérifier les impayés du mois, sans bloquer', function (): void {
    $invoice = monthlyInvoice();
    $unpaid = monthlyCheck(ClosingChecks::UNPAID_INVOICES);

    expect($unpaid->needsReview())->toBeTrue()->and($unpaid->blocks())->toBeFalse()
        ->and($unpaid->level)->toBe(ClosingCheckLevel::Review)
        ->and($unpaid->text())->toContain($invoice->number.' (reste 120,000 DT)');

    monthlyPayInFull($invoice);
    expect(monthlyCheck(ClosingChecks::UNPAID_INVOICES)->passed())->toBeTrue();
});

it('signale une caution encore détenue pour un contrat restitué', function (): void {
    $contract = monthlyContract();
    app(CashRegister::class)->open($this->sfax, '0', $this->agent);
    $deposit = app(DepositDesk::class)->receive($contract, ['amount' => '500,000', 'payment_method_id' => monthlyMethod('cash')], $this->agent);
    expect(monthlyCheck(ClosingChecks::DEPOSITS_TO_REFUND)->passed())->toBeTrue();             // contrat en cours

    monthlyReturnContract($contract);
    expect(monthlyCheck(ClosingChecks::DEPOSITS_TO_REFUND)->needsReview())->toBeTrue()
        ->and(monthlyCheck(ClosingChecks::DEPOSITS_TO_REFUND)->text())->toContain('Reçu '.$deposit->receipt_number);

    app(DepositDesk::class)->refund($deposit, null, ['payment_method_id' => monthlyMethod('transfer'), 'reference' => 'VIR-9', 'bank_name' => 'Banque fictive'], $this->agent);
    expect(monthlyCheck(ClosingChecks::DEPOSITS_TO_REFUND)->passed())->toBeTrue();
});

it('signale une dépense du mois sans justificatif', function (): void {
    $expense = app(RecordExpense::class)->handle(['agency_id' => $this->sfax->id, 'nature' => 'other', 'document_number' => 'FA-7', 'spent_on' => '2027-03-10', 'amount_excl_tax' => '20', 'tax_rate' => '0', 'charge_month' => '2027-03-01'], $this->admin);

    expect(monthlyCheck(ClosingChecks::EXPENSES_WITHOUT_DOCUMENT)->needsReview())->toBeTrue()
        ->and(monthlyCheck(ClosingChecks::EXPENSES_WITHOUT_DOCUMENT)->text())->toContain('Dépense FA-7');

    DB::table('expenses')->where('id', $expense->id)->update(['file_path' => 'expenses/fa-7.pdf']);
    expect(monthlyCheck(ClosingChecks::EXPENSES_WITHOUT_DOCUMENT)->passed())->toBeTrue();
});

it('signale un écart de caisse du mois', function (): void {
    $register = app(CashRegister::class);
    $register->close($register->open($this->sfax, '100', $this->agent), '100', null, $this->agent);
    expect(monthlyCheck(ClosingChecks::CASH_DIFFERENCES)->passed())->toBeTrue();

    CarbonImmutable::setTestNow('2027-03-11 09:00');
    $register->close($register->open($this->sfax, '100', $this->agent), '95', 'Erreur de rendu de monnaie', $this->agent);

    expect(monthlyCheck(ClosingChecks::CASH_DIFFERENCES)->needsReview())->toBeTrue()
        ->and(monthlyCheck(ClosingChecks::CASH_DIFFERENCES)->text())->toContain('Caisse Sfax du 11/03/2027 (−5,000 DT)');
});

it('signale les régularisations restées en attente depuis un mois antérieur', function (): void {
    CarbonImmutable::setTestNow('2027-02-20 09:00');
    $old = Invoice::query()->create(['agency_id' => $this->sfax->id, 'type' => InvoiceType::Supplementary, 'customer_id' => $this->customer->id]);
    CarbonImmutable::setTestNow('2027-03-10 09:00');

    expect(monthlyCheck(ClosingChecks::PENDING_REGULARISATIONS)->needsReview())->toBeTrue()
        ->and(monthlyCheck(ClosingChecks::PENDING_REGULARISATIONS)->text())->toContain('Facture complémentaire en brouillon n° '.$old->id)
        // Brouillon du mois : contrôle bloquant des brouillons, pas compté deux fois.
        ->and(monthlyCheck(ClosingChecks::DRAFT_INVOICES)->passed())->toBeTrue();

    $old->delete();
    expect(monthlyCheck(ClosingChecks::PENDING_REGULARISATIONS)->passed())->toBeTrue();
});

it('signale les incohérences entre contrats, factures et encaissements', function (): void {
    $contract = monthlyContract();
    monthlyReturnContract($contract);
    expect(monthlyCheck(ClosingChecks::CONSISTENCY)->text())->toContain('Contrat '.$contract->number.' restitué sans facture');

    $invoice = monthlyInvoice(contractId: $contract->id);
    monthlyPayInFull($invoice);
    expect(monthlyCheck(ClosingChecks::CONSISTENCY)->passed())->toBeTrue();

    // Encaissement de février jamais imputé : plus de 30 jours avant la fin de mars.
    CarbonImmutable::setTestNow('2027-02-15 09:00');
    app(RecordPayment::class)->handle([
        'agency_id' => $this->sfax->id, 'customer_id' => $this->customer->id, 'payment_method_id' => monthlyMethod('transfer'),
        'amount' => '80,000', 'reference' => 'VIR-ACOMPTE', 'bank_name' => 'Banque fictive', 'allocations' => [],
    ], $this->agent);
    CarbonImmutable::setTestNow('2027-03-10 09:00');

    expect(monthlyCheck(ClosingChecks::CONSISTENCY)->needsReview())->toBeTrue()
        ->and(monthlyCheck(ClosingChecks::CONSISTENCY)->text())->toContain('Encaissement VIR-ACOMPTE non imputé depuis plus de 30 jours');
});

it('exige « Vérifié » avant la clôture, journalisé avec son auteur, refusé hors de son cadre', function (): void {
    $invoice = monthlyInvoice();
    CarbonImmutable::setTestNow('2027-04-02 10:00');
    app(GenerateJournal::class)->handle('2027-03', AccountingJournal::Sales, null, ExportFormat::Csv, $this->admin);
    $acknowledge = app(AcknowledgeClosingCheck::class);

    expect(fn () => app(ClosePeriod::class)->handle('2027-03', true, $this->admin))->toThrow(ExportPeriodException::class, 'points à vérifier non cochés : 1 facture du mois non soldée')
        // Contrôle conforme ou bloquant : rien à vérifier ; agence : refusé.
        ->and(fn () => $acknowledge->handle('2027-03', ClosingChecks::VAT_MISMATCH, true, $this->admin))->toThrow(ExportPeriodException::class, 'aucune vérification')
        ->and(fn () => $acknowledge->handle('2027-03', ClosingChecks::UNPAID_INVOICES, true, $this->agent))->toThrow(ExportPeriodException::class, 'Action non autorisée')
        ->and(fn () => $acknowledge->handle('2027-02', ClosingChecks::UNPAID_INVOICES, true, $this->admin))->toThrow(ExportPeriodException::class, "Aucun journal n'a été généré");

    $this->actingAs($this->admin);                                            // comme sur BO-Exports
    $acknowledge->handle('2027-03', ClosingChecks::UNPAID_INVOICES, true, $this->admin);
    $ack = ClosingCheckAcknowledgement::query()->sole();
    $logged = Activity::query()->where('log_name', 'audit')->where('subject_type', $ack->getMorphClass())->sole();

    expect($ack->acknowledged_by)->toBe($this->admin->id)
        ->and($logged->causer_id)->toBe($this->admin->id)
        ->and($logged->properties['attributes']['check'])->toBe(ClosingChecks::UNPAID_INVOICES)
        ->and(monthlyCheck(ClosingChecks::UNPAID_INVOICES)->state(true))->toBe(ClosingCheckState::Verified);

    // Décoché, puis recoché : la clôture passe ; ensuite plus rien ne se coche.
    $acknowledge->handle('2027-03', ClosingChecks::UNPAID_INVOICES, false, $this->admin);
    expect(ClosingCheckAcknowledgement::query()->count())->toBe(0);
    $acknowledge->handle('2027-03', ClosingChecks::UNPAID_INVOICES, true, $this->admin);

    expect(app(ClosePeriod::class)->handle('2027-03', true, $this->admin)->status)->toBe(ExportPeriodStatus::Closed)
        ->and(fn () => $acknowledge->handle('2027-03', ClosingChecks::UNPAID_INVOICES, false, $this->admin))->toThrow(ExportPeriodException::class, 'déjà clôturée')
        ->and(ExportPeriod::query()->sole()->isClosed())->toBeTrue()
        ->and($invoice->refresh()->number)->not->toBeNull();
});
