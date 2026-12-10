<?php

use App\Domain\Billing\Actions\CancelInvoice;
use App\Domain\Billing\Actions\CreateCreditNote;
use App\Domain\Billing\Actions\DraftContractInvoice;
use App\Domain\Billing\Actions\EditInvoiceDraft;
use App\Domain\Billing\Actions\IssueInvoice;
use App\Domain\Billing\Actions\SettleCreditNote;
use App\Domain\Billing\Actions\ValidateInvoice;
use App\Domain\Billing\Cash\CashRegister;
use App\Domain\Billing\Deposits\DepositDesk;
use App\Domain\Billing\Exceptions\CashException;
use App\Domain\Billing\Exceptions\CreditNoteException;
use App\Domain\Billing\Exceptions\DepositException;
use App\Domain\Billing\Exceptions\InvoiceDraftException;
use App\Domain\Billing\Exceptions\InvoiceValidationException;
use App\Domain\Billing\Exceptions\PaymentException;
use App\Domain\Billing\Payments\CancelPayment;
use App\Domain\Billing\Payments\PaymentAllocator;
use App\Domain\Billing\Payments\RecordPayment;
use App\Domain\Billing\Payments\RecordReminder;
use App\Enums\ContractStatus;
use App\Enums\InvoiceLineNature;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Filament\Resources\CashSessions\CashSessionResource;
use App\Filament\Resources\CashSessions\Pages\ListCashSessions;
use App\Filament\Resources\Deposits\DepositResource;
use App\Filament\Resources\Deposits\Pages\ViewDeposit;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Resources\Payments\PaymentResource;
use App\Models\Agency;
use App\Models\CashSession;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\TaxCode;
use App\Models\User;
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

uses(RefreshDatabase::class);

/*
 * Droits de la phase 6 (lot L15) : matrice par profil sur les écrans et les documents de
 * facturation, et **scénario 12** rejoué par type de document (facture, avoir,
 * encaissement, caisse, caution) : un agent de Sfax agit sur un document de Sousse, à
 * trois niveaux — policy, action de domaine, requête directe (page, action Livewire
 * falsifiée, PDF).
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-13 10:00');
    Storage::fake(PrivateFiles::DISK);
    $this->seed(FiscalReferenceSeeder::class);
    $this->seed(PaymentMethodSeeder::class);
    PaymentMethod::query()->update(['is_active' => true]);
    Company::query()->forceCreate(['id' => Company::SINGLETON_ID, 'legal_name' => 'Aviator SARL', 'invoice_legal_mentions' => 'Mentions de test']);

    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->users = [
        'super admin' => withTwoFactor(userWithProfile(Role::SuperAdmin)),
        'admin' => withTwoFactor(userWithProfile(Role::Admin)),
        'agent de Sfax' => userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]),
    ];
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);

    $this->sfaxDocs = billingDocuments($this->sfax, $this->users['agent de Sfax'], 1);
    $this->sousseDocs = billingDocuments($this->sousse, $this->agentSousse, 2);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * Documents d'une agence : contrat restitué, caution, facture émise réglée en partie,
 * avoir, brouillon, facture validée non émise, encaissement, caisse ouverte.
 *
 * @return array{contract: Contract, deposit: Deposit, issued: Invoice, note: Invoice, draft: Invoice, validated: Invoice, payment: Payment, session: CashSession}
 */
