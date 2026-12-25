<?php

use App\Domain\Availability\Actions\SaveReservation;
use App\Domain\Crm\Actions\UpdateCustomer;
use App\Domain\Crm\Exceptions\CrmException;
use App\Domain\Crm\Exceptions\CustomerBlocked;
use App\Domain\Crm\Import\CustomerImporter;
use App\Domain\Crm\Import\CustomerImportFile;
use App\Domain\Rental\Actions\OpenContract;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Enums\CustomerImportOutcome;
use App\Enums\CustomerImportStatus;
use App\Enums\ReservationStatus;
use App\Filament\Pages\ToolsPage;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\CustomerImport;
use App\Models\CustomerImportRow;
use App\Models\Driver;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use App\Support\Files\SpreadsheetWriters;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Import des clients existants (phase 7, lot L7, K-06, D63) : simulation obligatoire sans
 * écriture, doublons (fichier et base) non importés, lignes rejetées sans recopier la valeur
 * fautive, fiches « à compléter » qui ne peuvent pas louer, import par paquets de 200 lignes,
 * reprise sans double import, super admin seul. Données de test au format du modèle (Q18).
 */

const IMPORT_HEADER = ['type', 'prenom', 'nom', 'raison_sociale', 'matricule_fiscal', 'rne', 'date_naissance', 'nationalite',
    'telephone', 'email', 'adresse', 'ville', 'pays', 'type_piece', 'numero_piece', 'expiration_piece', 'numero_permis',
    'date_permis', 'agence_origine', 'source'];

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-10 09:00');
    Storage::fake(PrivateFiles::DISK);

    $this->tunis = Agency::factory()->create(['code' => 'TUN', 'name' => 'Tunis']);
    $this->djerba = Agency::factory()->create(['code' => 'DJE', 'name' => 'Djerba']);
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->tunis->id]);
    $this->importer = app(CustomerImporter::class);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * Ligne valide d'un particulier, au format du modèle.
 *
 * @return array<string, string|null>
 */
function importLine(int $n, array $overrides = []): array
{
    return array_merge(array_fill_keys(IMPORT_HEADER, null), [
        'type' => 'particulier', 'prenom' => 'Client', 'nom' => 'Numéro '.$n, 'date_naissance' => '05/03/1980',
        'nationalite' => 'TN', 'telephone' => sprintf('2%07d', $n), 'email' => "client{$n}@exemple.tn", 'ville' => 'Tunis', 'pays' => 'TN',
        'type_piece' => 'cin', 'numero_piece' => sprintf('%08d', 10000000 + $n), 'expiration_piece' => '31/12/2030',
        'numero_permis' => $n % 2 === 0 ? sprintf('TN %06d', $n) : null, 'date_permis' => $n % 2 === 0 ? '01/06/2005' : null,
        'agence_origine' => $n % 3 === 0 ? 'DJE' : 'TUN', 'source' => 'agence',
    ], $overrides);
}

/**
 * @param  list<array<string, string|null>>  $lines
 * @param  list<string>|null  $header
 */
function importXlsx(array $lines, ?array $header = null): string
{
    $header ??= IMPORT_HEADER;
    $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->addRow(Row::fromValues($header));

    foreach ($lines as $line) {
        $writer->addRow(Row::fromValues(array_map(fn (string $column) => $line[$column] ?? null, $header)));
    }

    SpreadsheetWriters::close($writer);

    return $path;
}

/**
 * @return list<list<mixed>>
 */
function importReportRows(CustomerImport $import): array
{
    $reader = new Reader;
    $reader->open(Storage::disk(PrivateFiles::DISK)->path((string) $import->report_path));
    $rows = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
    }

    $reader->close();

    return $rows;
}

/**
 * Fichier de 1 000 lignes : doublons internes et externes, anomalies, lignes sans pièce ni permis.
 * Ligne du fichier = indice + 2 (en-têtes en ligne 1).
 *
 * @return array{path: string, existing: Customer}
 */
