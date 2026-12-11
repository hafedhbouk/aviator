<?php

use App\Domain\AccountingExport\Actions\ClosePeriod;
use App\Domain\AccountingExport\Actions\GenerateJournal;
use App\Domain\AccountingExport\ClosingChecks;
use App\Domain\AccountingExport\ExportMonth;
use App\Enums\AccountingJournal;
use App\Enums\ExportFormat;
use App\Enums\ExportPeriodStatus;
use App\Models\Agency;
use App\Models\Company;
use App\Models\ExportPeriod;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\FiscalReferenceSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\Samples\AccountingMonthSample;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/*
 * Scénario de recette 9 (cahier §8) : export d'un mois complet, rapproché à l'identique des
 * factures, avoirs et encaissements. Mois de mars 2027 construit par AccountingMonthSample
 * (4 factures, 1 avoir partiel, 7 encaissements dont un acompte non imputé, 2 cautions,
 * 2 dépenses) ; les cinq journaux sont générés en CSV, relus depuis le fichier, et leurs
 * totaux comparés aux documents de la base. Puis la période se clôture sans contrôle en
 * défaut.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-01 08:00');
    Storage::fake(PrivateFiles::DISK);
    $this->seed(FiscalReferenceSeeder::class);
    $this->seed(PaymentMethodSeeder::class);
    PaymentMethod::query()->update(['is_active' => true]);
    Company::query()->forceCreate(['id' => Company::SINGLETON_ID, 'legal_name' => 'Aviator SARL', 'invoice_legal_mentions' => 'Mentions de test']);
    Agency::factory()->create(['code' => 'TUN', 'name' => 'Tunis']);
    Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));

    $this->made = (new AccountingMonthSample($this->superAdmin))->build(CarbonImmutable::parse('2027-03-01'));
    CarbonImmutable::setTestNow('2027-04-02 10:00');
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * Journal relu depuis le fichier CSV généré (D72) : une ligne par tableau colonne => valeur.
 *
 * @return list<array<string, string>>
 */
function scenario9Journal(AccountingJournal $journal): array
{
    $file = app(GenerateJournal::class)->handle('2027-03', $journal, null, ExportFormat::Csv, test()->superAdmin);
    $lines = explode("\r\n", rtrim(substr((string) Storage::disk(PrivateFiles::DISK)->get($file->path), 3), "\r\n"));
    $header = str_getcsv(array_shift($lines), ';', '"', '');
    $rows = array_map(fn (string $line): array => array_combine($header, str_getcsv($line, ';', '"', '')), $lines);

    expect($file->rows_count)->toBe(count($rows));

    return $rows;
}

/**
 * Somme d'une colonne de montants (virgule décimale, cellule vide = 0).
 *
 * @param  list<array<string, string>>  $rows
 */
function scenario9Sum(array $rows, string $column): string
{
    return array_reduce($rows, fn (Money $sum, array $row): Money => $row[$column] === '' ? $sum : $sum->plus(Money::of(str_replace(',', '.', $row[$column]))), Money::zero())->toDecimalString();
}

it('exports a full month that reconciles exactly with invoices, credit notes and payments (scenario 9)', function () {
    $invoices = collect($this->made['invoices']);
    $notes = collect($this->made['credit_notes']);
    $payments = collect($this->made['payments']);
    $total = fn ($documents, string $field): string => $documents->reduce(fn (Money $sum, $document): Money => $sum->plus($document->fresh()->{$field}), Money::zero())->toDecimalString();

    // Ventes : HT, TVA et timbre égaux aux factures ; net à payer de chaque facture.
    $sales = scenario9Journal(AccountingJournal::Sales);
    expect(scenario9Sum($sales, 'Montant HT'))->toBe($total($invoices, 'total_excl_tax_amount'))->toBe('2225.000')
        ->and(scenario9Sum($sales, 'Montant TVA'))->toBe($total($invoices, 'total_tax_amount'))->toBe('422.750')
        ->and(scenario9Sum($sales, 'Timbre'))->toBe($total($invoices, 'stamp_duty_amount'))->toBe('4.000')
        ->and(collect($sales)->pluck('Net à payer', 'Numéro facture')->all())
        ->toBe($invoices->mapWithKeys(fn (Invoice $invoice): array => [$invoice->number => str_replace('.', ',', $invoice->total_due_amount->toDecimalString())])->all())
        ->and(collect($sales)->pluck('Numéro facture')->unique()->values()->all())->toBe(['AVI-000001', 'AVI-000002', 'AVI-000003', 'AVI-000004']);

    // Avoirs : dans leur seul journal, égaux aux avoirs.
    $credit = scenario9Journal(AccountingJournal::CreditNotes);
    expect(scenario9Sum($credit, 'Montant HT'))->toBe($total($notes, 'total_excl_tax_amount'))->toBe('50.000')
        ->and(scenario9Sum($credit, 'TVA'))->toBe($total($notes, 'total_tax_amount'))->toBe('9.500')
        ->and(scenario9Sum($credit, 'Total'))->toBe($total($notes, 'total_due_amount'))->toBe('59.500')
        ->and(collect($sales)->pluck('Numéro facture')->all())->not->toContain($notes->first()->number);

    // Encaissements : total égal aux encaissements ; imputations par facture égales aux
    // montants réglés ; acompte sur sa ligne non imputée.
    $receipts = scenario9Journal(AccountingJournal::Payments);
    expect(scenario9Sum($receipts, 'Montant'))->toBe($total($payments, 'amount'))->toBe('3651.750')
        ->and(scenario9Sum(array_values(array_filter($receipts, fn (array $row): bool => $row['Numéro facture'] === '')), 'Montant'))->toBe('1000.000');

    foreach ($invoices as $invoice) {
        $paid = array_values(array_filter($receipts, fn (array $row): bool => $row['Numéro facture'] === $invoice->number));
        expect(scenario9Sum($paid, 'Montant'))->toBe($invoice->fresh()->paid_amount->toDecimalString());
    }

    expect(Payment::query()->count())->toBe(7);

    // Cautions à part : reçues 2 000, restituées 1 700 ; aucune dans les ventes ni les encaissements.
    $deposits = scenario9Journal(AccountingJournal::Deposits);
    $received = array_values(array_filter($deposits, fn (array $row): bool => $row['Statut'] === 'Reçue'));
    expect(scenario9Sum($received, 'Montant initial'))->toBe('2000.000')
        ->and(scenario9Sum($deposits, 'Montant restitué'))->toBe('1700.000')
        ->and(collect($receipts)->pluck('Montant')->all())->not->toContain('500,000');

    // Dépenses du mois d'imputation.
    $expenses = scenario9Journal(AccountingJournal::Expenses);
    expect(scenario9Sum($expenses, 'Montant HT'))->toBe('808.000')
        ->and(scenario9Sum($expenses, 'Montant TTC'))->toBe('839.920');

    // Mois complet et cohérent : aucun contrôle bloquant en défaut ; les points
    // d'appréciation du mois (caution encore détenue, dépenses sans justificatif) sont
    // cochés « Vérifié » (D89), puis la clôture passe.
    expect(app(ClosingChecks::class)->failures(ExportMonth::of('2027-03')))->toBe([]);
    verifyClosingReviews('2027-03', $this->superAdmin);
    expect(app(ClosePeriod::class)->handle('2027-03', true, $this->superAdmin)->status)->toBe(ExportPeriodStatus::Closed)
        ->and(ExportPeriod::query()->sole()->files()->where('is_closing_reference', true)->count())->toBe(5);
});
