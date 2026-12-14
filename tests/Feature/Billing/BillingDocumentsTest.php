<?php

use App\Domain\Approvals\Actions\DecideApproval;
use App\Domain\Billing\Actions\CreateCreditNote;
use App\Domain\Billing\Actions\IssueInvoice;
use App\Domain\Billing\Actions\ManageLineJustifications;
use App\Domain\Billing\Actions\ValidateInvoice;
use App\Domain\Billing\Cash\CashRegister;
use App\Domain\Billing\Deposits\DepositDesk;
use App\Domain\Billing\Documents\InvoiceDocuments;
use App\Domain\Billing\Documents\ReceiptDocuments;
use App\Domain\Billing\Payments\RecordPayment;
use App\Enums\ContractStatus;
use App\Enums\FiscalValidationStatus;
use App\Enums\InvoiceLineNature;
use App\Enums\InvoiceType;
use App\Enums\JustificationKind;
use App\Models\Agency;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\PaymentMethod;
use App\Models\StampDutyRule;
use App\Models\TaxCode;
use App\Models\TaxRule;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Notifications\Client\RentalNoticeNotification;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\FiscalReferenceSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/*
 * PDF de la facture, de l'avoir et des reçus (phase 6, lot L13, E-10, E8, E6, F-03, Q56) :
 * contenu et totaux identiques à la facture enregistrée, mentions adaptées au type de
 * client, mention « Règles fiscales non confirmées » hors production seulement, reçus non
 * fiscaux.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-20 10:00');
    Storage::fake(PrivateFiles::DISK);
    $this->seed(FiscalReferenceSeeder::class);
    $this->seed(PaymentMethodSeeder::class);
    PaymentMethod::query()->update(['is_active' => true]);
    Company::query()->forceCreate([
        'id' => Company::SINGLETON_ID, 'legal_name' => 'Aviator SARL', 'trade_name' => 'Aviator', 'tax_id' => '1234567/A/M/000',
        'trade_register' => 'B0123452026', 'invoice_legal_mentions' => "Société au capital de 100 000 DT\nSiège : Sfax",
    ]);
    $this->agency = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax', 'city' => 'Sfax']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->agency->id]);
    $this->docs = app(InvoiceDocuments::class);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function docUpload(string $name): string
{
    $path = PrivateFiles::UPLOAD_DIRECTORY.'/'.$name;
    Storage::disk(PrivateFiles::DISK)->put($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");

    return $path;
}

/**
 * @param  list<array{0: string, 1: string, 2: string}>  $lines  code, montant HT, libellé
 */
function issuedFor(Customer $customer, array $lines, array $stampExemption = [], ?int $contractId = null, InvoiceType $type = InvoiceType::Invoice): Invoice
{
    $invoice = Invoice::query()->create(['agency_id' => test()->agency->id, 'type' => $type, 'customer_id' => $customer->id, 'contract_id' => $contractId]);

    foreach ($lines as $index => [$code, $amount, $label]) {
        $line = InvoiceLine::query()->create([
            'invoice_id' => $invoice->id, 'position' => $index + 1, 'nature' => InvoiceLineNature::Free, 'tax_code_id' => TaxCode::query()->where('code', $code)->value('id'),
            'label' => $label, 'quantity' => '1.000', 'unit_amount_excl_tax' => $amount, 'total_excl_tax_amount' => $amount,
        ]);

        $taxCode = TaxCode::query()->where('code', $code)->sole();
        $conditional = TaxRule::query()->where('tax_code_id', $taxCode->id)->where('validation_status', FiscalValidationStatus::Conditional)->exists();

        // Justificatif exigé pour l'exonéré, le hors champ et toute règle CONDITIONAL (N2, N5, Q96).
        if ($taxCode->requires_justification || $conditional) {
            app(ManageLineJustifications::class)->attachDocument($line, JustificationKind::ClaimReport, docUpload("j{$line->id}.pdf"), null, test()->agent);
        }
    }

    return app(IssueInvoice::class)->handle(app(ValidateInvoice::class)->handle($invoice, test()->agent, $stampExemption), test()->agent);
}

function html(string $view, array $data): string
{
    return view($view, $data)->render();
}