function thousandLineFile(): array
{
    $existing = Customer::factory()->create(['id_document_type' => 'cin', 'id_document_number' => '07000001', 'phone' => null, 'origin_agency_id' => test()->tunis->id]);
    Driver::query()->create(['customer_id' => $existing->id, 'first_name' => 'Déjà', 'last_name' => 'Connu', 'license_number' => 'TN-EXT-77']);

    $lines = [];
    for ($n = 1; $n <= 1000; $n++) {
        $lines[] = importLine($n);
    }

    // Doublons dans le fichier : téléphone, pièce, permis d'une ligne précédente.
    $lines[10] = importLine(11, ['telephone' => $lines[5]['telephone']]);
    $lines[20] = importLine(21, ['numero_piece' => $lines[3]['numero_piece']]);
    $lines[4] = importLine(5, ['numero_permis' => 'TN-UNIQUE-5']);
    $lines[30] = importLine(31, ['numero_permis' => 'tn unique 5']);
    // Doublons avec la base : pièce d'un client, permis d'un conducteur (saisie différente).
    $lines[40] = importLine(41, ['numero_piece' => '0700 0001']);
    $lines[50] = importLine(51, ['numero_permis' => 'tn-ext-77']);
    // Anomalies.
    $lines[60] = importLine(61, ['type' => 'inconnu']);
    $lines[70] = importLine(71, ['agence_origine' => 'XXX']);
    $lines[80] = importLine(81, ['date_naissance' => '31/02/1990']);
    $lines[90] = importLine(91, ['email' => 'pas-un-mail-secret']);
    $lines[100] = importLine(101, ['numero_piece' => '9123456']);
    $lines[121] = importLine(122, ['type' => 'entreprise', 'prenom' => null, 'nom' => null, 'raison_sociale' => 'Transports Sud', 'numero_piece' => null, 'type_piece' => null, 'numero_permis' => 'TN 999']);
    // Sans pièce ni permis : importées « à compléter ».
    $lines[110] = importLine(111, ['numero_piece' => null, 'type_piece' => null, 'numero_permis' => null]);
    $lines[111] = importLine(112, ['numero_piece' => null, 'type_piece' => null, 'numero_permis' => null]);
    $lines[120] = importLine(121, ['type' => 'entreprise', 'prenom' => null, 'nom' => null, 'raison_sociale' => 'Médina Services', 'numero_piece' => null, 'type_piece' => null, 'numero_permis' => null, 'matricule_fiscal' => '1234567A']);

    return ['path' => importXlsx($lines), 'existing' => $existing];
}

// --- Simulation -----------------------------------------------------------------------

it('simule un fichier de 1 000 lignes sans rien écrire : doublons, anomalies, fiches à compléter, rapport sans valeur fautive', function () {
    ['path' => $path] = thousandLineFile();
    $customers = Customer::query()->count();
    $drivers = Driver::query()->count();

    $import = $this->importer->simulateFile($path, $this->superAdmin);

    expect($import->status)->toBe(CustomerImportStatus::Simulated)
        ->and($import->total_rows)->toBe(1000)
        ->and($import->duplicate_count)->toBe(5)
        ->and($import->anomaly_count)->toBe(6)
        ->and($import->incomplete_count)->toBe(3)
        ->and($import->imported_count)->toBe(989)
        ->and($import->readyCount())->toBe(986)
        // Aucune écriture de client, de conducteur ni de ligne d'import.
        ->and(Customer::query()->count())->toBe($customers)
        ->and(Driver::query()->count())->toBe($drivers)
        ->and(CustomerImportRow::query()->count())->toBe(0)
        ->and(Storage::disk(PrivateFiles::DISK)->exists($import->file_path))->toBeTrue()
        ->and($import->file_sha256)->toBe(hash_file('sha256', $path));

    $report = importReportRows($import);
    $byLine = collect(array_slice($report, 2))->keyBy(fn (array $row) => (int) $row[0]);

    expect($report[1])->toBe(['Ligne', 'Client', 'Résultat', 'Détail', 'Traitement'])
        ->and(count($report))->toBe(1002)
        ->and($byLine[12][3])->toBe('Doublon : même téléphone que la ligne 7')
        ->and($byLine[22][3])->toBe('Doublon : même pièce d\'identité que la ligne 5')
        ->and($byLine[32][3])->toBe('Doublon : même permis que la ligne 6')
        ->and($byLine[42][3])->toBe('Doublon : même pièce d\'identité qu\'un client déjà enregistré (fiche créée le 10/03/2027)')
        ->and($byLine[52][3])->toStartWith('Doublon : même permis qu\'un client déjà enregistré')
        ->and($byLine[62][3])->toBe('« type » : valeur hors liste (particulier ou entreprise)')
        ->and($byLine[72][3])->toBe('« agence_origine » : agence inconnue (DJE, TUN)')
        ->and($byLine[82][3])->toBe('« date_naissance » : date non valide (JJ/MM/AAAA)')
        ->and($byLine[92][3])->toBe('« email » : adresse non valide')
        ->and($byLine[102][3])->toStartWith('« numero_piece » : CIN de moins de 8 chiffres')
        ->and($byLine[123][3])->toStartWith('« numero_permis » : une entreprise n\'a pas de permis')
        ->and($byLine[112][2])->toBe('Prête, à compléter')
        ->and($byLine[122][1])->toBe('Médina Services')
        ->and($byLine[3][2])->toBe('Prête')
        ->and($byLine[3][1])->toBe('Client Numéro 2');

    // Le rapport ne recopie aucune valeur fautive.
    $flat = json_encode($report, JSON_UNESCAPED_UNICODE);
    expect($flat)->not->toContain('pas-un-mail-secret')->not->toContain('XXX')->not->toContain('9123456')
        ->not->toContain('31/02/1990')->not->toContain('TN 999');

    $logged = Activity::query()->where('log_name', 'customer_access')->where('event', 'customer_import_simulated')->sole();
    expect($logged->causer_id)->toBe($this->superAdmin->id)
        ->and($logged->properties->all())->toBe(['import_id' => $import->id, 'rows' => 1000, 'imported' => 989, 'incomplete' => 3, 'duplicates' => 5, 'rejected' => 6]);
});

