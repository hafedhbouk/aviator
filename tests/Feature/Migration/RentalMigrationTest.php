<?php

use App\Domain\AccountingExport\ExportMonth;
use App\Domain\AccountingExport\Journals\PaymentsJournal;
use App\Domain\Availability\BlockRegistry;
use App\Domain\Availability\Period;
use App\Domain\Billing\Actions\DraftContractInvoice;
use App\Domain\Billing\Actions\IssueInvoice;
use App\Domain\Billing\Actions\ValidateInvoice;
use App\Domain\Billing\Cash\CashRegister;
use App\Domain\Billing\Deposits\DepositDesk;
use App\Domain\Billing\Payments\PaymentAllocator;
use App\Domain\Billing\Payments\RecordPayment;
use App\Domain\Maintenance\Actions\SetVehicleAside;
use App\Domain\Migration\MigrationException;
use App\Domain\Migration\Migrator;
use App\Domain\Rental\Actions\CloseContract;
use App\Domain\Rental\Actions\RecordInspection;
use App\Domain\Rental\Actions\RegisterReturn;
use App\Enums\ContractStatus;
use App\Enums\InspectionType;
use App\Enums\InvoiceLineNature;
use App\Enums\MigrationRowOutcome;
use App\Enums\MigrationType;
use App\Enums\VehicleStatus;
use App\Models\Agency;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\Driver;
use App\Models\Inspection;
use App\Models\Invoice;
use App\Models\MigrationRun;
use App\Models\Option;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\TaxCode;
use App\Models\Vehicle;
use App\Models\VehicleBlock;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Settings\MigrationSettings;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\FiscalReferenceSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Reprise des contrats en cours et des cautions (phase 10, lot L3, D97 à D99) : contrat
 * « départ repris » sans facture, rendu ensuite par le flux normal jusqu'à la facture et
 * la clôture ; conflit de disponibilité rejeté ; somme déjà reçue en « encaissement
 * repris », hors caisse et lisible dans l'export ; caution détenue, sans donnée de carte.
 */

const CONTRACT_HEADER = ['reference_origine', 'agence_depart', 'agence_retour', 'immatriculation', 'client_numero_piece', 'client_matricule_fiscal',
    'conducteur_numero_permis', 'date_heure_depart', 'date_heure_retour_prevu', 'kilometrage_depart', 'carburant_depart', 'tarif_journalier_ht',
    'montant_location_ht', 'remise_ht', 'options', 'kilometrage_illimite', 'km_inclus_par_jour', 'caution_prevue', 'deja_encaisse',
    'deja_encaisse_mode', 'deja_encaisse_reference', 'deja_encaisse_date'];

const DEPOSIT_HEADER = ['reference_origine', 'contrat_reference_origine', 'montant', 'mode', 'reference_paiement', 'banque', 'date_reception'];

/**
 * @return array<string, string|null>
 */
function contractLine(array $overrides = []): array
{
    return array_merge(array_fill_keys(CONTRACT_HEADER, null), [
        'reference_origine' => 'C-9001', 'agence_depart' => 'DJE', 'immatriculation' => '200 TU 1234', 'client_numero_piece' => '08123456',
        'conducteur_numero_permis' => '12/345678', 'date_heure_depart' => '28/04/2027 10:00', 'date_heure_retour_prevu' => '06/05/2027 10:00',
        'kilometrage_depart' => '45200', 'carburant_depart' => '8', 'tarif_journalier_ht' => '90,000', 'montant_location_ht' => '720,000',
        'remise_ht' => '20', 'options' => 'child_seat:1', 'caution_prevue' => '500', 'deja_encaisse' => '300',
        'deja_encaisse_mode' => 'espèces', 'deja_encaisse_reference' => 'REC-551', 'deja_encaisse_date' => '28/04/2027',
    ], $overrides);
}

/**
 * @return array<string, string|null>
 */