it('imprime la facture d\'un client entreprise avec ses mentions et les totaux enregistrés (E8, §5)', function () {
    $customer = Customer::factory()->company()->create(['origin_agency_id' => $this->agency->id, 'tax_id' => '7654321/B/A/000', 'trade_register' => 'B9988772025']);
    $invoice = issuedFor($customer, [['RENTAL', '100.000', 'Location'], ['GPS', '10.000', 'GPS'], ['CHILD_SEAT', '5.000', 'Siège enfant']]);
    $page = html('pdf.invoice', $this->docs->viewData($invoice));

    expect($page)->toContain('Facture n° AVI-000001')
        ->toContain('Agence émettrice : Sfax')
        ->toContain('Client (entreprise)')
        ->toContain('Matricule fiscal : 7654321/B/A/000')
        ->toContain('RNE : B9988772025')
        ->toContain('MF 1234567/A/M/000')
        ->toContain('RNE B0123452026')
        ->toContain('Base TVA 19 %')
        ->toContain(e($invoice->total_excl_tax_amount->format()))
        ->toContain(e($invoice->total_tax_amount->format()))
        ->toContain(e($invoice->total_incl_tax_amount->format()))
        ->toContain(e($invoice->stamp_duty_amount->format()))
        ->toContain(e($invoice->total_due_amount->format()))
        ->toContain('Net à payer')
        ->toContain('montants en dinars tunisiens (TND)')
        ->toContain('Société au capital de 100 000 DT<br />')
        ->toContain('Échéance : 20/03/2027')
        ->and($invoice->total_due_amount->toDecimalString())->toBe('137.850');
});

it('imprime un client particulier sans RNE, et le justificatif d\'une ligne hors champ', function () {
    $customer = Customer::factory()->create(['origin_agency_id' => $this->agency->id]);
    $invoice = issuedFor($customer, [['RENTAL', '100.000', 'Location'], ['LATE_RETURN_PENALTY', '50.000', 'Indemnité de retard']]);
    $page = html('pdf.invoice', $this->docs->viewData($invoice));

    expect($page)->toContain('Client (particulier)')
        // Seul l'émetteur porte un RNE : le client particulier n'en a pas.
        ->and(substr_count($page, 'RNE : '))->toBe(1)
        ->and($page)->toContain('Base Hors champ')
        ->toContain('justificatif conservé (Indemnité de retard)');
});

it('porte la mention « Règles fiscales non confirmées » hors production seulement (E6)', function () {
    $invoice = issuedFor(Customer::factory()->create(['origin_agency_id' => $this->agency->id]), [['RENTAL', '100.000', 'Location']]);

    expect(html('pdf.invoice', $this->docs->viewData($invoice)))->toContain('Règles fiscales non confirmées');

    app()->detectEnvironment(fn (): string => 'production');

    expect(html('pdf.invoice', $this->docs->viewData($invoice)))->not->toContain('Règles fiscales non confirmées')
        ->and(str_starts_with($this->docs->invoicePdf($invoice), '%PDF'))->toBeTrue();
});

it('imprime l\'avoir avec la facture initiale, son motif et son total, sans échéance (§6)', function () {
    $invoice = issuedFor(Customer::factory()->create(['origin_agency_id' => $this->agency->id]), [['RENTAL', '100.000', 'Location']]);
    $note = app(CreateCreditNote::class)->handle($invoice, null, 'Facture établie au mauvais client', userWithProfile(Role::Admin)); // C33
    $page = html('pdf.invoice', $this->docs->viewData($note));

    expect($page)->toContain('Avoir n° AV-000001')
        ->toContain('Facture initiale AVI-000001')
        ->toContain('Facture établie au mauvais client')
        ->toContain('Total de l’avoir')
        ->toContain(e($note->total_due_amount->format()))
        ->not->toContain('Échéance');
});

it('imprime l\'exonération manuelle du timbre avec sa règle et son motif (N3)', function () {
    $rule = StampDutyRule::query()->create([
        'rule_code' => 'TEST_EXEMPTION', 'description' => 'Exonération de test', 'amount' => '0.000', 'applicability' => 'Test',
        'exemption_condition' => 'Test', 'legal_reference' => 'Test', 'effective_from' => '2026-01-01',
        'validation_status' => FiscalValidationStatus::Confirmed, 'is_active' => true,
    ]);
    $invoice = issuedFor(Customer::factory()->create(['origin_agency_id' => $this->agency->id]), [['RENTAL', '100.000', 'Location']], [
        'rule_id' => $rule->id, 'reason' => 'Opération exportée, justificatif joint', 'file' => docUpload('exo.pdf'),
    ]);

    expect(html('pdf.invoice', $this->docs->viewData($invoice)))->toContain('Exonéré (TEST_EXEMPTION) — Opération exportée, justificatif joint');
});

