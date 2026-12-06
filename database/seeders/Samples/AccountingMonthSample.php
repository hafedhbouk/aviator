<?php

declare(strict_types=1);

namespace Database\Seeders\Samples;

use App\Domain\Billing\Actions\CreateCreditNote;
use App\Domain\Billing\Actions\IssueInvoice;
use App\Domain\Billing\Actions\ValidateInvoice;
use App\Domain\Billing\Deposits\DepositDesk;
use App\Domain\Billing\Payments\RecordPayment;
use App\Domain\Expenses\Actions\RecordExpense;
use App\Enums\ContractStatus;
use App\Enums\InvoiceLineNature;
use App\Enums\InvoiceType;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\DepositMovement;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Supplier;
use App\Models\TaxCode;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Support\Sequences\SequenceAllocator;
use App\Support\Sequences\Series;
use Carbon\CarbonImmutable;

/**
 * Mois comptable complet et FICTIF (phase 8, lot L11) : scénario 9 et mois de test pour le
 * cabinet. Deux agences, quatre clients (dont une société avec matricule fiscal), quatre
 * factures émises, un avoir partiel, des encaissements multiples (dont un acompte non
 * imputé et une facture réglée en deux fois), deux cautions (restitution totale et
 * partielle) et deux dépenses. Tout passe par les actions du domaine, horloge placée au jour
 * de chaque opération ; aucun encaissement en espèces (pas de caisse à clôturer).
 *
 * L'appelant fournit un utilisateur autorisé sur les deux agences (super admin), le
 * référentiel fiscal, les modes de paiement actifs et la fiche de la société.
 */
final class AccountingMonthSample
{
    /** @var array<string, list<object>> */
    private array $made = ['invoices' => [], 'credit_notes' => [], 'payments' => [], 'deposits' => [], 'movements' => [], 'expenses' => []];

    private CarbonImmutable $month;

    public function __construct(private readonly User $actor) {}

