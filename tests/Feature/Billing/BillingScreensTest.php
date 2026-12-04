<?php

use App\Domain\Billing\Actions\DraftContractInvoice;
use App\Domain\Billing\Actions\IssueInvoice;
use App\Domain\Billing\Actions\ValidateInvoice;
use App\Domain\Billing\Cash\CashRegister;
use App\Enums\ChargeNature;
use App\Enums\ContractStatus;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Filament\Resources\CashSessions\Pages\ListCashSessions;
use App\Filament\Resources\Contracts\Pages\ViewContract;
use App\Filament\Resources\Deposits\Pages\ListDeposits;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Invoices\Pages\CreditInvoice;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Resources\Reservations\Pages\ViewReservation;
use App\Models\Agency;
use App\Models\CashSession;
use App\Models\Company;
use App\Models\Contract;
use App\Models\ContractCharge;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Reservation;
use App\Models\TaxCode;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use Carbon\CarbonImmutable;
use Database\Seeders\FiscalReferenceSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * Écrans de facturation (phase 6, lot L14) : factures et avoirs, encaissements, caisse,
 * cautions, et le retour au comptoir ou sur tablette (P4, étapes 5 à 8 : facture,
 * encaissement, caution, clôture). Les écrans transmettent la saisie au domaine ; la
 * portée par agence (RG-13) s'applique aux listes et aux documents.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-13 10:00');
    Storage::fake(PrivateFiles::DISK);
    $this->seed(FiscalReferenceSeeder::class);
    $this->seed(PaymentMethodSeeder::class);
    PaymentMethod::query()->update(['is_active' => true]);
    Company::query()->forceCreate(['id' => Company::SINGLETON_ID, 'legal_name' => 'Aviator SARL', 'invoice_legal_mentions' => 'Mentions de test']);

    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);
    $this->customer = Customer::factory()->create(['origin_agency_id' => $this->sfax->id]);
    $vehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => VehicleCategory::factory()->create()->id]);

    $this->contract = Contract::query()->create([
        'number' => 'CTR-2027-00001', 'agency_id' => $this->sfax->id, 'return_agency_id' => $this->sfax->id, 'vehicle_id' => $vehicle->id,
        'vehicle_category_id' => $vehicle->vehicle_category_id, 'customer_id' => $this->customer->id, 'starts_at' => '2027-03-10 09:00',
        'ends_at' => '2027-03-13 09:00', 'departed_at' => '2027-03-10 09:00', 'returned_at' => '2027-03-13 09:30', 'status' => ContractStatus::Returned,
        'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL, 'daily_rate_amount' => '100.000',
        'rental_amount' => '300.000', 'options_amount' => '0.000', 'total_amount' => '300.000',
        'quote' => ['days' => array_fill(0, 3, ['date' => null, 'season' => null, 'daily_amount' => '100.000'])],
    ]);
    ContractCharge::query()->create([
        'contract_id' => $this->contract->id, 'nature' => ChargeNature::LateReturn, 'label' => 'Retard de restitution', 'quantity' => '1.000',
        'unit_amount' => '100.000', 'amount' => '100.000', 'calculation' => [],
    ]);
    app(CashRegister::class)->open($this->sfax, '0', $this->agent);
    $this->actingAs($this->agent);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function cashId(): int
{
    return (int) PaymentMethod::query()->where('code', 'cash')->value('id');
}

it('suit le retour depuis la fiche du contrat : facture, code du frais, validation, émission, encaissement, clôture (P4)', function () {
    // Étape 5 : facture de location, brouillon depuis le contrat.
    Livewire::test(ViewContract::class, ['record' => $this->contract->getRouteKey()])
        ->assertActionVisible('invoice')
        ->callAction('invoice')
        ->assertHasNoActionErrors();

    $invoice = Invoice::query()->sole();

    expect($invoice->status)->toBe(InvoiceStatus::Draft);

    // Code du frais choisi (aucun proposé), puis validation et émission.
    $charge = $invoice->lines()->whereNull('tax_code_id')->sole();

    Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
        ->assertActionVisible('validate')
        ->assertActionHidden('issue')
        ->callAction('editLine', ['line_id' => $charge->id, 'tax_code_id' => TaxCode::query()->where('code', 'EXTRA_RENTAL_PERIOD')->value('id')])
        ->assertHasNoActionErrors()
        ->callAction('validate', ['exempt' => false])
        ->assertHasNoActionErrors()
        ->assertSee('AVI-000001')
        ->assertSee(e($invoice->refresh()->total_due_amount->format()))
        ->callAction('issue')
        ->assertHasNoActionErrors();

    expect($invoice->refresh()->status)->toBe(InvoiceStatus::Issued)
        ->and($invoice->total_due_amount->toDecimalString())->toBe('477.000');

    // Étape 6 : encaissement en espèces, caisse du jour ouverte.
    Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
        ->callAction('pay', ['payment_method_id' => cashId(), 'amount' => '477,000'])
        ->assertHasNoActionErrors();

    expect($invoice->refresh()->payment_status)->toBe(PaymentStatus::Paid);

    // Étape 8 : clôture du contrat (sans caution prévue).
    Livewire::test(ViewContract::class, ['record' => $this->contract->getRouteKey()])
        ->assertSee('AVI-000001')
        ->callAction('close')
        ->assertHasNoActionErrors();

    expect($this->contract->refresh()->status)->toBe(ContractStatus::Closed);
});