// --- Import par paquets et reprise ----------------------------------------------------

it('importe par paquets de 200 lignes et reprend sans double import (D63)', function () {
    ['path' => $path, 'existing' => $existing] = thousandLineFile();
    $before = Customer::query()->count();
    $import = $this->importer->simulateFile($path, $this->superAdmin);

    // Import impossible sans l'avoir lancé.
    expect(fn () => $this->importer->importBatch($import, $this->superAdmin))->toThrow(CrmException::class, 'n\'est pas lancé');

    $this->importer->start($import, $this->superAdmin);

    // Deux paquets, puis interruption : 400 lignes traitées.
    expect($this->importer->importBatch($import, $this->superAdmin))->toBeFalse()
        ->and($this->importer->importBatch($import, $this->superAdmin))->toBeFalse()
        ->and($import->rows()->count())->toBe(400)
        ->and($import->refresh()->status)->toBe(CustomerImportStatus::Importing);

    // Reprise par un nouveau processus (commande ou page) : relance, puis paquets restants.
    $resumed = app(CustomerImporter::class);
    $resumed->start($import, $this->superAdmin);
    $calls = 0;
    while (! $resumed->importBatch($import, $this->superAdmin)) {
        $calls++;
    }

    $import->refresh();
    $rows = $import->rows()->get()->keyBy('row_number');

    expect($calls)->toBe(2)
        ->and($import->status)->toBe(CustomerImportStatus::Imported)
        ->and($import->imported_at?->toDateTimeString())->toBe('2027-03-10 09:00:00')
        ->and($rows)->toHaveCount(1000)
        ->and(Customer::query()->count())->toBe($before + 989)
        ->and(Customer::query()->whereNotNull('import_row_id')->count())->toBe(989)
        ->and(Customer::query()->where('needs_completion', true)->count())->toBe(3)
        ->and([$import->imported_count, $import->incomplete_count, $import->duplicate_count, $import->anomaly_count])->toBe([989, 3, 5, 6])
        // Les doublons du fichier citent la ligne importée, retrouvée en base.
        ->and($rows[12]->message)->toBe('Doublon : même téléphone que la ligne 7')
        ->and($rows[32]->message)->toBe('Doublon : même permis que la ligne 6')
        ->and($rows[42]->outcome)->toBe(CustomerImportOutcome::Duplicate)
        ->and($rows[62]->outcome)->toBe(CustomerImportOutcome::Rejected)
        ->and($rows[62]->customer_id)->toBeNull();

    // Fiche créée : valeurs du fichier, pièce chiffrée et retrouvable, particulier devenu conducteur.
    $created = Customer::query()->findOrFail($rows[3]->customer_id);
    $driver = Driver::query()->where('customer_id', $created->id)->sole();
    expect($created->displayName())->toBe('Client Numéro 2')
        ->and($created->origin_agency_id)->toBe($this->tunis->id)
        ->and($created->id_document_type)->toBe('cin')
        ->and($created->id_document_number)->toBe('10000002')
        ->and($created->id_document_expires_at?->format('Y-m-d'))->toBe('2030-12-31')
        ->and($created->birth_date?->format('Y-m-d'))->toBe('1980-03-05')
        ->and($created->phone_search)->toBe('+21620000002')
        ->and($created->needs_completion)->toBeFalse()
        ->and($created->import_row_id)->toBe($rows[3]->id)
        ->and($created->created_by)->toBe($this->superAdmin->id)
        ->and($driver->license_number)->toBe('TN 000002')
        ->and($driver->license_issued_on?->format('Y-m-d'))->toBe('2005-06-01');

    $company = Customer::query()->findOrFail($rows[122]->customer_id);
    expect($company->company_name)->toBe('Médina Services')
        ->and($company->tax_id)->toBe('1234567A')
        ->and($company->needs_completion)->toBeTrue();

    // Le client existant n'est ni modifié ni dupliqué.
    expect(Customer::query()->where('id_document_hash', $existing->refresh()->id_document_hash)->count())->toBe(1);

    // Un paquet de plus ne fait rien ; le même fichier ne s'importe pas deux fois.
    expect($resumed->importBatch($import, $this->superAdmin))->toBeTrue()
        ->and(Customer::query()->count())->toBe($before + 989)
        ->and(fn () => $this->importer->simulateFile($path, $this->superAdmin))->toThrow(CrmException::class, 'déjà été importé le 10/03/2027')
        ->and(fn () => $this->importer->start($import, $this->superAdmin))->toThrow(CrmException::class, 'déjà importé');

    // Rapport final et journal, sans valeur du fichier.
    $report = collect(array_slice(importReportRows($import->refresh()), 2))->keyBy(fn (array $row) => (int) $row[0]);
    expect($report[3][2])->toBe('Importée')
        ->and($report[112][2])->toBe('Importée, à compléter')
        ->and($report[12][2])->toBe('Doublon non importé');

    expect(Activity::query()->where('event', 'customer_import_started')->count())->toBe(1)
        ->and(Activity::query()->where('event', 'customer_import_completed')->sole()->properties['imported'])->toBe(989);
});