function billingDocuments(Agency $agency, User $agent, int $n): array
{
    $customer = Customer::factory()->create(['origin_agency_id' => $agency->id]);
    $vehicle = Vehicle::factory()->create(['agency_id' => $agency->id, 'vehicle_category_id' => VehicleCategory::factory()->create()->id]);
    $contract = Contract::query()->create([
        'number' => "CTR-2027-0000{$n}", 'agency_id' => $agency->id, 'return_agency_id' => $agency->id, 'vehicle_id' => $vehicle->id,
        'vehicle_category_id' => $vehicle->vehicle_category_id, 'customer_id' => $customer->id, 'starts_at' => '2027-03-10 09:00',
        'ends_at' => '2027-03-13 09:00', 'departed_at' => '2027-03-10 09:00', 'status' => ContractStatus::Active,
        'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL, 'daily_rate_amount' => '100.000',
        'rental_amount' => '300.000', 'options_amount' => '0.000', 'total_amount' => '300.000', 'deposit_expected_amount' => '500.000',
        'quote' => ['days' => array_fill(0, 3, ['date' => null, 'season' => null, 'daily_amount' => '100.000'])],
    ]);
    $session = app(CashRegister::class)->open($agency, '0', $agent);
    $cash = (int) PaymentMethod::query()->where('code', 'cash')->value('id');
    $deposit = app(DepositDesk::class)->receive($contract, ['amount' => '500', 'payment_method_id' => $cash], $agent);
    $contract->forceFill(['status' => ContractStatus::Returned, 'returned_at' => '2027-03-13 09:30'])->save();

    $issued = app(IssueInvoice::class)->handle(app(ValidateInvoice::class)->handle(app(DraftContractInvoice::class)->handle($contract, $agent), $agent), $agent);
    // C33 : l'avoir est créé par un profil du siège.
    $note = app(CreateCreditNote::class)->handle($issued, [$issued->lines()->value('id') => '10'], 'Geste commercial accordé au client', userWithProfile(Role::Admin));
    $payment = app(RecordPayment::class)->handle([
        'agency_id' => $agency->id, 'customer_id' => $customer->id, 'payment_method_id' => $cash, 'amount' => '200', 'allocations' => [$issued->id => '100'],
    ], $agent);

    $line = fn (Invoice $invoice) => InvoiceLine::query()->create([
        'invoice_id' => $invoice->id, 'position' => 1, 'nature' => InvoiceLineNature::Free, 'tax_code_id' => TaxCode::query()->where('code', 'RENTAL')->value('id'),
        'label' => 'Location', 'quantity' => '1.000', 'unit_amount_excl_tax' => '50.000', 'total_excl_tax_amount' => '50.000',
    ]);
    $draft = Invoice::query()->create(['agency_id' => $agency->id, 'type' => InvoiceType::Invoice, 'customer_id' => $customer->id]);
    $line($draft);
    $validated = Invoice::query()->create(['agency_id' => $agency->id, 'type' => InvoiceType::Invoice, 'customer_id' => $customer->id]);
    $line($validated);
    $validated = app(ValidateInvoice::class)->handle($validated, $agent);

    return compact('contract', 'deposit', 'issued', 'note', 'draft', 'validated', 'payment', 'session');
}

/**
 * Code HTTP attendu pour chaque écran : super admin, admin, agent de Sfax.
 *
 * @return array<string, array{callable(): string, int, int, int}>
 */
