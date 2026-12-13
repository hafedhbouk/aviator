<?php

use App\Domain\Billing\InvoiceSnapshots;
use App\Domain\CustomerPortal\Billing\MyBilling;
use App\Enums\ContractStatus;
use App\Enums\DepositStatus;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\PaymentStatus;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\Deposit;
use App\Models\DepositMovement;
use App\Models\Invoice;
use App\Models\PaymentMethod;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Settings\OnlineSettings;
use App\Support\Files\PrivateFiles;
use App\Support\Money\Money;
use App\Support\Sequences\Series;
use Carbon\CarbonImmutable;
use Database\Seeders\FiscalReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

/*
 * Phase 11, lot L12 : « Factures et cautions » (C-Factures, L-16, L-17).
 * Seulement les factures émises ; caution avec sa chronologie, ses retenues, leur motif et
 * leur justificatif. Scénario 18 sur la facture, le reçu de caution et le justificatif :
 * document d'un autre client, d'un compte non rattaché ou deviné : 404.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-20 10:00');
    Storage::fake(PrivateFiles::DISK);
    $this->seed(FiscalReferenceSeeder::class);

    $settings = app(OnlineSettings::class);
    $settings->enabled = true;
    $settings->save();

    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse']);
    $this->category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine']);
    $this->cheque = PaymentMethod::query()->firstOrCreate(['code' => 'cheque'], ['name' => 'Chèque', 'requires_reference' => true, 'is_active' => true]);

    $this->customer = Customer::factory()->create(['origin_agency_id' => $this->sousse->id]);
    $this->account = CustomerAccount::factory()->create(['customer_id' => $this->customer->id, 'email_verified_at' => now()]);
    $this->other = Customer::factory()->create(['origin_agency_id' => $this->sousse->id]);
    $this->otherAccount = CustomerAccount::factory()->create(['customer_id' => $this->other->id, 'email_verified_at' => now()]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function billingContract(Customer $customer, ContractStatus $status, string $from = '2027-03-10 09:00', string $to = '2027-03-15 18:00'): Contract
{
    $vehicle = Vehicle::factory()->create([
        'agency_id' => test()->sousse->id, 'vehicle_category_id' => test()->category->id, 'brand' => 'Peugeot', 'model' => '208',
    ]);

    return Contract::query()->withoutGlobalScopes()->create([
        'number' => 'CTR-2027-'.str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT), 'agency_id' => test()->sousse->id,
        'return_agency_id' => test()->sousse->id, 'vehicle_id' => $vehicle->id, 'vehicle_category_id' => $vehicle->vehicle_category_id,
        'customer_id' => $customer->id, 'starts_at' => $from, 'ends_at' => $to, 'departed_at' => $from,
        'returned_at' => $status === ContractStatus::Active ? null : $to, 'status' => $status,
        'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL, 'daily_rate_amount' => '100.000',
        'rental_amount' => '500.000', 'options_amount' => '0.000', 'total_amount' => '500.000', 'quote' => [], 'deposit_expected_amount' => '800.000',
    ]);
}

function billingDeposit(Contract $contract, array $attributes = []): Deposit
{
    return Deposit::query()->withoutGlobalScopes()->forceCreate($attributes + [
        'agency_id' => $contract->agency_id, 'contract_id' => $contract->id, 'customer_id' => $contract->customer_id,
        'amount_received' => '800.000', 'currency' => 'TND', 'payment_method_id' => test()->cheque->id,
        'received_at' => $contract->starts_at, 'receipt_number' => 'CAU-2027-'.str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT),
        'receipt_sequence_key' => 'CAU-2027',
    ]);
}

function billingRetention(Deposit $deposit, string $amount, string $reason, ?string $file = null): DepositMovement
{
    $path = null;

    if ($file !== null) {
        $path = "deposits/{$deposit->id}/{$file}";
        Storage::disk(PrivateFiles::DISK)->put($path, "%PDF-1.4\n% justificatif\n");
    }

    $movement = DepositMovement::query()->forceCreate([
        'deposit_id' => $deposit->id, 'type' => DepositMovement::RETENTION, 'amount' => $amount, 'reason' => $reason, 'file_path' => $path,
    ]);
    $deposit->forceFill(['retained_amount' => $deposit->retained_amount->plus(Money::of($amount))])->save();

    return $movement;
}

function billingRefund(Deposit $deposit, string $amount): DepositMovement
{
    $movement = DepositMovement::query()->forceCreate([
        'deposit_id' => $deposit->id, 'type' => DepositMovement::REFUND, 'amount' => $amount, 'payment_method_id' => test()->cheque->id,
    ]);
    $deposit->forceFill(['refunded_amount' => $deposit->refunded_amount->plus(Money::of($amount))])->save();

    return $movement;
}

/** Facture validée (numéro, client figé), puis émise si demandé. */
function billingInvoice(Customer $customer, ?Contract $contract, string $number, InvoiceStatus $status = InvoiceStatus::Issued, PaymentStatus $payment = PaymentStatus::Unpaid): Invoice
{
    $invoice = Invoice::query()->withoutGlobalScopes()->create([
        'agency_id' => test()->sousse->id, 'type' => InvoiceType::Invoice, 'customer_id' => $customer->id, 'contract_id' => $contract?->id,
    ]);

    if ($status === InvoiceStatus::Draft) {
        return $invoice;
    }

    $invoice->fill([
        'status' => InvoiceStatus::Validated, 'number' => $number, 'series' => Series::Invoice, 'sequence_key' => 'series:invoice',
        'fiscal_year' => 2027, 'validated_at' => now(), 'customer_snapshot' => InvoiceSnapshots::customer($customer),
        'issuer_snapshot' => ['legal_name' => 'Aviator'], 'total_excl_tax_amount' => '590.000', 'total_tax_amount' => '112.100',
        'total_incl_tax_amount' => '702.100', 'stamp_duty_amount' => '1.000', 'total_due_amount' => '703.100',
    ])->save();

    if ($status === InvoiceStatus::Issued) {
        $invoice->fill(['status' => InvoiceStatus::Issued, 'issued_at' => now()])->save();
    }

    if ($payment !== PaymentStatus::Unpaid) {
        $invoice->fill(['payment_status' => $payment, 'paid_amount' => '703.100'])->save();
    }

    return $invoice->refresh();
}