it('imprime les reçus de caution, de restitution et d\'encaissement, documents non fiscaux (F-03, Q56)', function () {
    $customer = Customer::factory()->create(['origin_agency_id' => $this->agency->id]);
    $vehicle = Vehicle::factory()->create(['agency_id' => $this->agency->id, 'vehicle_category_id' => VehicleCategory::factory()->create()->id]);
    $contract = Contract::query()->create([
        'number' => 'CTR-2027-00001', 'agency_id' => $this->agency->id, 'return_agency_id' => $this->agency->id, 'vehicle_id' => $vehicle->id,
        'vehicle_category_id' => $vehicle->vehicle_category_id, 'customer_id' => $customer->id, 'starts_at' => '2027-03-20 09:00',
        'ends_at' => '2027-03-23 09:00', 'status' => ContractStatus::Active, 'mileage_policy' => Contract::MILEAGE_UNLIMITED,
        'fuel_policy' => Contract::FUEL_SAME_LEVEL, 'daily_rate_amount' => '100.000', 'rental_amount' => '300.000', 'options_amount' => '0.000',
        'total_amount' => '300.000', 'quote' => [], 'deposit_expected_amount' => '500.000',
    ]);
    app(CashRegister::class)->open($this->agency, '0', $this->agent);
    $cash = (int) PaymentMethod::query()->where('code', 'cash')->value('id');
    $desk = app(DepositDesk::class);
    $receipts = app(ReceiptDocuments::class);

    $deposit = $desk->receive($contract, ['amount' => '500', 'payment_method_id' => $cash], $this->agent);
    $depositPage = html('pdf.deposit-receipt', $receipts->depositData($deposit));

    expect($depositPage)->toContain('Reçu de caution n° CAU-2027-00001')
        ->toContain('contrat CTR-2027-00001')
        ->toContain(e($deposit->amount_received->format()))
        ->toContain('Document non fiscal')
        ->not->toContain('Règles fiscales non confirmées');

    // Retenue approuvée sur une facture de frais, puis restitution du reste.
    $contract->forceFill(['status' => ContractStatus::Returned, 'returned_at' => now()])->save();
    $fees = issuedFor($customer, [['REPAIR_SERVICE', '100.000', 'Réparation']], contractId: $contract->id, type: InvoiceType::Supplementary);
    $request = $desk->requestRetention($deposit, ['amount' => '120', 'reason' => 'Portière enfoncée, constat signé', 'invoice_id' => $fees->id, 'file' => docUpload('constat.pdf')], $this->agent);
    app(DecideApproval::class)->approve($request, withTwoFactor(userWithProfile(Role::SuperAdmin)));
    $desk->applyRetention($request->refresh(), $this->agent);
    $refund = $desk->refund($deposit, null, ['payment_method_id' => $cash], $this->agent);
    $refundPage = html('pdf.deposit-refund-receipt', $receipts->refundData($refund));

    expect($refundPage)->toContain('Reçu de restitution de caution n° CAU-2027-00002')
        ->toContain('caution n° CAU-2027-00001')
        ->toContain('Portière enfoncée, constat signé')
        ->toContain(e($refund->amount->format()))
        ->toContain('Document non fiscal');

    // Reçu d'encaissement : factures imputées et acompte non imputé.
    $invoice = issuedFor($customer, [['RENTAL', '100.000', 'Location']]);
    $payment = app(RecordPayment::class)->handle([
        'agency_id' => $this->agency->id, 'customer_id' => $customer->id, 'payment_method_id' => $cash,
        'amount' => '150', 'allocations' => [$invoice->id => '120'],
    ], $this->agent);
    $paymentPage = html('pdf.payment-receipt', $receipts->paymentData($payment));

    expect($paymentPage)->toContain('Reçu d\'encaissement')
        ->toContain('Facture '.$invoice->number)
        ->toContain(e(Money::of('120')->format()))
        ->toContain('Acompte non imputé')
        ->toContain(e(Money::of('30')->format()))
        ->and(str_starts_with($receipts->depositPdf($deposit), '%PDF'))->toBeTrue()
        ->and(str_starts_with($receipts->refundPdf($refund), '%PDF'))->toBeTrue()
        ->and(str_starts_with($receipts->paymentPdf($payment), '%PDF'))->toBeTrue();
});

it('prévient le compte en ligne du client à l\'émission d\'une facture (L-20, lot L15 de la phase 11)', function () {
    Notification::fake();
    $customer = Customer::factory()->create(['origin_agency_id' => $this->agency->id]);
    $account = CustomerAccount::factory()->create(['customer_id' => $customer->id, 'email_verified_at' => now()]);

    $invoice = issuedFor($customer, [['RENTAL', '100.000', 'Location']]);

    Notification::assertSentTo($account, RentalNoticeNotification::class,
        fn ($n): bool => $n->event === RentalNoticeNotification::INVOICE_AVAILABLE && $n->documentNumber === $invoice->number);
    Notification::assertSentTimes(RentalNoticeNotification::class, 1);
});