function phase6Screens(): array
{
    $sfax = fn (string $key) => test()->sfaxDocs[$key];
    $sousse = fn (string $key) => test()->sousseDocs[$key];

    return [
        'factures : liste' => [fn () => InvoiceResource::getUrl('index'), 200, 200, 200],
        'facture de Sfax' => [fn () => InvoiceResource::getUrl('view', ['record' => $sfax('issued')]), 200, 200, 200],
        'facture de Sousse' => [fn () => InvoiceResource::getUrl('view', ['record' => $sousse('issued')]), 200, 200, 404],
        'avoir de Sousse' => [fn () => InvoiceResource::getUrl('view', ['record' => $sousse('note')]), 200, 200, 404],
        // C33 : avoir réservé au siège, même sur une facture de l'agence de l'utilisateur.
        'nouvel avoir sur la facture de Sfax' => [fn () => InvoiceResource::getUrl('credit', ['record' => $sfax('issued')]), 200, 200, 403],
        'encaissements' => [fn () => PaymentResource::getUrl('index'), 200, 200, 200],
        'journal de caisse' => [fn () => CashSessionResource::getUrl('index'), 200, 200, 200],
        'cautions' => [fn () => DepositResource::getUrl('index'), 200, 200, 200],
        // Scénario 12, ajouté en phase 9 (L17) : fiche de la caution elle-même.
        'caution de Sfax' => [fn () => DepositResource::getUrl('view', ['record' => $sfax('deposit')]), 200, 200, 200],
        'caution de Sousse' => [fn () => DepositResource::getUrl('view', ['record' => $sousse('deposit')]), 200, 200, 404],
        'PDF de la facture de Sfax' => [fn () => route('filament.admin.documents.invoice', ['invoice' => $sfax('issued')->id]), 200, 200, 200],
        'PDF de la facture de Sousse' => [fn () => route('filament.admin.documents.invoice', ['invoice' => $sousse('issued')->id]), 200, 200, 404],
        'PDF de l\'avoir de Sousse' => [fn () => route('filament.admin.documents.invoice', ['invoice' => $sousse('note')->id]), 200, 200, 404],
        'PDF d\'un brouillon' => [fn () => route('filament.admin.documents.invoice', ['invoice' => $sfax('draft')->id]), 404, 404, 404],
        'reçu de caution de Sousse' => [fn () => route('filament.admin.documents.deposit', ['deposit' => $sousse('deposit')->id]), 200, 200, 404],
        'reçu d\'encaissement de Sousse' => [fn () => route('filament.admin.documents.payment', ['payment' => $sousse('payment')->id]), 200, 200, 404],
        'reçu d\'encaissement de Sfax' => [fn () => route('filament.admin.documents.payment', ['payment' => $sfax('payment')->id]), 200, 200, 200],
    ];
}

it('applique la matrice des droits de la phase 6 à chaque profil', function (string $profile, int $column) {
    $this->actingAs($this->users[$profile]);
    $failures = [];

    foreach (phase6Screens() as $screen => $expected) {
        $status = $this->get($expected[0]())->baseResponse->getStatusCode();

        if ($status !== $expected[$column]) {
            $failures[] = "{$screen} : {$status} au lieu de {$expected[$column]}";
        }
    }

    expect($failures)->toBe([]);
})->with([
    'super admin' => ['super admin', 1],
    'admin' => ['admin', 2],
    'agent de Sfax' => ['agent de Sfax', 3],
]);

it('ne montre à l\'agent de Sfax que les documents de son agence dans les listes (RG-13)', function () {
    $this->actingAs($this->users['agent de Sfax']);

    Livewire::test(ListInvoices::class)
        ->assertCanSeeTableRecords([$this->sfaxDocs['issued'], $this->sfaxDocs['note']])
        ->assertCanNotSeeTableRecords([$this->sousseDocs['issued'], $this->sousseDocs['note'], $this->sousseDocs['draft']]);
    Livewire::test(ListPayments::class)
        ->assertCanSeeTableRecords([$this->sfaxDocs['payment']])
        ->assertCanNotSeeTableRecords([$this->sousseDocs['payment']]);
    Livewire::test(ListCashSessions::class)
        ->assertCanSeeTableRecords([$this->sfaxDocs['session']])
        ->assertCanNotSeeTableRecords([$this->sousseDocs['session']]);
});

// --- Scénario 12 par type de document ---------------------------------------------------------