    /**
     * @return array{invoices: list<Invoice>, credit_notes: list<Invoice>, payments: list<Payment>, deposits: list<Deposit>, movements: list<DepositMovement>, expenses: list<Expense>}
     */
    public function build(CarbonImmutable $month): array
    {
        $this->month = $month->startOfMonth();
        app(SequenceAllocator::class)->prepareSeries(Series::Invoice, $this->month);

        [$north, $south] = Agency::query()->orderBy('id')->limit(2)->get()->all();
        $category = VehicleCategory::factory()->create();
        $car = Vehicle::factory()->create(['agency_id' => $north->id, 'vehicle_category_id' => $category->id]);
        $van = Vehicle::factory()->create(['agency_id' => $south->id, 'vehicle_category_id' => $category->id]);
        $ali = Customer::factory()->create(['origin_agency_id' => $north->id]);
        $sana = Customer::factory()->create(['origin_agency_id' => $north->id]);
        $company = Customer::factory()->company()->create(['origin_agency_id' => $south->id]);
        $omar = Customer::factory()->create(['origin_agency_id' => $south->id]);

        // Location de 3 jours à l'agence du nord : caution par carte, facture, paiement par carte.
        $this->at(2, '10:00');
        $first = $this->contract('ECH-0001', $north, $car, $ali, 2, 5, '300.000');
        $firstDeposit = $this->receive($first, '500,000', 'card', 'CB-118204');
        $this->at(5, '11:00');
        $first->forceFill(['status' => ContractStatus::Returned, 'returned_at' => now()])->save();
        $invoiceA = $this->invoice($north, $ali, $first, [['RENTAL', '300.000', 'Location 3 jours', InvoiceLineNature::Rental], ['GPS', '30.000', 'GPS', InvoiceLineNature::Option]]);
        $this->pay($north, $ali, 'card', '393,700', 'CB-118377', [$invoiceA->id => '393,700']);
        $this->refund($firstDeposit, null, 'card', 'CB-118377');

        // Acompte d'une société, non imputé (ligne « NI » du journal des encaissements).
        $this->at(7, '09:30');
        $this->pay($south, $company, 'transfer', '1000,000', 'VIR-2041', []);

        // Location longue de la société : caution par virement, facture, règlement en deux fois.
        $this->at(8, '15:00');
        $second = $this->contract('ECH-0002', $south, $van, $company, 8, 13, '1200.000');
        $secondDeposit = $this->receive($second, '1500,000', 'transfer', 'VIR-2052');
        $this->at(9, '16:00');
        $invoiceB = $this->invoice($south, $company, $second, [['RENTAL', '1200.000', 'Location 5 jours', InvoiceLineNature::Rental], ['CHILD_SEAT', '25.000', 'Siège enfant', InvoiceLineNature::Option]]);
        $this->at(10, '10:00');
        $this->pay($south, $company, 'transfer', '800,000', 'VIR-2060', [$invoiceB->id => '800,000']);
        $this->at(13, '17:00');
        $second->forceFill(['status' => ContractStatus::Returned, 'returned_at' => now()])->save();
        $this->refund($secondDeposit, '1200,000', 'transfer', 'VIR-2071');

        // Avoir partiel : geste commercial sur la première facture.
        $this->at(14, '12:00');
        $rental = (int) $invoiceA->lines()->where('nature', InvoiceLineNature::Rental)->value('id');
        $this->made['credit_notes'][] = app(CreateCreditNote::class)->handle($invoiceA, [$rental => '50,000'], 'Geste commercial : retard de livraison du véhicule', $this->actor);

        // Location courte payée par chèque.
        $this->at(16, '10:30');
        $invoiceC = $this->invoice($south, $omar, null, [['RENTAL', '450.000', 'Location 3 jours', InvoiceLineNature::Rental]]);
        $this->pay($south, $omar, 'cheque', '536,500', 'CHQ-0045871', [$invoiceC->id => '536,500']);

        // Facture réglée en deux encaissements, à une semaine d'intervalle.
        $this->at(20, '09:00');
        $invoiceD = $this->invoice($north, $sana, null, [['RENTAL', '200.000', 'Location 2 jours', InvoiceLineNature::Rental], ['GPS', '20.000', 'GPS', InvoiceLineNature::Option]]);
        $this->pay($north, $sana, 'card', '100,000', 'CB-119003', [$invoiceD->id => '100,000']);
        $this->at(22, '14:00');
        $this->pay($south, $company, 'cheque', '658,750', 'CHQ-0046012', [$invoiceB->id => '658,750']);
        $this->at(27, '11:00');
        $this->pay($north, $sana, 'transfer', '162,800', 'VIR-2117', [$invoiceD->id => '162,800']);

        // Dépenses du mois (mois d'imputation : le mois exporté).
        $garage = Supplier::query()->create(['type' => 'garage', 'name' => 'Garage Essalem (fictif)', 'tax_id' => '1599034/B/A/M/000', 'is_active' => true]);
        $insurer = Supplier::query()->create(['type' => 'insurer', 'name' => 'Assurances Ennasr (fictif)', 'tax_id' => '0004521/M/A/M/000', 'is_active' => true]);
        $this->at(11, '10:00');
        $this->expense(['vehicle_id' => $car->id, 'nature' => 'repair', 'supplier_id' => $garage->id, 'document_number' => 'GE-2231', 'amount_excl_tax' => '168.000', 'tax_rate' => '19', 'payment_method_id' => $this->method('cheque')]);
        $this->at(25, '10:00');
        $this->expense(['vehicle_id' => $van->id, 'nature' => 'insurance', 'supplier_id' => $insurer->id, 'document_number' => 'AE-77810', 'amount_excl_tax' => '640.000', 'tax_rate' => '0', 'payment_method_id' => $this->method('transfer')]);

        /** @var array{invoices: list<Invoice>, credit_notes: list<Invoice>, payments: list<Payment>, deposits: list<Deposit>, movements: list<DepositMovement>, expenses: list<Expense>} */
        return $this->made;
    }

