<?php

use App\Domain\AccountingExport\ExportMonth;
use App\Domain\AccountingExport\Journals\PaymentsJournal;
use App\Domain\AccountingExport\Journals\SalesJournal;
use App\Domain\Billing\Cash\CashRegister;
use App\Domain\Billing\Exceptions\PaymentException;
use App\Domain\Billing\LegacyReceivables\LegacyReceivableDesk;
use App\Domain\Billing\Payments\CancelPayment;
use App\Domain\Migration\Migrator;
use App\Domain\Statistics\CustomersReport;
use App\Domain\Statistics\StatisticsFilter;
use App\Enums\MigrationType;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Models\Agency;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\LegacyReceivable;
use App\Models\MigrationRun;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Sequence;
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
 * Créances reprises (phase 10, lot L4, D100, Q110) : les impayés de l'ancien système ne
 * deviennent jamais des factures (ni numéro `AVI-`, ni journal des ventes) ; ils
 * s'encaissent, figurent au journal des encaissements avec leur numéro d'origine, se
 * relancent, apparaissent dans les impayés, sur la fiche client et dans les statistiques,
 * dans la portée de l'agence.
 */

const RECEIVABLE_HEADER = ['reference_origine', 'date_facture', 'agence', 'client_numero_piece', 'client_matricule_fiscal', 'montant_ttc',
    'reste_du', 'echeance', 'commentaire'];

/**
 * @return array<string, string|null>
 */
function receivableLine(array $overrides = []): array
{
    return array_merge(array_fill_keys(RECEIVABLE_HEADER, null), [
        'reference_origine' => 'F-2027-0412', 'date_facture' => '12/02/2027', 'agence' => 'DJE', 'client_numero_piece' => '08123456',
        'montant_ttc' => '1 250,500', 'reste_du' => '850,500', 'echeance' => '12/03/2027', 'commentaire' => 'Deux relances téléphoniques',
    ], $overrides);
}

/**
 * @param  list<array<string, string|null>>  $lines
 */
