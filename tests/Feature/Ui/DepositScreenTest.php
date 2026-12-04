<?php

use App\Domain\Billing\Actions\IssueInvoice;
use App\Domain\Billing\Actions\ManageLineJustifications;
use App\Domain\Billing\Actions\ValidateInvoice;
use App\Domain\Billing\Cash\CashRegister;
use App\Domain\Billing\Deposits\DepositDesk;
use App\Enums\ApprovalStatus;
use App\Enums\ContractStatus;
use App\Enums\InvoiceLineNature;
use App\Enums\InvoiceType;
use App\Enums\JustificationKind;
use App\Filament\Resources\Deposits\DepositResource;
use App\Filament\Resources\Deposits\Pages\ViewDeposit;
use App\Models\Agency;
use App\Models\ApprovalRequest;
use App\Models\CashSession;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Deposit;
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
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Fiche de caution (BO-Caution-Detail) : montants, retenue en attente décidée par le super
 * admin seul (F-05), état « en attente » pour l'agence. Caution, facture et retenue créées
 * par le domaine, comme dans DepositTest.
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
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $customer = Customer::factory()->create(['origin_agency_id' => $this->sfax->id]);
    $vehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => VehicleCategory::factory()->create()->id]);

    $this->contract = Contract::query()->create([
        'number' => 'CTR-2027-00001', 'agency_id' => $this->sfax->id, 'return_agency_id' => $this->sfax->id, 'vehicle_id' => $vehicle->id,
        'vehicle_category_id' => $vehicle->vehicle_category_id, 'customer_id' => $customer->id, 'starts_at' => '2027-03-10 09:00',
        'ends_at' => '2027-03-13 09:00', 'departed_at' => '2027-03-10 09:00', 'status' => ContractStatus::Active,
        'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL, 'daily_rate_amount' => '100.000',
        'rental_amount' => '300.000', 'options_amount' => '0.000', 'total_amount' => '300.000', 'quote' => [], 'deposit_expected_amount' => '500.000',
    ]);

    $register = app(CashRegister::class);
    $register->open($this->sfax, '0', $this->agent);
    $this->deposit = app(DepositDesk::class)->receive($this->contract, ['amount' => '500,000', 'payment_method_id' => (int) PaymentMethod::query()->where('code', 'cash')->value('id')], $this->agent);

    // Retour, facture de frais émise, puis demande de retenue (domaine).
    CarbonImmutable::setTestNow('2027-03-13 09:30');
    $this->contract->forceFill(['status' => ContractStatus::Returned, 'returned_at' => now()])->save();
    $open = CashSession::query()->withoutGlobalScopes()->whereNull('closed_at')->where('agency_id', $this->sfax->id)->first();
    $register->close($open, CashRegister::expected($open)->toDecimalString(), null, $this->agent);
    $register->open($this->sfax, '0', $this->agent);

    $upload = function (string $name): string {
        $path = PrivateFiles::UPLOAD_DIRECTORY.'/'.$name;
        Storage::disk(PrivateFiles::DISK)->put($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");

        return $path;
    };

    $invoice = Invoice::query()->create(['agency_id' => $this->sfax->id, 'type' => InvoiceType::Supplementary, 'customer_id' => $customer->id, 'contract_id' => $this->contract->id]);
    InvoiceLine::query()->create([
        'invoice_id' => $invoice->id, 'position' => 1, 'nature' => InvoiceLineNature::Free, 'tax_code_id' => TaxCode::query()->where('code', 'REPAIR_SERVICE')->value('id'),
        'label' => 'Réparation de la portière', 'quantity' => '1.000', 'unit_amount_excl_tax' => '100.000', 'total_excl_tax_amount' => '100.000',
    ]);
    app(ManageLineJustifications::class)->attachDocument($invoice->lines()->sole(), JustificationKind::RepairQuote, $upload('devis.pdf'), 'Devis du carrossier', $this->agent);
    $invoice = app(IssueInvoice::class)->handle(app(ValidateInvoice::class)->handle($invoice, $this->agent), $this->agent);

    $this->request = app(DepositDesk::class)->requestRetention($this->deposit, [
        'amount' => '120,000', 'reason' => 'Portière enfoncée au retour, constat signé', 'invoice_id' => $invoice->id, 'file' => $upload('constat.pdf'),
    ], $this->agent);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('montre au super admin la retenue en attente avec sa décision', function (): void {
    $this->actingAs($this->superAdmin)->get(DepositResource::getUrl('view', ['record' => $this->deposit]))
        ->assertOk()
        ->assertSee('Caution · CTR-2027-00001')
        ->assertSee('Retenue à approuver')
        ->assertSee('Retenue en attente de votre approbation (F-05)')
        ->assertSee('Portière enfoncée au retour, constat signé')
        ->assertSee('Approuver la retenue de 120,000 DT')
        ->assertSee('Refuser la retenue')
        ->assertSee('La restitution sera possible après la décision sur la retenue.');
});

it('montre à l’agence l’état « en attente », sans décision', function (): void {
    $this->actingAs($this->agent)->get(DepositResource::getUrl('view', ['record' => $this->deposit]))
        ->assertOk()
        ->assertSee('Retenue en attente')
        ->assertDontSee('Approuver la retenue de')
        ->assertDontSee('Retenue en attente de votre approbation');
});

it('approuve la retenue depuis la fiche par l’action du domaine', function (): void {
    $this->actingAs($this->superAdmin);

    Livewire::test(ViewDeposit::class, ['record' => $this->deposit->getRouteKey()])
        ->callAction(TestAction::make('approveRetention'), ['comment' => null])
        ->assertNotified('Retenue approuvée');

    expect(ApprovalRequest::query()->find($this->request->id)?->status)->toBe(ApprovalStatus::Approved);
});

it('exige un motif pour refuser la retenue', function (): void {
    $this->actingAs($this->superAdmin);

    Livewire::test(ViewDeposit::class, ['record' => $this->deposit->getRouteKey()])
        ->callAction(TestAction::make('rejectRetention'), ['comment' => ''])
        ->assertHasActionErrors(['comment' => 'required']);

    expect(ApprovalRequest::query()->find($this->request->id)?->status)->toBe(ApprovalStatus::Pending)
        ->and(Deposit::query()->find($this->deposit->id))->not->toBeNull();
});