function depositLine(array $overrides = []): array
{
    return array_merge(array_fill_keys(DEPOSIT_HEADER, null), [
        'reference_origine' => 'CAU-OLD-77', 'contrat_reference_origine' => 'C-9001', 'montant' => '500', 'mode' => 'chèque',
        'reference_paiement' => 'CHQ 4455', 'banque' => 'BIAT', 'date_reception' => '28/04/2027',
    ], $overrides);
}

/**
 * @param  list<array<string, string|null>>  $lines
 * @param  list<string>  $header
 */
function rentalCsv(array $lines, array $header): string
{
    $path = tempnam(sys_get_temp_dir(), 'rental').'.csv';
    $csv = implode(';', $header)."\n";

    foreach ($lines as $line) {
        $csv .= implode(';', array_map(fn (string $column): string => (string) ($line[$column] ?? ''), $header))."\n";
    }

    file_put_contents($path, $csv);

    return $path;
}

function migrateRental(MigrationType $type, array $lines): MigrationRun
{
    $migrator = app(Migrator::class);
    $header = $type === MigrationType::Deposits ? DEPOSIT_HEADER : CONTRACT_HEADER;

    return $migrator->importAll($migrator->simulateFile($type, rentalCsv($lines, $header), test()->superAdmin), test()->superAdmin);
}

/**
 * @return array<int, string>
 */