it('affiche le refus du domaine sans rien enregistrer : validation sans code fiscal choisi', function () {
    $invoice = app(DraftContractInvoice::class)->handle($this->contract, $this->agent);

    Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
        ->callAction('validate', ['exempt' => false])
        ->assertNotified('Choisissez le code fiscal de la ligne « Retard de restitution » : il n\'est jamais déduit du libellé.');

    expect($invoice->refresh()->status)->toBe(InvoiceStatus::Draft)
        ->and($invoice->number)->toBeNull();
});

it('ne propose plus « Annuler sans avoir » sur une facture validée déjà encaissée (C39, Q79)', function () {
    $invoice = app(DraftContractInvoice::class)->handle($this->contract, $this->agent);
    $charge = $invoice->lines()->whereNull('tax_code_id')->sole();

    Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
        ->callAction('editLine', ['line_id' => $charge->id, 'tax_code_id' => TaxCode::query()->where('code', 'EXTRA_RENTAL_PERIOD')->value('id')])
        ->callAction('validate', ['exempt' => false])
        ->assertHasNoActionErrors()
        ->assertActionVisible('cancelInvoice')
        ->callAction('pay', ['payment_method_id' => cashId(), 'amount' => '100,000'])
        ->assertHasNoActionErrors()
        ->assertActionHidden('cancelInvoice');

    expect($invoice->refresh()->status)->toBe(InvoiceStatus::Validated);
});

it('affiche les codes fiscaux par leur libellé français, jamais par le code interne (C38)', function () {
    $invoice = app(DraftContractInvoice::class)->handle($this->contract, $this->agent);
    $rental = TaxCode::query()->where('code', 'RENTAL')->sole();

    Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
        ->assertSee('— '.e($rental->label).' —', false)
        ->assertDontSee('— RENTAL —', false)
        ->assertSee('Brouillon de facture'); // fil d'Ariane d'un brouillon sans numéro (C39)

    // Options de la liste avec recherche de la fenêtre « Code fiscal et libellé » (chargées côté navigateur).
    $options = (new ReflectionMethod(ViewInvoice::class, 'taxCodes'))->invoke(null);

    expect($options)->toContain(TaxCode::query()->where('code', 'EXTRA_RENTAL_PERIOD')->value('label'))
        ->and(implode(' ', $options))->not->toContain('EXTRA_RENTAL_PERIOD');
});

