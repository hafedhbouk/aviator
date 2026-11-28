<?php

use App\Domain\Billing\Actions\IssueInvoice;
use App\Domain\Billing\Actions\ValidateInvoice;
use App\Domain\Billing\ElectronicInvoicing\DisabledProvider;
use App\Domain\Billing\ElectronicInvoicing\ElectronicInvoicingDisabled;
use App\Domain\Billing\ElectronicInvoicing\ElectronicInvoicingProvider;
use App\Domain\Billing\ElectronicInvoicing\SubmissionResult;
use App\Domain\Billing\ElectronicInvoicing\SubmitElectronicInvoice;
use App\Domain\Billing\Exceptions\InvoiceLockedException;
use App\Enums\ElectronicInvoiceStatus;
use App\Enums\InvoiceLineNature;
use App\Enums\InvoiceType;
use App\Models\Agency;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ElectronicInvoiceSubmission;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\TaxCode;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use Database\Seeders\FiscalReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

/*
 * Facturation électronique, structure seulement (phase 6, lot L12, E13, référentiel
 * §7.4) : fournisseur désactivé par défaut, aucune transmission ni simulation, champs de
 * suivi sur la facture, table des envois prête pour le connecteur TTN (Q16, Q84).
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake(PrivateFiles::DISK);
    $this->seed(FiscalReferenceSeeder::class);
    Company::query()->forceCreate(['id' => Company::SINGLETON_ID, 'legal_name' => 'Aviator SARL', 'invoice_legal_mentions' => 'Mentions de test']);
    $agency = Agency::factory()->create();
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $agency->id]);
    $customer = Customer::factory()->create(['origin_agency_id' => $agency->id]);

    $draft = Invoice::query()->create(['agency_id' => $agency->id, 'type' => InvoiceType::Invoice, 'customer_id' => $customer->id]);
    InvoiceLine::query()->create([
        'invoice_id' => $draft->id, 'position' => 1, 'nature' => InvoiceLineNature::Free, 'tax_code_id' => TaxCode::query()->where('code', 'RENTAL')->value('id'),
        'label' => 'Location', 'quantity' => '1.000', 'unit_amount_excl_tax' => '100.000', 'total_excl_tax_amount' => '100.000',
    ]);
    $this->invoice = app(IssueInvoice::class)->handle(app(ValidateInvoice::class)->handle($draft, $this->agent), $this->agent);
});

it('utilise par défaut le fournisseur désactivé : aucune transmission, aucun envoi enregistré (E13)', function () {
    $provider = app(ElectronicInvoicingProvider::class);

    expect($provider)->toBeInstanceOf(DisabledProvider::class)
        ->and($provider->isEnabled())->toBeFalse()
        ->and(fn () => $provider->submit($this->invoice))->toThrow(ElectronicInvoicingDisabled::class)
        ->and(fn () => app(SubmitElectronicInvoice::class)->handle($this->invoice, $this->agent))->toThrow(ElectronicInvoicingDisabled::class, 'non activée')
        ->and(ElectronicInvoiceSubmission::query()->count())->toBe(0)
        ->and($this->invoice->refresh()->electronic_status)->toBe(ElectronicInvoiceStatus::NotSubmitted)
        ->and($this->invoice->electronic_reference)->toBeNull();
});

it('refuse un fournisseur inconnu plutôt que d\'en simuler un', function () {
    config(['aviator.electronic_invoicing.provider' => 'ttn']);

    expect(fn () => app(ElectronicInvoicingProvider::class))->toThrow(InvalidArgumentException::class, 'seul « disabled » existe');
});

it('garde la facture émise verrouillée, sauf ses champs de suivi électronique', function () {
    $this->invoice->forceFill(['electronic_status' => ElectronicInvoiceStatus::Pending, 'electronic_reference' => 'REF-TEST'])->save();

    expect($this->invoice->refresh()->electronic_status)->toBe(ElectronicInvoiceStatus::Pending)
        ->and(fn () => $this->invoice->forceFill(['total_due_amount' => '1.000'])->save())->toThrow(InvoiceLockedException::class);
});

it('trace l\'envoi et la référence rendue par un fournisseur activé (structure prête pour le connecteur TTN)', function () {
    // Double de test : il prouve que l'interface découple la facturation du connecteur ; il
    // n'existe que dans les tests et n'est jamais lié dans l'application.
    app()->instance(ElectronicInvoicingProvider::class, new class implements ElectronicInvoicingProvider
    {
        public function key(): string
        {
            return 'double_de_test';
        }

        public function isEnabled(): bool
        {
            return true;
        }

        public function submit(Invoice $invoice): SubmissionResult
        {
            return new SubmissionResult(ElectronicInvoiceStatus::Accepted, 'REF-'.$invoice->number);
        }
    });

    $submission = app(SubmitElectronicInvoice::class)->handle($this->invoice, $this->agent);

    expect($submission->provider)->toBe('double_de_test')
        ->and($submission->status)->toBe(ElectronicInvoiceStatus::Accepted)
        ->and($submission->external_reference)->toBe('REF-AVI-000001')
        ->and($this->invoice->refresh()->electronic_status)->toBe(ElectronicInvoiceStatus::Accepted)
        ->and($this->invoice->electronic_reference)->toBe('REF-AVI-000001')
        ->and($this->invoice->electronic_acknowledged_at)->not->toBeNull();
});