it('n\'importe qu\'après une simulation sur le même fichier', function () {
    $import = $this->importer->simulateFile(importXlsx([importLine(1), importLine(2)]), $this->superAdmin);

    Storage::disk(PrivateFiles::DISK)->put($import->file_path, 'modifié');

    expect(fn () => $this->importer->start($import, $this->superAdmin))->toThrow(CrmException::class, 'le fichier a changé depuis la simulation')
        ->and(Customer::query()->count())->toBe(0);
});

it('refuse un fichier sans colonne obligatoire, vide, d\'un autre format ou illisible, sans le conserver', function (string $case, string $message) {
    $path = match ($case) {
        'missing' => importXlsx([importLine(1)], ['prenom', 'nom', 'telephone']),
        'empty' => importXlsx([]),
        default => tempnam(sys_get_temp_dir(), 'imp').'.'.$case,
    };

    if ($case === 'pdf') {
        file_put_contents($path, '%PDF-1.4');
    } elseif ($case === 'xlsx') {
        file_put_contents($path, 'pas un classeur');
    }

    // Fichiers déjà présents : un reste d'un test précédent que Storage::fake n'a pas pu effacer sous Windows.
    $before = Storage::disk(PrivateFiles::DISK)->allFiles('imports');

    expect(fn () => $this->importer->simulateFile($path, $this->superAdmin))->toThrow(CrmException::class, $message)
        ->and(CustomerImport::query()->count())->toBe(0)
        ->and(Storage::disk(PrivateFiles::DISK)->allFiles('imports'))->toBe($before);
})->with([
    'colonnes obligatoires absentes' => ['missing', 'colonne obligatoire absente : type, agence_origine'],
    'aucune ligne' => ['empty', 'aucune ligne de client'],
    'PDF' => ['pdf', 'format non reconnu'],
    'classeur illisible' => ['xlsx', 'fichier illisible'],
]);