it('refuse à l\'agent de Sfax les documents de Sousse au niveau de la policy', function () {
    $agent = $this->users['agent de Sfax'];
    $s = $this->sousseDocs;

    expect($agent->can('view', $s['issued']))->toBeFalse()
        ->and($agent->can('update', $s['draft']))->toBeFalse()
        ->and($agent->can('validate', $s['draft']))->toBeFalse()
        ->and($agent->can('issue', $s['validated']))->toBeFalse()
        ->and($agent->can('cancel', $s['validated']))->toBeFalse()
        ->and($agent->can('creditNote', $s['issued']))->toBeFalse()
        ->and($agent->can('settle', $s['note']))->toBeFalse()
        ->and($agent->can('remind', $s['issued']))->toBeFalse()
        ->and($agent->can('createForContract', [Invoice::class, $s['contract']]))->toBeFalse()
        ->and($agent->can('view', $s['payment']))->toBeFalse()
        ->and($agent->can('allocate', $s['payment']))->toBeFalse()
        ->and($agent->can('cancel', $s['payment']))->toBeFalse()
        ->and($agent->can('view', $s['session']))->toBeFalse()
        ->and($agent->can('close', $s['session']))->toBeFalse()
        ->and($agent->can('view', $s['deposit']))->toBeFalse()
        ->and($agent->can('refund', $s['deposit']))->toBeFalse()
        ->and($agent->can('retain', $s['deposit']))->toBeFalse()
        // Personne ne supprime ni ne modifie un document numéroté.
        ->and($this->users['super admin']->can('delete', $s['issued']))->toBeFalse()
        ->and($this->users['super admin']->can('update', $s['issued']))->toBeFalse()
        ->and($this->users['super admin']->can('delete', $s['payment']))->toBeFalse()
        ->and($this->users['super admin']->can('delete', $s['deposit']))->toBeFalse()
        ->and($agent->can('view', $this->sfaxDocs['issued']))->toBeTrue();
});

it('refuse à l\'agent de Sfax chaque action du domaine sur un document de Sousse', function (Closure $action, string $exception) {
    $states = [
        'invoice' => $this->sousseDocs['issued']->status, 'payment' => $this->sousseDocs['payment']->status,
        'deposit' => $this->sousseDocs['deposit']->remaining()->toDecimalString(), 'session' => $this->sousseDocs['session']->closed_at,
    ];

    expect(fn () => $action($this->sousseDocs, $this->users['agent de Sfax']))->toThrow($exception, 'non autorisée')
        ->and($this->sousseDocs['issued']->refresh()->status)->toBe($states['invoice'])
        ->and($this->sousseDocs['payment']->refresh()->status)->toBe($states['payment'])
        ->and($this->sousseDocs['deposit']->refresh()->remaining()->toDecimalString())->toBe($states['deposit'])
        ->and($this->sousseDocs['session']->refresh()->closed_at)->toBe($states['session']);
})->with([
    'facture : brouillon depuis le contrat' => [fn (array $s, User $u) => app(DraftContractInvoice::class)->handle($s['contract'], $u), InvoiceDraftException::class],
    'facture : ligne libre' => [fn (array $s, User $u) => app(EditInvoiceDraft::class)->addFreeLine($s['draft'], ['label' => 'Ajout', 'quantity' => '1', 'unit_amount' => '1'], $u), InvoiceDraftException::class],
    'facture : abandon du brouillon' => [fn (array $s, User $u) => app(EditInvoiceDraft::class)->discard($s['draft'], $u), InvoiceDraftException::class],
    'facture : validation' => [fn (array $s, User $u) => app(ValidateInvoice::class)->handle($s['draft'], $u), InvoiceValidationException::class],
    'facture : émission' => [fn (array $s, User $u) => app(IssueInvoice::class)->handle($s['validated'], $u), InvoiceValidationException::class],
    'facture : annulation' => [fn (array $s, User $u) => app(CancelInvoice::class)->handle($s['validated'], 'Annulation par une autre agence', $u), InvoiceValidationException::class],
    'facture : relance' => [fn (array $s, User $u) => app(RecordReminder::class)->handle($s['issued'], ['channel' => 'phone'], $u), PaymentException::class],
    'avoir : création' => [fn (array $s, User $u) => app(CreateCreditNote::class)->handle($s['issued'], null, 'Avoir saisi par une autre agence', $u), CreditNoteException::class],
    'avoir : remboursement' => [fn (array $s, User $u) => app(SettleCreditNote::class)->refund($s['note'], '1', PaymentMethod::query()->where('code', 'transfer')->sole(), 'VIR-1', $u), CreditNoteException::class],
    'encaissement : saisie' => [fn (array $s, User $u) => app(RecordPayment::class)->handle(['agency_id' => $s['contract']->agency_id, 'customer_id' => $s['contract']->customer_id, 'payment_method_id' => PaymentMethod::query()->where('code', 'cash')->value('id'), 'amount' => '10'], $u), PaymentException::class],
    'encaissement : imputation' => [fn (array $s, User $u) => app(PaymentAllocator::class)->allocate($s['payment'], [$s['issued']->id => '10'], $u), PaymentException::class],
    'encaissement : annulation' => [fn (array $s, User $u) => app(CancelPayment::class)->handle($s['payment'], 'Annulation par une autre agence', $u), PaymentException::class],
    'caisse : ouverture' => [fn (array $s, User $u) => app(CashRegister::class)->open(Agency::query()->findOrFail($s['session']->agency_id), '0', $u), CashException::class],
    'caisse : clôture' => [fn (array $s, User $u) => app(CashRegister::class)->close($s['session'], '0', 'Clôture par une autre agence', $u), CashException::class],
    'caution : restitution' => [fn (array $s, User $u) => app(DepositDesk::class)->refund($s['deposit'], null, ['payment_method_id' => PaymentMethod::query()->where('code', 'cash')->value('id')], $u), DepositException::class],
    'caution : retenue' => [fn (array $s, User $u) => app(DepositDesk::class)->requestRetention($s['deposit'], ['amount' => '10', 'reason' => 'Retenue par une autre agence', 'invoice_id' => $s['issued']->id, 'file' => 'uploads/x.pdf'], $u), DepositException::class],
]);

