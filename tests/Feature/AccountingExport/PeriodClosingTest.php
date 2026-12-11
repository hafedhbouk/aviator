<?php

use App\Domain\AccountingExport\Actions\ClosePeriod;
use App\Domain\AccountingExport\Actions\GenerateJournal;
use App\Domain\AccountingExport\Actions\ReopenPeriod;
use App\Domain\AccountingExport\ClosingChecks;
use App\Domain\AccountingExport\Exceptions\ExportPeriodException;
use App\Domain\AccountingExport\ExportMonth;
use App\Domain\Billing\Actions\CreateCreditNote;
use App\Domain\Billing\Actions\IssueInvoice;
use App\Domain\Billing\Actions\ValidateInvoice;
use App\Domain\Billing\Cash\CashRegister;
use App\Domain\Billing\Exceptions\InvoiceValidationException;
use App\Domain\Billing\Payments\CancelPayment;
use App\Domain\Billing\Payments\RecordPayment;
use App\Domain\Expenses\Actions\CancelExpense;
use App\Domain\Expenses\Actions\RecordExpense;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Enums\AccountingJournal;
use App\Enums\ExportFormat;
use App\Enums\ExportPeriodStatus;
use App\Enums\InvoiceLineNature;
use App\Enums\InvoiceType;
use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Models\Agency;
use App\Models\ClosingCheckAcknowledgement;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExportFile;
use App\Models\ExportPeriod;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\TaxCode;
use App\Settings\ExportSettings;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use Carbon\CarbonImmutable;
use Database\Seeders\FiscalReferenceSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Phase 8, lot L9 : périodes et clôture (H-06, RG-12, D73, Q83, Q101), scénario 8,
 * 2ᵉ moitié. Mars 2027 : une facture, un encaissement et une dépense, journaux générés,
 * clôture le 2 avril. Ensuite, plus aucune écriture datée de mars (action, modèle, requête
 * Livewire falsifiée) ; correction par avoir dans la période ouverte ; réouverture par le
 * super admin seul, avec motif.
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
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->customer = Customer::factory()->create(['origin_agency_id' => $this->sfax->id]);

    $this->invoice = closingInvoice();
    $this->payment = app(RecordPayment::class)->handle([
        'agency_id' => $this->sfax->id, 'customer_id' => $this->customer->id, 'payment_method_id' => closingMethod('transfer'),
        'amount' => '50,000', 'reference' => 'VIR-12', 'bank_name' => 'Banque fictive', 'allocations' => [$this->invoice->id => '50,000'],
    ], $this->agent);
    $this->expense = app(RecordExpense::class)->handle(['agency_id' => $this->sfax->id, 'nature' => 'other', 'spent_on' => '2027-03-10', 'amount_excl_tax' => '20', 'tax_rate' => '0', 'charge_month' => '2027-03-01'], $this->admin);

    CarbonImmutable::setTestNow('2027-04-02 10:00');
    $this->sales = app(GenerateJournal::class)->handle('2027-03', AccountingJournal::Sales, null, ExportFormat::Csv, $this->admin);
    // Facture payée à moitié, dépense sans justificatif : points « à vérifier » cochés (D89).
    verifyClosingReviews('2027-03', $this->admin);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function closingMethod(string $code): int
{
    return (int) PaymentMethod::query()->where('code', $code)->value('id');
}

function closingInvoice(): Invoice
{
    $invoice = Invoice::query()->create(['agency_id' => test()->sfax->id, 'type' => InvoiceType::Invoice, 'customer_id' => test()->customer->id]);
    InvoiceLine::query()->create([
        'invoice_id' => $invoice->id, 'position' => 1, 'nature' => InvoiceLineNature::Rental, 'tax_code_id' => TaxCode::query()->where('code', 'RENTAL')->value('id'),
        'label' => 'Location', 'quantity' => '1.000', 'unit_amount_excl_tax' => '100.000', 'total_excl_tax_amount' => '100.000',
    ]);

    return app(IssueInvoice::class)->handle(app(ValidateInvoice::class)->handle($invoice, test()->admin), test()->admin);
}

it('closes an exported month: confirmation, checks passed, journals frozen as reference (D73)', function () {
    $xlsx = app(GenerateJournal::class)->handle('2027-03', AccountingJournal::Sales, null, ExportFormat::Xlsx, $this->admin);

    expect(fn () => app(ClosePeriod::class)->handle('2027-03', false, $this->admin))->toThrow(ExportPeriodException::class, 'Cochez la confirmation');

    $period = app(ClosePeriod::class)->handle('2027-03', true, $this->admin);

    expect($period->status)->toBe(ExportPeriodStatus::Closed)
        ->and($period->closed_by)->toBe($this->admin->id)
        ->and($period->closed_at?->toDateTimeString())->toBe('2027-04-02 10:00:00')
        ->and(ExportFile::query()->where('is_closing_reference', true)->pluck('id')->sort()->values()->all())->toBe([$this->sales->id, $xlsx->id])
        // Régénération après clôture : données figées, même fichier.
        ->and(app(GenerateJournal::class)->handle('2027-03', AccountingJournal::Sales, null, ExportFormat::Csv, $this->admin)->id)->toBe($this->sales->id)
        ->and(fn () => app(ClosePeriod::class)->handle('2027-03', true, $this->admin))->toThrow(ExportPeriodException::class, 'déjà clôturée');
});