it('lit un CSV d\'Excel : séparateur « ; », BOM, en-têtes accentués et synonymes, colonne inconnue ignorée', function () {
    $path = tempnam(sys_get_temp_dir(), 'imp').'.csv';
    file_put_contents($path, "\u{FEFF}Type;Prénom;Nom;Téléphone;E-mail;Type de pièce;N° de pièce;Agence;Remarques\n"
        ."Particulier;Amel;Jaziri;+216 98 765 432;amel@exemple.tn;passeport;X1234567;tun;cliente fidèle\n"
        .";;;;;;;;\n"
        ."particulier;Sami;Ferchichi;98765432;;CIN;08877665;DJE;\n");

    $import = $this->importer->simulateFile($path, $this->superAdmin);
    $file = CustomerImportFile::open(Storage::disk(PrivateFiles::DISK)->path($import->file_path), 'csv');

    expect($file->recognizedCount())->toBe(8)
        ->and($file->ignored)->toBe(['Remarques'])
        ->and($import->total_rows)->toBe(2)
        // Même téléphone sous deux écritures : doublon de la ligne 2 (ligne vide 3 sautée).
        ->and($import->duplicate_count)->toBe(1)
        ->and(collect(array_slice(importReportRows($import), 2))->firstWhere(0, 4)[3])->toBe('Doublon : même téléphone que la ligne 2');

    $this->importer->importAll($import, $this->superAdmin);

    $amel = Customer::query()->sole();
    expect($amel->id_document_type)->toBe('passport')
        ->and($amel->origin_agency_id)->toBe($this->tunis->id)
        ->and($amel->phone)->toBe('+216 98 765 432');
});

// --- Droits --------------------------------------------------------------------------

it('réserve l\'import au super admin : refus journalisé pour l\'admin et l\'agence', function () {
    $path = importXlsx([importLine(1)]);

    foreach ([$this->admin, $this->agent] as $user) {
        expect(fn () => $this->importer->simulateFile($path, $user))->toThrow(CrmException::class, 'réservé au super admin');
    }

    $import = $this->importer->simulateFile($path, $this->superAdmin);

    expect(fn () => $this->importer->start($import, $this->admin))->toThrow(CrmException::class)
        ->and(fn () => $this->importer->downloadReport($import, $this->agent))->toThrow(CrmException::class)
        ->and(Activity::query()->where('event', 'access_denied')->where('properties->target', 'customer_import')->count())->toBe(4)
        ->and(Customer::query()->count())->toBe(0);
});

// --- Fiche à compléter : pas de location (D40, D63) -------------------------------------

it('interdit la réservation et le contrat d\'une fiche importée sans pièce ni permis, jusqu\'à ce qu\'elle soit complétée', function () {
    $import = $this->importer->simulateFile(importXlsx([importLine(1, ['numero_piece' => null, 'type_piece' => null])]), $this->superAdmin);
    $this->importer->importAll($import, $this->superAdmin);
    $customer = customerFoundBy(Customer::query()->sole(), $this->agent);

    $category = VehicleCategory::factory()->create();
    $season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $this->admin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $category->id, 'season_id' => $season->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '100,000']],
    ], $this->admin);
    $vehicle = Vehicle::factory()->create(['agency_id' => $this->tunis->id, 'vehicle_category_id' => $category->id]);
    foreach (['insurance', 'technical_inspection'] as $type) {
        VehicleDocument::query()->create(['vehicle_id' => $vehicle->id, 'type' => $type, 'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31']);
    }
    $data = [
        'customer_id' => $customer->id, 'agency_id' => $this->tunis->id, 'vehicle_category_id' => $category->id,
        'vehicle_id' => $vehicle->id, 'starts_at' => '2027-03-20 09:00', 'ends_at' => '2027-03-22 09:00',
    ];

    expect($customer->needs_completion)->toBeTrue()
        ->and(fn () => app(SaveReservation::class)->handle(null, $data + ['status' => 'confirmed'], $this->agent))
        ->toThrow(CustomerBlocked::class, 'Fiche client à compléter')
        ->and(fn () => app(SaveReservation::class)->handle(null, $data + ['status' => 'draft'], $this->agent))
        ->toThrow(CustomerBlocked::class, 'Fiche client à compléter')
        ->and(fn () => app(OpenContract::class)->atCounter([
            'customer_id' => $customer->id, 'agency_id' => $this->tunis->id, 'vehicle_id' => $vehicle->id,
            'starts_at' => '2027-03-10 09:00', 'ends_at' => '2027-03-12 09:00',
        ], $this->agent))->toThrow(CustomerBlocked::class, 'Fiche client à compléter');

    // Pièce saisie au comptoir : la fiche est complète et peut réserver.
    app(UpdateCustomer::class)->handle($customer, ['id_document_type' => 'cin', 'id_document_number' => '08877001'], $this->agent);

    expect($customer->refresh()->needs_completion)->toBeFalse()
        ->and(app(SaveReservation::class)->handle(null, $data + ['status' => 'confirmed'], $this->agent)->status)->toBe(ReservationStatus::Confirmed);
});

// --- Page « Import et sauvegarde » (BO-Outils) et commande --------------------------------