it('refuse à l\'agent de Sfax les pages et les actions Livewire des documents de Sousse, même appelées directement', function () {
    $this->actingAs($this->users['agent de Sfax']);

    Livewire::test(ViewInvoice::class, ['record' => $this->sousseDocs['issued']->getRouteKey()])->assertNotFound();
    Livewire::test(ViewInvoice::class, ['record' => $this->sousseDocs['draft']->getRouteKey()])->assertNotFound();
    Livewire::test(ViewDeposit::class, ['record' => $this->sousseDocs['deposit']->getRouteKey()])->assertNotFound();

    // Action de ligne falsifiée sur la caisse de Sousse : hors de la portée de la liste.
    try {
        Livewire::test(ListCashSessions::class)->callAction(TestAction::make('close')->table($this->sousseDocs['session']), ['counted_amount' => '0']);
    } catch (Throwable) {
        // Le composant refuse l'enregistrement hors de portée : rien n'est écrit.
    }

    expect($this->sousseDocs['session']->refresh()->isOpen())->toBeTrue()
        ->and($this->sousseDocs['draft']->refresh()->status)->toBe(InvoiceStatus::Draft);
});

it('n\'exécute pas une action masquée appelée directement sur une facture émise de sa propre agence', function () {
    $this->actingAs($this->users['agent de Sfax']);
    $issued = $this->sfaxDocs['issued'];

    Livewire::test(ViewInvoice::class, ['record' => $issued->getRouteKey()])
        ->assertActionHidden('validate')
        ->assertActionHidden('discard')
        ->assertActionHidden('cancelInvoice')
        // Requête Livewire falsifiée : montage et exécution directs d'actions masquées.
        ->call('mountAction', 'discard')
        ->call('callMountedAction')
        ->call('mountAction', 'cancelInvoice')
        ->set('mountedActions.0.data.reason', 'Tentative directe sur une facture émise')
        ->call('callMountedAction');

    expect($issued->refresh()->status)->toBe(InvoiceStatus::Issued)
        ->and(Invoice::query()->whereKey($issued->id)->exists())->toBeTrue();
});

it('réserve la création d\'un avoir aux profils du siège, même sur une facture de l\'agence (C33)', function () {
    $issued = $this->sfaxDocs['issued'];

    expect($this->users['agent de Sfax']->can('creditNote', $issued))->toBeFalse()
        ->and($this->users['admin']->can('creditNote', $issued))->toBeTrue()
        ->and($this->users['super admin']->can('creditNote', $issued))->toBeTrue()
        ->and(fn () => app(CreateCreditNote::class)->handle($issued, null, 'Avoir saisi par l\'agence', $this->users['agent de Sfax']))
        ->toThrow(CreditNoteException::class, 'non autorisée');
});