it('crée un avoir total depuis la facture émise et l\'imprime (E-04)', function () {
    $invoice = app(DraftContractInvoice::class)->handle($this->contract, $this->agent);
    $invoice->lines()->whereNull('tax_code_id')->update(['tax_code_id' => TaxCode::query()->where('code', 'EXTRA_RENTAL_PERIOD')->value('id')]);
    $invoice = app(IssueInvoice::class)->handle(app(ValidateInvoice::class)->handle($invoice, $this->agent), $this->agent);

    // C32 : la page « Créer un avoir » remplace l'ancienne fenêtre ; C33 : profil du siège.
    $this->actingAs(withTwoFactor(userWithProfile(Role::Admin)));

    Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
        ->assertActionVisible('creditNotePage')
        ->assertActionDoesNotExist('creditNote');

    Livewire::test(CreditInvoice::class, ['record' => $invoice->getRouteKey()])
        ->call('chooseMotive', 'rate_error')
        ->set('reason', 'Facture établie au mauvais client')
        ->callAction('validate');

    $note = Invoice::query()->where('type', InvoiceType::CreditNote)->sole();

    expect($note->number)->toBe('AV-000001')
        ->and($invoice->refresh()->status)->toBe(InvoiceStatus::Credited);

    $this->get(route('filament.admin.documents.invoice', ['invoice' => $note->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

it('limite les listes et les documents à l\'agence de l\'utilisateur (RG-13)', function () {
    $invoice = app(DraftContractInvoice::class)->handle($this->contract, $this->agent);

    Livewire::test(ListInvoices::class)->assertCanSeeTableRecords([$invoice]);

    $this->actingAs($this->agentSousse);

    Livewire::test(ListInvoices::class)->assertCanNotSeeTableRecords([$invoice]);
    $this->get(InvoiceResource::getUrl('view', ['record' => $invoice]))->assertNotFound();
    // Un brouillon n'a pas de PDF, et rien d'une autre agence n'est servi.
    $this->get(route('filament.admin.documents.invoice', ['invoice' => $invoice->id]))->assertNotFound();
});

it('ouvre et clôture la caisse depuis le journal, écart motivé (E-09)', function () {
    $session = CashSession::query()->withoutGlobalScopes()->sole();

    Livewire::test(ListCashSessions::class)
        ->assertCanSeeTableRecords([$session])
        ->callAction(TestAction::make('close')->table($session), ['counted_amount' => '5,000'])
        ->assertNotified();

    expect($session->refresh()->isOpen())->toBeTrue();

    Livewire::test(ListCashSessions::class)
        ->callAction(TestAction::make('close')->table($session), ['counted_amount' => '5,000', 'difference_reason' => 'Fond de caisse oublié au comptage'])
        ->assertHasNoActionErrors();

    expect($session->refresh()->difference_amount?->toDecimalString())->toBe('5.000');

    CarbonImmutable::setTestNow('2027-03-14 08:00');

    Livewire::test(ListCashSessions::class)
        ->callAction('open', ['agency_id' => $this->sfax->id, 'opening_amount' => '100'])
        ->assertHasNoActionErrors();

    expect(CashSession::query()->withoutGlobalScopes()->whereNull('closed_at')->sole()->opening_amount->toDecimalString())->toBe('100.000');
});

it('reçoit la caution, la liste en cours, puis la restitue depuis le contrat (F-01, F-03, F-08)', function () {
    $this->contract->forceFill(['status' => ContractStatus::Active, 'returned_at' => null, 'deposit_expected_amount' => '500.000'])->save();

    Livewire::test(ViewContract::class, ['record' => $this->contract->getRouteKey()])
        ->callAction('receiveDeposit', ['amount' => '500', 'payment_method_id' => cashId()])
        ->assertHasNoActionErrors();

    $deposit = Deposit::query()->sole();

    expect($deposit->receipt_number)->toBe('CAU-2027-00001');

    Livewire::test(ListDeposits::class)->assertCanSeeTableRecords([$deposit]);
    $this->get(route('filament.admin.documents.deposit', ['deposit' => $deposit->id]))->assertOk();

    $this->contract->forceFill(['status' => ContractStatus::Returned, 'returned_at' => now()])->save();

    Livewire::test(ViewContract::class, ['record' => $this->contract->getRouteKey()])
        ->callAction('refundDeposit', ['payment_method_id' => cashId()])
        ->assertHasNoActionErrors();

    expect($deposit->refresh()->remaining()->isZero())->toBeTrue();

    Livewire::test(ListDeposits::class)->assertCanNotSeeTableRecords([$deposit]);
});

it('enregistre un acompte de réservation et l\'annule depuis les encaissements (D37, RG-11)', function () {
    $reservation = Reservation::query()->create([
        'number' => 'RES-2027-00001', 'agency_id' => $this->sfax->id, 'return_agency_id' => $this->sfax->id, 'customer_id' => $this->customer->id,
        'vehicle_category_id' => $this->contract->vehicle_category_id, 'starts_at' => '2027-04-10 09:00', 'ends_at' => '2027-04-13 09:00',
        'status' => ReservationStatus::Confirmed, 'channel' => 'counter', 'quote' => [], 'estimated_total_amount' => '300.000', 'discount_amount' => '0.000',
    ]);

    Livewire::test(ViewReservation::class, ['record' => $reservation->getRouteKey()])
        ->callAction('deposit', ['payment_method_id' => cashId(), 'amount' => '100'])
        ->assertHasNoActionErrors();

    $payment = Payment::query()->sole();

    expect($payment->reservation_id)->toBe($reservation->id);

    Livewire::test(ListPayments::class)
        ->assertCanSeeTableRecords([$payment])
        ->callAction(TestAction::make('cancel')->table($payment), ['reason' => 'Acompte saisi par erreur'])
        ->assertHasNoActionErrors();

    expect($payment->refresh()->status)->toBe(Payment::CANCELLED);
    $this->get(route('filament.admin.documents.payment', ['payment' => $payment->id]))->assertOk();
});
