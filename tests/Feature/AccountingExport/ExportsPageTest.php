<?php

use App\Domain\AccountingExport\Actions\GenerateJournal;
use App\Domain\Billing\Actions\IssueInvoice;
use App\Domain\Billing\Actions\ValidateInvoice;
use App\Enums\AccountingJournal;
use App\Enums\ExportFormat;
use App\Enums\ExportPeriodStatus;
use App\Enums\InvoiceLineNature;
use App\Enums\InvoiceType;
use App\Filament\Pages\AccountingExportPage;
use App\Models\Agency;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ExportFile;
use App\Models\ExportPeriod;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\TaxCode;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use Carbon\CarbonImmutable;
use Database\Seeders\FiscalReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Phase 8, lot L10 : page « Exports comptables » (BO-Exports, D75). Mars 2027, une facture de
 * Sfax ; page consultée le 2 avril. Contrôles, aperçu, bandeau « Format provisoire » (Q1),
 * téléchargement par lien signé et journalisé, clôture confirmée, réouverture par le super
 * admin ; refus pour l'agence.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-10 09:00');
    Storage::fake(PrivateFiles::DISK);
    $this->seed(FiscalReferenceSeeder::class);
    Company::query()->forceCreate(['id' => Company::SINGLETON_ID, 'legal_name' => 'Aviator SARL', 'invoice_legal_mentions' => 'Mentions de test']);

    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->customer = Customer::factory()->create(['origin_agency_id' => $this->sfax->id]);
    $this->invoice = exportsPageInvoice();

    CarbonImmutable::setTestNow('2027-04-02 10:00');
});

afterEach(fn () => CarbonImmutable::setTestNow());

function exportsPageInvoice(bool $issue = true): Invoice
{
    $invoice = Invoice::query()->create(['agency_id' => test()->sfax->id, 'type' => InvoiceType::Invoice, 'customer_id' => test()->customer->id]);
    InvoiceLine::query()->create([
        'invoice_id' => $invoice->id, 'position' => 1, 'nature' => InvoiceLineNature::Rental, 'tax_code_id' => TaxCode::query()->where('code', 'RENTAL')->value('id'),
        'label' => 'Location', 'quantity' => '1.000', 'unit_amount_excl_tax' => '100.000', 'total_excl_tax_amount' => '100.000',
    ]);

    return $issue ? app(IssueInvoice::class)->handle(app(ValidateInvoice::class)->handle($invoice, test()->admin), test()->admin) : $invoice;
}

it('shows the checks, the preview and the provisional banner to the head office only (D75, Q1)', function () {
    $url = AccountingExportPage::getUrl(['mois' => '2027-03']);

    $this->actingAs($this->agent)->get($url)->assertForbidden();
    $this->actingAs($this->admin)->get($url)->assertOk()
        ->assertSee('Exports · mars 2027')
        ->assertSee('Format provisoire.')
        ->assertSee('Numérotation des factures continue, sans trou (RG-07)')
        ->assertSee('Toutes les caisses du mois sont clôturées')
        ->assertSee((string) $this->invoice->number)
        ->assertSee('Avoirs (H-01)')
        ->assertSee('Générez au moins un journal avant de clôturer.');

    config(['aviator.exports.provisional_format' => false]);
    $this->get($url)->assertOk()->assertDontSee('Format provisoire.');
});

it('downloads a journal through a signed, logged link; same data, same file (D74, D75)', function () {
    $this->actingAs($this->admin);
    $page = Livewire::test(AccountingExportPage::class)->assertSet('month', '2027-03')->call('download', 'csv');
    $file = ExportFile::query()->sole();
    $link = (string) $page->effects['redirect'];

    expect($file->path)->toBe('exports/2027-03/aviator_ventes_2027-03_consolide_v1.csv')
        ->and($link)->toContain('signature=');

    $this->get($link)->assertOk()->assertDownload('aviator_ventes_2027-03_consolide_v1.csv');
    $logged = Activity::query()->where('event', 'export_downloaded')->sole();
    expect($logged->causer_id)->toBe($this->admin->id)
        ->and($logged->properties['sha256'])->toBe($file->sha256);

    // Lien sans signature, ou utilisé par l'agence : refusé.
    $this->get(route('filament.admin.private-files.export', ['file' => $file->id]))->assertForbidden();
    $this->actingAs($this->agent)->get($link)->assertNotFound();

    // Même mois, mêmes données : le même fichier, aucune nouvelle version.
    $this->actingAs($this->admin);
    Livewire::test(AccountingExportPage::class)->call('download', 'csv')->assertRedirect();
    expect(ExportFile::query()->count())->toBe(1)
        ->and(ExportPeriod::query()->sole()->status)->toBe(ExportPeriodStatus::Exported);
});

it('keeps the closing disabled while a check fails, with the direct action (D73)', function () {
    CarbonImmutable::setTestNow('2027-03-20 09:00');
    $draft = exportsPageInvoice(issue: false);
    CarbonImmutable::setTestNow('2027-04-02 10:00');
    app(GenerateJournal::class)->handle('2027-03', AccountingJournal::Sales, null, ExportFormat::Csv, $this->admin);

    $this->actingAs($this->admin);
    Livewire::test(AccountingExportPage::class)
        ->assertSee('1 facture en brouillon créée dans le mois : Brouillon n° '.$draft->id)
        ->assertSee('Valider la facture')
        ->assertSee('Corrigez d\'abord les points bloquants signalés ci-dessus.')
        ->set('confirmed', true)
        ->call('close')
        ->assertNotified('Clôture impossible, contrôles en défaut : 1 facture en brouillon créée dans le mois.');

    expect(ExportPeriod::query()->sole()->status)->toBe(ExportPeriodStatus::Exported);
});

it('closes the month once confirmed; only the super admin reopens it, with a reason (H-06, Q83)', function () {
    app(GenerateJournal::class)->handle('2027-03', AccountingJournal::Sales, null, ExportFormat::Csv, $this->admin);

    $this->actingAs($this->admin);
    Livewire::test(AccountingExportPage::class)
        // Facture du mois non soldée : point « à vérifier », coché par l'admin (D89).
        ->assertSee('1 facture du mois non soldée')
        ->assertSee('Cochez « Vérifié » sur chaque point à vérifier ci-dessus.')
        ->call('verify', 'unpaid_invoices', true)
        ->assertSee('Vérifié par '.$this->admin->name)
        ->assertSee('Cochez la confirmation pour clôturer.')
        ->set('confirmed', true)
        ->call('close')
        ->assertNotified('Période mars 2027 clôturée : plus aucune écriture datée du mois (RG-12).')
        ->assertSee('Mars 2027 est clôturée')
        ->assertActionHidden('reopen');

    expect(ExportPeriod::query()->sole()->status)->toBe(ExportPeriodStatus::Closed)
        ->and(ExportFile::query()->sole()->is_closing_reference)->toBeTrue();

    $this->actingAs($this->superAdmin);
    Livewire::test(AccountingExportPage::class)
        ->assertActionVisible('reopen')
        ->callAction('reopen', ['reason' => 'Facture de mars oubliée par l\'agence'])
        ->assertNotified('Période mars 2027 rouverte.');

    expect(ExportPeriod::query()->sole())
        ->status->toBe(ExportPeriodStatus::Exported)
        ->reopened_by->toBe($this->superAdmin->id);
});