it('refuses to close a month not ended, not exported, or by an agency user (D70, D73)', function () {
    expect(fn () => app(ClosePeriod::class)->handle('2027-04', true, $this->admin))->toThrow(ExportPeriodException::class, "n'est pas terminé")
        ->and(fn () => app(ClosePeriod::class)->handle('2027-02', true, $this->admin))->toThrow(ExportPeriodException::class, "Aucun journal n'a été généré")
        ->and(fn () => app(ClosePeriod::class)->handle('2027-03', true, $this->agent))->toThrow(ExportPeriodException::class, 'Action non autorisée')
        ->and(ExportPeriod::query()->sole()->status)->toBe(ExportPeriodStatus::Exported);
});

it('blocks the closing while a check fails: draft invoice, open cash register, numbering gap (D73)', function () {
    $checks = app(ClosingChecks::class);
    $march = ExportMonth::of('2027-03');
    expect($checks->failures($march))->toBe([]);

    CarbonImmutable::setTestNow('2027-03-20 09:00');
    $draft = Invoice::query()->create(['agency_id' => $this->sfax->id, 'type' => InvoiceType::Invoice, 'customer_id' => $this->customer->id]);
    app(CashRegister::class)->open($this->sfax, '0', $this->agent);
    $second = closingInvoice();
    // Numéro altéré hors de l'application : trou dans la série des factures.
    Invoice::query()->whereKey($second->id)->toBase()->update(['number' => 'AVI-000005']);
    CarbonImmutable::setTestNow('2027-04-02 10:00');

    $failures = collect($checks->failures($march))->keyBy('key');

    expect($failures->keys()->sort()->values()->all())->toBe([ClosingChecks::DRAFT_INVOICES, ClosingChecks::INVOICE_GAPS, ClosingChecks::OPEN_CASH_SESSIONS])
        ->and($failures[ClosingChecks::DRAFT_INVOICES]->items)->toBe(['Brouillon n° '.$draft->id])
        ->and($failures[ClosingChecks::OPEN_CASH_SESSIONS]->items)->toBe(['Caisse Sfax du 20/03/2027'])
        ->and($failures[ClosingChecks::INVOICE_GAPS]->items)->toBe(['Numéro manquant avant AVI-000005'])
        ->and(fn () => app(ClosePeriod::class)->handle('2027-03', true, $this->admin))->toThrow(ExportPeriodException::class, 'Clôture impossible')
        ->and(ExportPeriod::query()->sole()->status)->toBe(ExportPeriodStatus::Exported);
});

it('refuses every write dated in a closed month, by action and by model (RG-12, Q101, scenario 8)', function () {
    app(ClosePeriod::class)->handle('2027-03', true, $this->admin);

    expect(fn () => app(RecordPayment::class)->handle([
        'agency_id' => $this->sfax->id, 'customer_id' => $this->customer->id, 'payment_method_id' => closingMethod('transfer'),
        'amount' => '10,000', 'reference' => 'VIR-13', 'bank_name' => 'Banque fictive', 'received_at' => '2027-03-31 12:00',
    ], $this->agent))->toThrow(InvoiceValidationException::class, 'La période 03/2027 est clôturée')
        ->and(fn () => app(CancelPayment::class)->handle($this->payment, 'Erreur de saisie du virement', $this->superAdmin))->toThrow(InvoiceValidationException::class, '03/2027')
        ->and(fn () => app(RecordExpense::class)->handle(['agency_id' => $this->sfax->id, 'nature' => 'other', 'spent_on' => '2027-04-01', 'amount_excl_tax' => '5', 'tax_rate' => '0', 'charge_month' => '2027-03-01'], $this->admin))->toThrow(ExpenseException::class, 'La période 03/2027 est clôturée')
        ->and(fn () => app(CancelExpense::class)->handle($this->expense, 'Pièce saisie deux fois', $this->admin))->toThrow(ExpenseException::class, '03/2027')
        // Modèle : filet de sécurité hors des actions.
        ->and(fn () => $this->expense->fresh()->forceFill(['description' => 'Modifiée'])->save())->toThrow(ExpenseException::class)
        ->and(fn () => $this->expense->fresh()->forceFill(['charge_month' => '2027-04-01'])->save())->toThrow(ExpenseException::class)
        ->and(fn () => Payment::query()->create([
            'agency_id' => $this->sfax->id, 'customer_id' => $this->customer->id, 'payment_method_id' => closingMethod('transfer'),
            'amount' => '1.000', 'received_at' => '2027-03-15 10:00', 'status' => Payment::RECORDED, 'created_by' => $this->admin->id,
        ]))->toThrow(InvoiceValidationException::class)
        ->and(Payment::query()->count())->toBe(1)
        ->and(Expense::query()->count())->toBe(1);

    // La correction passe par un avoir dans la période ouverte (Q83).
    $rental = (int) $this->invoice->lines()->value('id');
    $note = app(CreateCreditNote::class)->handle($this->invoice, [$rental => '10,000'], 'Correction après clôture de mars', $this->admin);
    expect($note->validated_at?->format('m/Y'))->toBe('04/2027');
});