function billingPage(CustomerAccount $account)
{
    return test()->actingAs($account, 'customer')->get(route('client.invoices'));
}

// --- Factures (L-16) --------------------------------------------------------------

it('liste seulement les factures émises du client, avec leur statut de paiement', function () {
    $returned = billingContract($this->customer, ContractStatus::Closed, '2027-03-01 09:00', '2027-03-05 09:00');
    $paid = billingInvoice($this->customer, $returned, 'AVI-000124', payment: PaymentStatus::Paid);
    $unpaid = billingInvoice($this->customer, null, 'AVI-000125');
    $validated = billingInvoice($this->customer, null, 'AVI-000126', InvoiceStatus::Validated);
    billingInvoice($this->customer, null, 'brouillon', InvoiceStatus::Draft);
    $theirs = billingInvoice($this->other, null, 'AVI-000127');
    $current = billingContract($this->customer, ContractStatus::Active);

    billingPage($this->account)->assertOk()
        ->assertSee('Factures et cautions')
        ->assertSee('AVI-000124')->assertSee('703,100 DT')->assertSee('Payée')
        ->assertSee($returned->number)
        ->assertSee('AVI-000125')->assertSee('Non payée')
        ->assertSee('Location en cours')->assertSee("{$current->number} · facture émise au retour")->assertSee('À venir')
        ->assertDontSee($validated->number)
        ->assertDontSee($theirs->number)
        ->assertSee(route('client.invoices.pdf', ['invoice' => $paid->ulid]), false)
        ->assertDontSee('/'.$paid->id.'/pdf', false);

    expect($unpaid->ulid)->toMatch('/^[0-9a-z]{26}$/');
});

it('remet le PDF d\'une facture émise : l\'exemplaire figé s\'il existe, sinon généré', function () {
    $generated = billingInvoice($this->customer, null, 'AVI-000124');

    $response = $this->actingAs($this->account, 'customer')->get(route('client.invoices.pdf', ['invoice' => $generated->ulid]));
    $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF')
        ->and($response->headers->get('Content-Disposition'))->toContain('AVI-000124.pdf');

    $frozen = billingInvoice($this->customer, null, 'AVI-000125', InvoiceStatus::Validated);
    Storage::disk(PrivateFiles::DISK)->put('invoices/figee.pdf', "%PDF-1.4\n% exemplaire émis\n");
    $frozen->fill(['status' => InvoiceStatus::Issued, 'issued_at' => now(), 'issued_pdf_path' => 'invoices/figee.pdf'])->save();

    $this->actingAs($this->account, 'customer')->get(route('client.invoices.pdf', ['invoice' => $frozen->ulid]))
        ->assertOk()->assertDownload();
});

// --- Cautions (L-17) ---------------------------------------------------------------

it('montre la caution d\'une location en cours avec sa chronologie', function () {
    $contract = billingContract($this->customer, ContractStatus::Active);
    billingDeposit($contract);

    $this->actingAs($this->account, 'customer');
    $card = app(MyBilling::class)->overview()->deposits[0];

    expect($card->status)->toBe(DepositStatus::Received)
        ->and($card->method)->toBe('Chèque')
        ->and(array_column($card->timeline, 'title'))->toBe(['Caution versée à l\'agence de Sousse', 'Location en cours', 'Restitution de 800,000 DT'])
        ->and(array_column($card->timeline, 'state'))->toBe(['done', 'current', 'todo']);

    billingPage($this->account)->assertOk()
        ->assertSee('800,000 DT')->assertSee("Chèque · {$contract->number} · Peugeot 208")->assertSee('Reçue')
        ->assertSee('au retour, si aucun frais')
        ->assertSee(route('client.invoices.deposit-receipt', ['rental' => $contract->ulid]), false);

    $this->get(route('client.rentals'))->assertSee(route('client.invoices').'#caution-'.$contract->ulid, false);
});