function rentalMessages(MigrationRun $run): array
{
    return $run->rows()->orderBy('row_number')->pluck('message', 'row_number')->all();
}

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-05-03 08:00');
    Storage::fake(PrivateFiles::DISK);

    $this->seed(FiscalReferenceSeeder::class);
    $this->seed(PaymentMethodSeeder::class);
    PaymentMethod::query()->update(['is_active' => true]);
    Company::query()->forceCreate(['id' => Company::SINGLETON_ID, 'legal_name' => 'Aviator SARL', 'invoice_legal_mentions' => 'Mentions de test']);

    $this->djerba = Agency::factory()->create(['code' => 'DJE', 'name' => 'Djerba']);
    $this->category = VehicleCategory::factory()->create(['code' => 'ECO', 'deposit_amount' => '400.000', 'late_hour_amount' => '10.000']);
    $this->vehicle = Vehicle::factory()->create(['plate_number' => '200 TU 1234', 'agency_id' => $this->djerba->id,
        'vehicle_category_id' => $this->category->id, 'mileage' => 45200])->refresh();
    foreach (['insurance', 'technical_inspection'] as $type) {
        VehicleDocument::query()->create(['vehicle_id' => $this->vehicle->id, 'type' => $type, 'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31']);
    }

    $this->customer = Customer::factory()->create(['id_document_number' => '08123456', 'origin_agency_id' => $this->djerba->id]);
    Driver::query()->create(['customer_id' => $this->customer->id, 'first_name' => 'Amel', 'last_name' => 'Trabelsi', 'license_number' => '12/345678',
        'birth_date' => '1990-01-15', 'license_issued_on' => '2010-01-15', 'license_expires_on' => '2032-01-15']);
    Option::query()->create(['code' => 'CHILD_SEAT', 'name' => 'Siège enfant', 'pricing_unit' => 'per_day', 'amount' => '5.000',
        'tax_code_id' => TaxCode::query()->where('code', 'CHILD_SEAT')->value('id'), 'is_active' => true]);

    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('reprend un contrat en cours : départ repris, véhicule loué, aucune facture, numéro d\'origine conservé', function () {
    $run = migrateRental(MigrationType::ActiveContracts, [contractLine()]);
    $contract = Contract::query()->withoutGlobalScopes()->sole();
    $departure = Inspection::query()->where('contract_id', $contract->id)->sole();

    expect($run->ready_count)->toBe(1)
        ->and($contract->number)->toBe('CTR-2027-00001')
        ->and($contract->legacy_reference)->toBe('C-9001')
        ->and($contract->status)->toBe(ContractStatus::Active)
        ->and($contract->departed_at->toDateTimeString())->toBe('2027-04-28 10:00:00')
        ->and($contract->ends_at->toDateTimeString())->toBe('2027-05-06 10:00:00')
        ->and($contract->customer_id)->toBe($this->customer->id)
        ->and($contract->return_agency_id)->toBe($this->djerba->id)
        ->and($contract->rental_amount->toDecimalString())->toBe('720.000')
        ->and($contract->daily_rate_amount->toDecimalString())->toBe('90.000')
        // Siège enfant : 5,000 × 8 jours, au tarif du paramétrage.
        ->and($contract->options_amount->toDecimalString())->toBe('40.000')
        ->and($contract->total_amount->toDecimalString())->toBe('740.000')
        ->and($contract->deposit_expected_amount->toDecimalString())->toBe('500.000')
        ->and($contract->fuel_eighths_required)->toBe(8)
        ->and($contract->drivers()->wherePivot('is_primary', true)->count())->toBe(1)
        ->and($departure->type)->toBe(InspectionType::Departure)
        ->and($departure->mileage)->toBe(45200)
        ->and($departure->signature_path)->toBeNull()
        ->and($departure->validated_at)->not->toBeNull()
        ->and($departure->notes)->toStartWith('Repris de l\'ancien système le 03/05/2027 (départ du 28/04/2027 10:00, contrat d\'origine C-9001)')
        ->and($this->vehicle->refresh()->status)->toBe(VehicleStatus::Rented)
        ->and(VehicleBlock::query()->where('vehicle_id', $this->vehicle->id)->where('active', true)->count())->toBe(1)
        ->and(Invoice::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('rend un contrat repris par le flux normal : retour en retard, facture, encaissement repris imputé, caution restituée, clôture', function () {
    migrateRental(MigrationType::ActiveContracts, [contractLine()]);
    migrateRental(MigrationType::Deposits, [depositLine()]);
    $contract = Contract::query()->withoutGlobalScopes()->sole();

    // Retour le 06/05 à 14:00, quatre heures après l'heure prévue.
    CarbonImmutable::setTestNow('2027-05-06 14:00');
    $record = app(RecordInspection::class);
    $return = $record->open($contract, InspectionType::Return, $this->superAdmin);
    $record->update($return, ['mileage' => 46100, 'fuel_eighths' => 8], $this->superAdmin);
    $record->markCustomerAbsent($return, 'Retour par la boîte à clés', $this->superAdmin);
    $returned = app(RegisterReturn::class)->handle($contract->fresh(), [], $this->superAdmin);

    $draft = app(DraftContractInvoice::class)->handle($returned, $this->superAdmin);
    $agreed = $draft->lines()->whereIn('nature', [InvoiceLineNature::Rental->value, InvoiceLineNature::Option->value])->get()
        ->reduce(fn (Money $sum, $line): Money => $sum->plus($line->total_excl_tax_amount), Money::zero());
    expect($returned->status)->toBe(ContractStatus::Returned)
        ->and($this->vehicle->refresh()->status)->toBe(VehicleStatus::Available)
        // Location convenue 720,000 + siège enfant 40,000 − remise 20,000.
        ->and($agreed->toDecimalString())->toBe('740.000')
        ->and($draft->lines()->where('nature', InvoiceLineNature::Charge->value)->count())->toBeGreaterThan(0);

    foreach ($draft->lines()->whereNull('tax_code_id')->get() as $line) {
        $line->forceFill(['tax_code_id' => TaxCode::query()->where('code', 'EXTRA_RENTAL_PERIOD')->value('id')])->save();
    }
    $invoice = app(IssueInvoice::class)->handle(app(ValidateInvoice::class)->handle($draft->fresh(), $this->superAdmin), $this->superAdmin);

    // La somme reçue dans l'ancien système règle une partie de la facture de retour.
    $payment = Payment::query()->withoutGlobalScopes()->sole();
    app(PaymentAllocator::class)->allocate($payment, [$invoice->id => '300'], $this->superAdmin);
    $rest = $invoice->fresh()->total_due_amount->minus(Money::of('300'));
    app(RecordPayment::class)->handle([
        'agency_id' => $this->djerba->id, 'customer_id' => $this->customer->id, 'amount' => $rest->toDecimalString(),
        'payment_method_id' => PaymentMethod::query()->where('code', 'transfer')->value('id'), 'reference' => 'VIR-1', 'bank_name' => 'BIAT',
        'allocations' => [$invoice->id => $rest->toDecimalString()],
    ], $this->superAdmin);

    $deposit = Deposit::query()->withoutGlobalScopes()->sole();
    app(DepositDesk::class)->refund($deposit, null, ['payment_method_id' => PaymentMethod::query()->where('code', 'cheque')->value('id'),
        'reference' => 'CHQ-R1', 'bank_name' => 'BIAT'], $this->superAdmin);

    $closed = app(CloseContract::class)->handle($returned->fresh(), $this->superAdmin);

    expect($invoice->fresh()->paid_amount->equals($invoice->fresh()->total_due_amount))->toBeTrue()
        ->and($deposit->fresh()->refunded_amount->toDecimalString())->toBe('500.000')
        ->and($closed->status)->toBe(ContractStatus::Closed);
});

it('enregistre la somme déjà reçue en encaissement repris : hors caisse, marqué dans l\'export des encaissements (D98)', function () {
    $session = app(CashRegister::class)->open($this->djerba, '100', $this->superAdmin);
    migrateRental(MigrationType::ActiveContracts, [contractLine()]);

    $payment = Payment::query()->withoutGlobalScopes()->with('paymentMethod')->sole();
    $rows = app(PaymentsJournal::class)->rows(ExportMonth::of('2027-04'), null);

    expect($payment->paymentMethod->code)->toBe('legacy')
        ->and($payment->paymentMethod->is_active)->toBeFalse()
        ->and($payment->amount->toDecimalString())->toBe('300.000')
        ->and($payment->received_at->toDateString())->toBe('2027-04-28')
        ->and($payment->legacy_reference)->toBe('REC-551')
        ->and($payment->reference)->toBe('REC-551 · Espèces · C-9001')
        ->and($payment->cash_session_id)->toBeNull()
        ->and(CashRegister::expected($session->fresh())->toDecimalString())->toBe('100.000')
        ->and($rows)->toHaveCount(1)
        ->and($rows[0]->cells[4])->toBe('Reprise de l\'ancien système')
        ->and($rows[0]->cells[8])->toBeNull();
});

it('garde le mode d\'origine si le réglage le demande, toujours hors caisse (Q109)', function () {
    $settings = app(MigrationSettings::class);
    $settings->legacy_payments_mode = 'original_method';
    $settings->save();
    $session = app(CashRegister::class)->open($this->djerba, '100', $this->superAdmin);

    migrateRental(MigrationType::ActiveContracts, [contractLine()]);
    $payment = Payment::query()->withoutGlobalScopes()->with('paymentMethod')->sole();

    expect($payment->paymentMethod->code)->toBe('cash')
        ->and($payment->cash_session_id)->toBeNull()
        ->and(CashRegister::expected($session->fresh())->toDecimalString())->toBe('100.000');
});

it('rejette un contrat dont le véhicule est déjà occupé sur la période, sans rien écrire (RG-01)', function () {
    DB::transaction(fn () => app(BlockRegistry::class)->occupy($this->vehicle->id,
        new Period(CarbonImmutable::parse('2027-05-05 09:00'), CarbonImmutable::parse('2027-05-09 09:00')), $this->customer, $this->djerba->id, 0));

    $run = migrateRental(MigrationType::ActiveContracts, [contractLine()]);

    expect($run->rejected_count)->toBe(1)
        ->and(rentalMessages($run)[2])->toStartWith('Refusée à l\'import')
        ->and(Contract::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(Payment::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(Inspection::query()->count())->toBe(0)
        ->and($this->vehicle->refresh()->status)->toBe(VehicleStatus::Available);
});

it('rejette un contrat dont le véhicule est mis à l\'écart', function () {
    app(SetVehicleAside::class)->handle($this->vehicle, ['reason' => 'maintenance', 'notes' => 'Moteur à réviser'], $this->superAdmin);

    $run = migrateRental(MigrationType::ActiveContracts, [contractLine()]);

    expect($run->rejected_count)->toBe(1)
        ->and(rentalMessages($run)[2])->toContain('véhicule au statut « Indisponible » à la reprise')
        ->and(Contract::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('reprend un contrat dont l\'assurance n\'était pas valide au départ, en le signalant (scénario 10)', function () {
    VehicleDocument::query()->where('vehicle_id', $this->vehicle->id)->where('type', 'insurance')->update(['valid_from' => '2027-05-01']);

    migrateRental(MigrationType::ActiveContracts, [contractLine()]);
    $contract = Contract::query()->withoutGlobalScopes()->sole();
    $log = Activity::query()->where('event', 'contract_migrated')->sole();

    expect($contract->status)->toBe(ContractStatus::Active)
        ->and($log->properties['missing_documents_at_departure'])->toBe(['insurance']);
});

it('reprend un contrat d\'entreprise par son matricule fiscal, écrit autrement', function () {
    $company = Customer::factory()->company()->create(['tax_id' => '1234567/A/M/000', 'origin_agency_id' => $this->djerba->id]);
    Driver::query()->create(['customer_id' => $company->id, 'first_name' => 'Sami', 'last_name' => 'Gharbi', 'license_number' => '99/111222',
        'birth_date' => '1985-04-02', 'license_issued_on' => '2005-06-01', 'license_expires_on' => '2031-01-01']);

    migrateRental(MigrationType::ActiveContracts, [contractLine(['client_numero_piece' => null, 'client_matricule_fiscal' => '1234567 a m 000',
        'conducteur_numero_permis' => '99/111222', 'deja_encaisse' => null])]);

    expect(Contract::query()->withoutGlobalScopes()->sole()->customer_id)->toBe($company->id)
        ->and(Payment::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('rejette les contrats en anomalie sans recopier la pièce ni le permis', function () {
    $run = app(Migrator::class)->simulateFile(MigrationType::ActiveContracts, rentalCsv([
        contractLine(['client_numero_piece' => '99999999']),
        contractLine(['reference_origine' => 'C-2', 'conducteur_numero_permis' => '77/000001']),
        contractLine(['reference_origine' => 'C-3', 'date_heure_depart' => '04/05/2027 10:00']),
        contractLine(['reference_origine' => 'C-4', 'date_heure_retour_prevu' => '27/04/2027 10:00']),
        contractLine(['reference_origine' => 'C-5', 'options' => 'GPS:1']),
        contractLine(['reference_origine' => 'C-6', 'remise_ht' => '900']),
        contractLine(['reference_origine' => 'C-7', 'deja_encaisse_mode' => null]),
        contractLine(['reference_origine' => 'C-8', 'carburant_depart' => '9', 'kilometrage_illimite' => 'non']),
    ], CONTRACT_HEADER), $this->superAdmin);

    $messages = collect(app(Migrator::class)->anomalies($run, $this->superAdmin))->pluck('message', 'line');

    expect($run->rejected_count)->toBe(8)
        ->and($messages[2])->toContain('client inconnu')
        ->and($messages[3])->toContain('conducteur inconnu pour ce client')
        ->and($messages[4])->toContain('le départ doit précéder la reprise')
        ->and($messages[5])->toContain('le retour prévu doit suivre le départ')
        ->and($messages[6])->toContain('option inconnue')
        ->and($messages[7])->toContain('supérieure au montant de la location et des options')
        ->and($messages[8])->toContain('« deja_encaisse_mode » absent')
        ->and($messages[9])->toContain('« carburant_depart »')
        ->and($messages[9])->toContain('« km_inclus_par_jour » absent')
        ->and($messages->implode(' '))->not->toContain('99999999')
        ->and($messages->implode(' '))->not->toContain('77/000001');
});

it('conserve un contrat en cours déjà saisi pour le véhicule', function () {
    migrateRental(MigrationType::ActiveContracts, [contractLine()]);

    $run = app(Migrator::class)->simulateFile(MigrationType::ActiveContracts, rentalCsv([contractLine(['reference_origine' => 'C-AUTRE'])], CONTRACT_HEADER), $this->superAdmin);

    expect($run->skipped_count)->toBe(1)
        ->and(app(Migrator::class)->anomalies($run, $this->superAdmin)[0]['message'])->toBe('Un contrat en cours est déjà enregistré pour ce véhicule : conservé');
});

// --- Cautions -------------------------------------------------------------------------------

it('reprend une caution détenue, à sa date, hors caisse, sur le contrat repris (D99)', function () {
    $session = app(CashRegister::class)->open($this->djerba, '100', $this->superAdmin);
    migrateRental(MigrationType::ActiveContracts, [contractLine()]);
    $run = migrateRental(MigrationType::Deposits, [depositLine(['mode' => 'espèces', 'reference_paiement' => null, 'banque' => null])]);

    $deposit = Deposit::query()->withoutGlobalScopes()->sole();
    expect($run->ready_count)->toBe(1)
        ->and($deposit->legacy_reference)->toBe('CAU-OLD-77')
        ->and($deposit->contract_id)->toBe(Contract::query()->withoutGlobalScopes()->value('id'))
        ->and($deposit->amount_received->toDecimalString())->toBe('500.000')
        ->and($deposit->received_at->toDateString())->toBe('2027-04-28')
        ->and($deposit->receipt_number)->toStartWith('CAU-')
        ->and($deposit->cash_session_id)->toBeNull()
        ->and(CashRegister::expected($session->fresh())->toDecimalString())->toBe('100.000');
});

it('compte la caution en espèces dans la caisse du jour si le réglage le demande (Q111)', function () {
    $settings = app(MigrationSettings::class);
    $settings->cash_deposits_in_float = true;
    $settings->save();
    $session = app(CashRegister::class)->open($this->djerba, '100', $this->superAdmin);

    migrateRental(MigrationType::ActiveContracts, [contractLine()]);
    migrateRental(MigrationType::Deposits, [depositLine(['mode' => 'espèces', 'reference_paiement' => null, 'banque' => null])]);

    expect(Deposit::query()->withoutGlobalScopes()->sole()->cash_session_id)->toBe($session->id)
        ->and(CashRegister::expected($session->fresh())->toDecimalString())->toBe('600.000');
});

it('rejette une caution avec un numéro de carte, sans le recopier, ou sans contrat repris (Q54)', function () {
    migrateRental(MigrationType::ActiveContracts, [contractLine()]);
    $run = migrateRental(MigrationType::Deposits, [
        depositLine(['mode' => 'carte', 'reference_paiement' => '4970 1012 3456 7890', 'banque' => null]),
        depositLine(['reference_origine' => 'CAU-2', 'contrat_reference_origine' => 'C-INCONNU']),
    ]);

    $messages = rentalMessages($run);
    expect($run->rejected_count)->toBe(2)
        ->and($messages[2])->toContain('ressemble à un numéro de carte')
        ->and($messages[3])->toContain('contrat en cours repris introuvable')
        ->and(implode(' ', $messages))->not->toContain('4970')
        ->and(Deposit::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('refuse la reprise des cautions avant celle des contrats en cours', function () {
    expect(fn () => app(Migrator::class)->simulateFile(MigrationType::Deposits, rentalCsv([depositLine()], DEPOSIT_HEADER), $this->superAdmin))
        ->toThrow(MigrationException::class, 'aucun contrat en cours repris');
});

it('rejette une référence d\'origine en double dans le fichier', function () {
    $run = migrateRental(MigrationType::ActiveContracts, [contractLine(), contractLine(['reference_origine' => 'C-9001'])]);

    expect($run->rejected_count)->toBe(1)
        ->and($run->rows()->where('outcome', MigrationRowOutcome::Imported->value)->count())->toBe(1)
        ->and(Contract::query()->withoutGlobalScopes()->count())->toBe(1);
});