it('shows the refusal in BO-Depenses for a forged expense in a closed month', function () {
    app(ClosePeriod::class)->handle('2027-03', true, $this->admin);
    $this->actingAs($this->admin);

    Livewire::test(ListExpenses::class)
        ->callAction('record', ['agency_id' => $this->sfax->id, 'nature' => 'other', 'spent_on' => '2027-04-01', 'amount_excl_tax' => '5,000', 'tax_rate' => '0', 'amount_incl_tax' => '5,000', 'charge_month' => '2027-03-01'])
        ->assertNotified('La période 03/2027 est clôturée : aucune dépense ne peut y être imputée ni annulée (RG-12).');

    expect(Expense::query()->count())->toBe(1);
});

it('lets only the super admin reopen, with a reason; the next closing names new references (Q83)', function () {
    app(ClosePeriod::class)->handle('2027-03', true, $this->admin);

    expect(fn () => app(ReopenPeriod::class)->handle('2027-03', 'Erreur de taux à corriger', $this->admin))->toThrow(ExportPeriodException::class, 'seul le super admin')
        ->and(fn () => app(ReopenPeriod::class)->handle('2027-03', 'Erreur', $this->superAdmin))->toThrow(ExportPeriodException::class, 'Motif de réouverture obligatoire')
        ->and(fn () => app(ReopenPeriod::class)->handle('2027-02', 'Erreur de taux à corriger', $this->superAdmin))->toThrow(ExportPeriodException::class, "n'est pas clôturée");

    $period = app(ReopenPeriod::class)->handle('2027-03', 'Dépense de mars oubliée par le garage', $this->superAdmin);

    expect($period->status)->toBe(ExportPeriodStatus::Exported)
        ->and($period->reopened_by)->toBe($this->superAdmin->id)
        ->and($period->reopen_reason)->toBe('Dépense de mars oubliée par le garage')
        // Vérifications effacées à la réouverture : à refaire avant la prochaine clôture (D89).
        ->and(ClosingCheckAcknowledgement::query()->count())->toBe(0);

    // Mois rouvert : la dépense oubliée est acceptée, le journal change de version.
    app(RecordExpense::class)->handle(['agency_id' => $this->sfax->id, 'nature' => 'other', 'spent_on' => '2027-03-28', 'amount_excl_tax' => '7', 'tax_rate' => '0', 'charge_month' => '2027-03-01'], $this->admin);
    $first = ExportFile::query()->where('journal', 'expenses')->first();
    $expenses = app(GenerateJournal::class)->handle('2027-03', AccountingJournal::Expenses, null, ExportFormat::Csv, $this->admin);
    expect(fn () => app(ClosePeriod::class)->handle('2027-03', true, $this->admin))->toThrow(ExportPeriodException::class, 'points à vérifier non cochés');
    verifyClosingReviews('2027-03', $this->admin);
    app(ClosePeriod::class)->handle('2027-03', true, $this->admin);

    expect($first)->toBeNull()
        ->and(ExportFile::query()->where('is_closing_reference', true)->pluck('id')->sort()->values()->all())->toBe([$this->sales->id, $expenses->id]);
});

it('refuses to freeze a journal that no longer matches the month, until it is regenerated', function () {
    // Réglage modifié après la génération : le fichier ne correspond plus au mois.
    $settings = app(ExportSettings::class);
    $settings->decimal_separator = '.';
    $settings->save();

    expect(fn () => app(ClosePeriod::class)->handle('2027-03', true, $this->admin))
        ->toThrow(ExportPeriodException::class, 'journaux à régénérer')
        ->and(ExportPeriod::query()->sole()->status)->toBe(ExportPeriodStatus::Exported);

    $fresh = app(GenerateJournal::class)->handle('2027-03', AccountingJournal::Sales, null, ExportFormat::Csv, $this->admin);
    app(ClosePeriod::class)->handle('2027-03', true, $this->admin);

    expect($fresh->version)->toBe(2)
        ->and(ExportFile::query()->where('is_closing_reference', true)->pluck('id')->all())->toBe([$fresh->id]);
});