it('ouvre la page au super admin seul', function () {
    $this->actingAs($this->superAdmin)->get(ToolsPage::getUrl())
        ->assertOk()
        ->assertSee('Import des clients depuis Excel')
        ->assertSee('Aucun fichier contrôlé')
        ->assertDontSee('Sauvegarder maintenant');

    foreach ([$this->admin, $this->agent] as $user) {
        $this->actingAs($user)->get(ToolsPage::getUrl())->assertForbidden();
    }
});

it('contrôle un fichier déposé, affiche le rapport, importe par paquets et journalise le téléchargement du rapport', function () {
    $lines = [
        importLine(1),
        importLine(2, ['numero_piece' => null, 'type_piece' => null, 'numero_permis' => null, 'prenom' => 'Rania', 'nom' => 'Ayari']),
        importLine(3, ['telephone' => '20000001']),
        importLine(4, ['email' => 'faux']),
    ];
    // Dépôt en CSV ; le dépôt d'un .xlsx est vérifié dans le navigateur.
    $csv = implode(';', [...IMPORT_HEADER, 'Remarques'])."\n";
    foreach ($lines as $line) {
        $csv .= implode(';', array_map(fn (string $column): string => (string) ($line[$column] ?? ''), IMPORT_HEADER)).";\n";
    }
    $upload = UploadedFile::fake()->createWithContent('clients-aviator-2027.csv', $csv);

    // Livewire refuse un fichier temporaire « ancien » : horloge réelle le temps du dépôt.
    CarbonImmutable::setTestNow();
    $page = Livewire::actingAs($this->superAdmin)->test(ToolsPage::class)
        ->callAction('upload', ['file' => $upload])
        ->assertHasNoActionErrors();
    CarbonImmutable::setTestNow('2027-03-10 09:00');

    $page
        ->assertSee('clients-aviator-2027.csv')
        ->assertSee('4 lignes · 20 colonnes reconnues sur 20')
        ->assertSee('Colonne ignorée : « Remarques »')
        ->assertSee('clients prêts à importer')
        ->assertSee('Doublon : même téléphone que la ligne 2')
        ->assertSee('« email » : adresse non valide')
        ->assertSee('Rania Ayari')
        ->assertSee('Aucune donnée n\'est écrite avant de lancer l\'import', false)
        ->assertSee('Importer 2 clients');

    expect(Customer::query()->count())->toBe(0)
        ->and(CustomerImport::query()->sole()->original_name)->toBe('clients-aviator-2027.csv')
        ->and(Storage::disk(PrivateFiles::DISK)->allFiles(PrivateFiles::UPLOAD_DIRECTORY))->toBe([]);

    $page->callAction('import')->assertSee('Import en cours');
    expect(CustomerImport::query()->sole()->status)->toBe(CustomerImportStatus::Importing);

    $page->call('step')
        ->assertSee('2 clients importés ; rapport téléchargeable et import inscrit au journal d\'audit', false)
        ->assertDontSee('Importer 2 clients');

    expect(Customer::query()->count())->toBe(2)
        ->and(Customer::query()->where('needs_completion', true)->sole()->displayName())->toBe('Rania Ayari');

    $page->callAction('downloadReport')->assertFileDownloaded();

    $download = Activity::query()->where('event', 'customer_import_report_downloaded')->sole();
    expect($download->causer_id)->toBe($this->superAdmin->id)
        ->and(json_encode($download->properties))->not->toContain('Rania');
});

it('importe en ligne de commande : simulation seule par défaut, puis import et reprise', function () {
    $path = importXlsx([importLine(1), importLine(2), importLine(3, ['type' => null])]);

    $this->artisan('aviator:import-customers', ['file' => $path, '--user' => $this->admin->email])
        ->expectsOutputToContain('Indiquez un super admin actif')
        ->assertFailed();

    $this->artisan('aviator:import-customers', ['file' => $path, '--user' => $this->superAdmin->email])
        ->expectsOutputToContain('aucun client écrit')
        ->assertSuccessful();
    expect(Customer::query()->count())->toBe(0);

    $simulated = CustomerImport::query()->sole();
    $this->artisan('aviator:import-customers', ['--resume' => $simulated->id, '--user' => $this->superAdmin->email])
        ->expectsOutputToContain('terminé')
        ->assertSuccessful();

    expect(Customer::query()->count())->toBe(2)
        ->and($simulated->refresh()->status)->toBe(CustomerImportStatus::Imported);

    $this->artisan('aviator:import-customers', ['file' => $path, '--user' => $this->superAdmin->email, '--import' => true])
        ->expectsOutputToContain('déjà été importé')
        ->assertFailed();
});
