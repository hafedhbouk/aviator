<?php

use App\Domain\Billing\Actions\DraftContractInvoice;
use App\Domain\Billing\Actions\IssueInvoice;
use App\Domain\Billing\Actions\ValidateInvoice;
use App\Enums\ChargeNature;
use App\Enums\ContractStatus;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Invoices\Pages\CreditInvoice;
use App\Models\Agency;
use App\Models\Company;
use App\Models\Contract;
use App\Models\ContractCharge;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\TaxCode;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use Carbon\CarbonImmutable;
use Database\Seeders\FiscalReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Nouvel avoir (BO-Avoir) : lignes (totalité, partiel, non créditée), motif en cartes,
 * validation transmise au domaine (CreateCreditNote, E-04, RG-07) ; droits de la policy
 * existante (agence de la facture, RG-13 ; la fiche UI réserve l'avoir à SA et AS : C33).
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-13 10:00');
    Storage::fake(PrivateFiles::DISK);
    $this->seed(FiscalReferenceSeeder::class);
    Company::query()->forceCreate(['id' => Company::SINGLETON_ID, 'legal_name' => 'Aviator SARL', 'invoice_legal_mentions' => 'Mentions de test']);

    $sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $sfax->id]);
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $customer = Customer::factory()->create(['origin_agency_id' => $sfax->id]);
    $vehicle = Vehicle::factory()->create(['agency_id' => $sfax->id, 'vehicle_category_id' => VehicleCategory::factory()->create()->id]);

    $contract = Contract::query()->create([
        'number' => 'CTR-2027-00001', 'agency_id' => $sfax->id, 'return_agency_id' => $sfax->id, 'vehicle_id' => $vehicle->id,
        'vehicle_category_id' => $vehicle->vehicle_category_id, 'customer_id' => $customer->id, 'starts_at' => '2027-03-10 09:00',
        'ends_at' => '2027-03-13 09:00', 'departed_at' => '2027-03-10 09:00', 'returned_at' => '2027-03-13 09:30', 'status' => ContractStatus::Returned,
        'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL, 'daily_rate_amount' => '100.000',
        'rental_amount' => '300.000', 'options_amount' => '0.000', 'total_amount' => '300.000',
        'quote' => ['days' => array_fill(0, 3, ['date' => null, 'season' => null, 'daily_amount' => '100.000'])],
    ]);
    ContractCharge::query()->create([
        'contract_id' => $contract->id, 'nature' => ChargeNature::LateReturn, 'label' => 'Retard de restitution', 'quantity' => '1.000',
        'unit_amount' => '100.000', 'amount' => '100.000', 'calculation' => [],
    ]);

    $invoice = app(DraftContractInvoice::class)->handle($contract, $this->agent);
    $invoice->lines()->whereNull('tax_code_id')->update(['tax_code_id' => TaxCode::query()->where('code', 'EXTRA_RENTAL_PERIOD')->value('id')]);
    $this->invoice = app(IssueInvoice::class)->handle(app(ValidateInvoice::class)->handle($invoice, $this->agent), $this->agent);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('affiche les lignes, les motifs et l’aperçu de l’avoir', function (): void {
    $this->actingAs($this->admin)->get(InvoiceResource::getUrl('credit', ['record' => $this->invoice]))
        ->assertOk()
        ->assertSee('Nouvel avoir')
        ->assertSee('Sur la facture validée '.$this->invoice->number)
        ->assertSee('Lignes de la facture à créditer')
        ->assertSee('Retard de restitution')
        ->assertSee('Restitution anticipée (D-08)')
        ->assertSee('attribué à la validation')
        ->assertSee('Choisissez un motif.');
});

it('crée un avoir partiel ligne par ligne avec le motif choisi', function (): void {
    $this->actingAs($this->admin);
    $lines = $this->invoice->lines()->orderBy('position')->get();
    $component = Livewire::test(CreditInvoice::class, ['record' => $this->invoice->getRouteKey()]);

    foreach ($lines as $line) {
        $component->set("modes.{$line->id}", 'none');
    }

    $component->set("modes.{$lines->first()->id}", 'partial')
        ->set("partials.{$lines->first()->id}", '50,000')
        ->call('chooseMotive', 'goodwill')
        ->assertSet('reason', 'Geste commercial')
        ->assertSee('−50,000 DT')
        ->callAction('validate');

    $note = Invoice::query()->where('type', InvoiceType::CreditNote)->sole();

    expect($note->number)->toBe('AV-000001')
        ->and($note->credit_reason)->toBe('Geste commercial')
        ->and($note->total_excl_tax_amount->toDecimalString())->toBe('50.000')
        ->and($this->invoice->refresh()->status)->toBe(InvoiceStatus::Issued);
});

it('propose la page depuis la fiche et la refuse à une autre agence (RG-13)', function (): void {
    $this->actingAs($this->admin)->get(InvoiceResource::getUrl('view', ['record' => $this->invoice]))
        ->assertOk()
        ->assertSee(InvoiceResource::getUrl('credit', ['record' => $this->invoice]), false);

    $sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->actingAs(userWithProfile(Role::AgencyUser, ['agency_id' => $sousse->id]))
        ->get(InvoiceResource::getUrl('credit', ['record' => $this->invoice]))
        ->assertNotFound();
});