it('montre une restitution totale, puis une retenue avec son motif et son justificatif', function () {
    $refunded = billingContract($this->customer, ContractStatus::Closed, '2027-03-01 09:00', '2027-03-05 09:00');
    billingRefund(billingDeposit($refunded), '800.000');

    $retained = billingContract($this->customer, ContractStatus::Returned, '2027-03-12 09:00', '2027-03-16 09:00');
    $deposit = billingDeposit($retained);
    $retention = billingRetention($deposit, '150.000', 'Rayure sur la portière avant droite', 'devis.pdf');
    billingRefund($deposit, '650.000');

    $this->actingAs($this->account, 'customer');
    $cards = collect(app(MyBilling::class)->overview()->deposits)->keyBy('contractNumber');

    expect($cards[$refunded->number]->status)->toBe(DepositStatus::Refunded)
        ->and(collect($cards[$refunded->number]->timeline)->last()['title'])->toBe('Restituée en totalité')
        ->and($cards[$retained->number]->status)->toBe(DepositStatus::PartiallyOffset)
        ->and($cards[$retained->number]->retentions)->toHaveCount(1);

    billingPage($this->account)->assertOk()
        ->assertSee('Restituée')->assertSee('aucune retenue')
        ->assertSee('Retenue de 150,000 DT')
        ->assertSee('Motif : Rayure sur la portière avant droite')
        ->assertSee(route('client.invoices.retention-file', ['rental' => $retained->ulid, 'movement' => $retention->id]), false);

    $this->get(route('client.invoices.retention-file', ['rental' => $retained->ulid, 'movement' => $retention->id]))->assertOk()->assertDownload();
    $this->get(route('client.invoices.deposit-receipt', ['rental' => $retained->ulid]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

// --- Scénario 18 -------------------------------------------------------------------

it('renvoie 404 pour la facture, le reçu ou le justificatif d\'un autre client ou deviné (scénario 18)', function () {
    $contract = billingContract($this->other, ContractStatus::Returned, '2027-03-12 09:00', '2027-03-16 09:00');
    $deposit = billingDeposit($contract);
    $retention = billingRetention($deposit, '150.000', 'Rayure', 'devis.pdf');
    $invoice = billingInvoice($this->other, $contract, 'AVI-000200');
    $unlinked = CustomerAccount::factory()->create(['email_verified_at' => now()]);

    $urls = [
        route('client.invoices.pdf', ['invoice' => $invoice->ulid]),
        route('client.invoices.deposit-receipt', ['rental' => $contract->ulid]),
        route('client.invoices.retention-file', ['rental' => $contract->ulid, 'movement' => $retention->id]),
    ];

    // Le titulaire les obtient : le refus des autres ne vient pas d'un document absent.
    foreach ($urls as $url) {
        $this->actingAs($this->otherAccount, 'customer')->get($url)->assertOk();
        $this->actingAs($this->account, 'customer')->get($url)->assertNotFound();
        $this->actingAs($unlinked, 'customer')->get($url)->assertNotFound();
    }

    billingPage($this->account)->assertDontSee('AVI-000200')->assertDontSee($contract->number);

    // Identifiant ou numéro à la place de l'ULID ; retenue d'une autre caution sous mon contrat.
    $this->actingAs($this->otherAccount, 'customer')->get(route('client.invoices.pdf', ['invoice' => (string) $invoice->id]))->assertNotFound();
    $this->actingAs($this->otherAccount, 'customer')->get(route('client.invoices.pdf', ['invoice' => 'AVI-000200']))->assertNotFound();
    $mine = billingContract($this->customer, ContractStatus::Returned);
    billingDeposit($mine);
    $this->actingAs($this->account, 'customer')
        ->get(route('client.invoices.retention-file', ['rental' => $mine->ulid, 'movement' => $retention->id]))->assertNotFound();

    // Une facture seulement validée n'est jamais servie, même à son destinataire.
    $validated = billingInvoice($this->other, null, 'AVI-000201', InvoiceStatus::Validated);
    $this->actingAs($this->otherAccount, 'customer')->get(route('client.invoices.pdf', ['invoice' => $validated->ulid]))->assertNotFound();

    auth('customer')->logout();
    $this->get($urls[0])->assertRedirect(route('client.login'));
});

it('affiche des états vides à un compte non rattaché', function () {
    billingPage(CustomerAccount::factory()->create(['email_verified_at' => now()]))->assertOk()
        ->assertSee('Aucune caution')->assertSee('Aucune facture');
});