function migrateReceivables(array $lines, bool $import = true): MigrationRun
{
    $path = tempnam(sys_get_temp_dir(), 'receivables').'.csv';
    $csv = implode(';', RECEIVABLE_HEADER)."\n";
    foreach ($lines as $line) {
        $csv .= implode(';', array_map(fn (string $column): string => (string) ($line[$column] ?? ''), RECEIVABLE_HEADER))."\n";
    }
    file_put_contents($path, $csv);

    $migrator = app(Migrator::class);
    $run = $migrator->simulateFile(MigrationType::Receivables, $path, test()->superAdmin);

    return $import ? $migrator->importAll($run, test()->superAdmin) : $run;
}

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-05-03 08:00');
    Storage::fake(PrivateFiles::DISK);
    customersFoundByAllUsers();

    $this->seed(FiscalReferenceSeeder::class);
    $this->seed(PaymentMethodSeeder::class);
    PaymentMethod::query()->update(['is_active' => true]);
    Company::query()->forceCreate(['id' => Company::SINGLETON_ID, 'legal_name' => 'Aviator SARL', 'invoice_legal_mentions' => 'Mentions de test']);

    $this->djerba = Agency::factory()->create(['code' => 'DJE', 'name' => 'Djerba']);
    $this->tunis = Agency::factory()->create(['code' => 'TUN', 'name' => 'Tunis']);
    $this->customer = Customer::factory()->create(['id_document_number' => '08123456', 'origin_agency_id' => $this->djerba->id]);

    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->agentDjerba = userWithProfile(Role::AgencyUser, ['agency_id' => $this->djerba->id]);
    $this->agentTunis = userWithProfile(Role::AgencyUser, ['agency_id' => $this->tunis->id]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('reprend un impayé en créance reprise, jamais en facture : ni numéro AVI-, ni journal des ventes', function () {
    $run = migrateReceivables([receivableLine()]);
    $receivable = LegacyReceivable::query()->withoutGlobalScopes()->sole();

    expect($run->ready_count)->toBe(1)
        ->and($receivable->legacy_number)->toBe('F-2027-0412')
        ->and($receivable->customer_id)->toBe($this->customer->id)
        ->and($receivable->agency_id)->toBe($this->djerba->id)
        ->and($receivable->legacy_date->toDateString())->toBe('2027-02-12')
        ->and($receivable->due_on->toDateString())->toBe('2027-03-12')
        ->and($receivable->invoice_amount->toDecimalString())->toBe('1250.500')
        ->and($receivable->remaining()->toDecimalString())->toBe('850.500')
        ->and($receivable->migration_run_id)->toBe($run->id)
        ->and(Invoice::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(Sequence::query()->where('key', 'like', 'AVI%')->sum('last_value'))->toEqual(0)
        ->and(app(SalesJournal::class)->rows(ExportMonth::of('2027-02'), null))->toBe([]);
});

it('rejette les impayés en anomalie, sans recopier la pièce', function () {
    $run = migrateReceivables([
        receivableLine(['reste_du' => '1300']),
        receivableLine(['reference_origine' => 'F-2', 'reste_du' => '0']),
        receivableLine(['reference_origine' => 'F-3', 'agence' => 'XXX']),
        receivableLine(['reference_origine' => 'F-4', 'date_facture' => '04/05/2027']),
        receivableLine(['reference_origine' => 'F-5', 'client_numero_piece' => '77777777']),
    ], import: false);

    $messages = collect(app(Migrator::class)->anomalies($run, $this->superAdmin))->pluck('message', 'line');

    expect($run->rejected_count)->toBe(5)
        ->and($messages[2])->toContain('supérieur au montant de la facture d\'origine')
        ->and($messages[3])->toContain('doit être supérieur à zéro')
        ->and($messages[4])->toContain('code d\'agence inconnu')
        ->and($messages[5])->toContain('doit précéder la reprise')
        ->and($messages[6])->toContain('client inconnu')
        ->and($messages->implode(' '))->not->toContain('77777777');
});

it('encaisse une créance reprise : caisse du jour, journal des encaissements avec le numéro d\'origine, annulation qui rend le reste dû', function () {
    migrateReceivables([receivableLine()]);
    $receivable = LegacyReceivable::query()->withoutGlobalScopes()->sole();
    $session = app(CashRegister::class)->open($this->djerba, '50', $this->agentDjerba);
    $desk = app(LegacyReceivableDesk::class);

    $payment = $desk->collect($receivable, ['amount' => '500', 'payment_method_id' => PaymentMethod::query()->where('code', 'cash')->value('id')], $this->agentDjerba);

    expect($receivable->refresh()->remaining()->toDecimalString())->toBe('350.500')
        ->and($payment->allocated_amount->toDecimalString())->toBe('500.000')
        ->and($payment->cash_session_id)->toBe($session->id)
        ->and(CashRegister::expected($session->fresh())->toDecimalString())->toBe('550.000');

    $rows = app(PaymentsJournal::class)->rows(ExportMonth::of('2027-05'), null);
    expect($rows)->toHaveCount(1)
        ->and($rows[0]->id)->toStartWith('E-'.$payment->id.'-R')
        ->and($rows[0]->cells[1])->toBe('F-2027-0412 (ancien système)')
        ->and($rows[0]->cells[6]->toDecimalString())->toBe('500.000');

    // Plus que le reste dû : refusé.
    expect(fn () => $desk->collect($receivable->refresh(), ['amount' => '400', 'payment_method_id' => PaymentMethod::query()->where('code', 'cash')->value('id')], $this->agentDjerba))
        ->toThrow(PaymentException::class);

    app(CancelPayment::class)->handle($payment, 'Encaissement saisi deux fois par erreur', $this->agentDjerba);

    expect($receivable->refresh()->remaining()->toDecimalString())->toBe('850.500')
        ->and(app(PaymentsJournal::class)->rows(ExportMonth::of('2027-05'), null))->toBe([]);
});

it('relance une créance reprise, et refuse de relancer une créance soldée', function () {
    migrateReceivables([receivableLine()]);
    $receivable = LegacyReceivable::query()->withoutGlobalScopes()->sole();
    $desk = app(LegacyReceivableDesk::class);

    $reminder = $desk->remind($receivable, ['channel' => 'phone', 'outcome' => 'Promet de régler vendredi'], $this->agentDjerba);
    expect($reminder->legacy_receivable_id)->toBe($receivable->id)
        ->and($desk->history($receivable))->toHaveCount(1);

    $desk->collect($receivable, ['amount' => '850,500', 'payment_method_id' => PaymentMethod::query()->where('code', 'transfer')->value('id'),
        'reference' => 'VIR-9', 'bank_name' => 'BIAT'], $this->agentDjerba);

    expect(fn () => $desk->remind($receivable->refresh(), ['channel' => 'phone'], $this->agentDjerba))->toThrow(PaymentException::class)
        ->and($desk->open())->toBe([]);
});

it('limite les créances reprises à l\'agence de l\'utilisateur (RG-13)', function () {
    migrateReceivables([receivableLine()]);
    $receivable = LegacyReceivable::query()->withoutGlobalScopes()->sole();

    $this->actingAs($this->agentTunis);
    expect(app(LegacyReceivableDesk::class)->open())->toBe([])
        ->and(fn () => app(LegacyReceivableDesk::class)->collect($receivable, ['amount' => '10', 'payment_method_id' => PaymentMethod::query()->where('code', 'cash')->value('id')], $this->agentTunis))
        ->toThrow(PaymentException::class);

    $this->actingAs($this->agentDjerba);
    expect(app(LegacyReceivableDesk::class)->open())->toHaveCount(1);
});

it('compte les créances reprises sur une ligne distincte des impayés (I-20)', function () {
    migrateReceivables([receivableLine(), receivableLine(['reference_origine' => 'F-9', 'agence' => 'TUN', 'reste_du' => '100'])]);
    $report = app(CustomersReport::class);

    $all = $report->unpaid(StatisticsFilter::twelveMonths());
    $djerba = $report->unpaid(StatisticsFilter::twelveMonths(agencyId: $this->djerba->id));

    expect($all['count'])->toBe(0)
        ->and($all['total']->toDecimalString())->toBe('0.000')
        ->and($all['legacy']['count'])->toBe(2)
        ->and($all['legacy']['amount']->toDecimalString())->toBe('950.500')
        ->and($djerba['legacy']['count'])->toBe(1)
        ->and($djerba['legacy']['amount']->toDecimalString())->toBe('850.500');
});

it('affiche et encaisse les créances reprises sous la liste des impayés, et sur la fiche client', function () {
    migrateReceivables([receivableLine()]);
    $receivable = LegacyReceivable::query()->withoutGlobalScopes()->sole();
    $this->actingAs($this->agentDjerba);

    Livewire::test(ListInvoices::class)
        ->assertSee('Créances reprises de l’ancien système')
        ->assertSee('F-2027-0412')
        ->mountAction('collectLegacy', ['receivable' => $receivable->id])
        ->setActionData(['payment_method_id' => PaymentMethod::query()->where('code', 'transfer')->value('id'), 'amount' => '200,000',
            'reference' => 'VIR-1', 'bank_name' => 'BIAT'])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($receivable->refresh()->remaining()->toDecimalString())->toBe('650.500')
        ->and(Payment::query()->withoutGlobalScopes()->sole()->agency_id)->toBe($this->djerba->id);

    $this->get(CustomerResource::getUrl('view', ['record' => $this->customer]))
        ->assertOk()->assertSee('Créances reprises de l’ancien système')->assertSee('F-2027-0412');

    $this->actingAs($this->agentTunis);
    Livewire::test(ListInvoices::class)->assertDontSee('F-2027-0412');
});

it('conserve une créance déjà reprise sous le même numéro d\'origine', function () {
    migrateReceivables([receivableLine()]);

    $run = migrateReceivables([receivableLine(['commentaire' => 'Nouvel extrait'])], import: false);

    expect($run->skipped_count)->toBe(1)
        ->and(LegacyReceivable::query()->withoutGlobalScopes()->count())->toBe(1);
});