    private function at(int $day, string $time): void
    {
        CarbonImmutable::setTestNow($this->month->setDay($day)->setTimeFromTimeString($time));
    }

    private function method(string $code): int
    {
        return (int) PaymentMethod::query()->where('code', $code)->value('id');
    }

    private function contract(string $number, Agency $agency, Vehicle $vehicle, Customer $customer, int $from, int $to, string $rental): Contract
    {
        return Contract::query()->create([
            'number' => $number, 'agency_id' => $agency->id, 'return_agency_id' => $agency->id, 'vehicle_id' => $vehicle->id,
            'vehicle_category_id' => $vehicle->vehicle_category_id, 'customer_id' => $customer->id,
            'starts_at' => $this->month->setDay($from)->setTime(10, 0), 'ends_at' => $this->month->setDay($to)->setTime(10, 0),
            'departed_at' => $this->month->setDay($from)->setTime(10, 0), 'status' => ContractStatus::Active,
            'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL, 'daily_rate_amount' => '100.000',
            'rental_amount' => $rental, 'options_amount' => '0.000', 'total_amount' => $rental, 'quote' => [], 'deposit_expected_amount' => null,
        ]);
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3: InvoiceLineNature}>  $lines
     */
    private function invoice(Agency $agency, Customer $customer, ?Contract $contract, array $lines): Invoice
    {
        $invoice = Invoice::query()->create(['agency_id' => $agency->id, 'type' => InvoiceType::Invoice, 'customer_id' => $customer->id, 'contract_id' => $contract?->id]);

        foreach ($lines as $index => [$code, $amount, $label, $nature]) {
            InvoiceLine::query()->create([
                'invoice_id' => $invoice->id, 'position' => $index + 1, 'nature' => $nature,
                'tax_code_id' => TaxCode::query()->where('code', $code)->value('id'), 'label' => $label,
                'quantity' => '1.000', 'unit_amount_excl_tax' => $amount, 'total_excl_tax_amount' => $amount,
            ]);
        }

        $issued = app(IssueInvoice::class)->handle(app(ValidateInvoice::class)->handle($invoice, $this->actor), $this->actor);
        $this->made['invoices'][] = $issued;

        return $issued;
    }

    /**
     * @param  array<int, string>  $allocations
     */
    private function pay(Agency $agency, Customer $customer, string $method, string $amount, string $reference, array $allocations): void
    {
        $this->made['payments'][] = app(RecordPayment::class)->handle([
            'agency_id' => $agency->id, 'customer_id' => $customer->id, 'payment_method_id' => $this->method($method),
            'amount' => $amount, 'reference' => $reference, 'bank_name' => 'Banque fictive', 'allocations' => $allocations,
        ], $this->actor);
    }

    private function receive(Contract $contract, string $amount, string $method, string $reference): Deposit
    {
        $deposit = app(DepositDesk::class)->receive($contract, [
            'amount' => $amount, 'payment_method_id' => $this->method($method), 'reference' => $reference, 'bank_name' => 'Banque fictive',
        ], $this->actor);
        $this->made['deposits'][] = $deposit;

        return $deposit;
    }

    private function refund(Deposit $deposit, ?string $amount, string $method, string $reference): void
    {
        $this->made['movements'][] = app(DepositDesk::class)->refund($deposit, $amount, [
            'payment_method_id' => $this->method($method), 'reference' => $reference, 'bank_name' => 'Banque fictive',
        ], $this->actor);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function expense(array $data): void
    {
        $this->made['expenses'][] = app(RecordExpense::class)->handle([
            ...$data, 'spent_on' => now()->toDateString(), 'charge_month' => $this->month->toDateString(),
        ], $this->actor);
    }
}
