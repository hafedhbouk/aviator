<?php

use App\Domain\Availability\Actions\SaveReservation;
use App\Domain\Availability\Exceptions\ReservationException;
use App\Domain\Crm\CustomerCard;
use App\Domain\Rental\Actions\OpenContract;
use App\Domain\Rental\Exceptions\ContractException;
use App\Filament\Resources\Reservations\Pages\CreateReservation;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Fuites indirectes du carnet d'adresses (phase 7, lot L5, RG-14, D13, D60) : recherche
 * globale, sélecteurs de client, exports, choix d'un client par un numéro deviné. Le carnet
 * lui-même et le scénario 13 : AddressBookTest ; la fiche : CustomerRecordAccessTest et
 * CustomerRecordTest (état Livewire compris).
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-10 09:00');

    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->category = VehicleCategory::factory()->create();
    $this->stranger = Customer::factory()->create(['first_name' => 'Inès', 'last_name' => 'Mabrouk', 'phone' => '21 333 444', 'origin_agency_id' => $this->sfax->id]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * @return array<string, mixed>
 */
function leakReservationData(Customer $customer): array
{
    return [
        'customer_id' => $customer->id, 'agency_id' => test()->sfax->id, 'return_agency_id' => test()->sfax->id,
        'vehicle_category_id' => test()->category->id, 'starts_at' => '2027-04-10 09:00:00', 'ends_at' => '2027-04-13 09:00:00',
        'status' => 'draft',
    ];
}

/**
 * Fichiers PHP de app/ (ou d'un de ses dossiers) dont le code (hors commentaires) contient le motif.
 *
 * @return list<string>
 */
function appFilesMatching(string $pattern, string $folder = ''): array
{
    $found = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path($folder), FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $code = implode('', array_map(
            fn (PhpToken $token): string => $token->is([T_COMMENT, T_DOC_COMMENT]) ? '' : $token->text,
            PhpToken::tokenize((string) file_get_contents($file->getPathname())),
        ));

        if (preg_match($pattern, $code) === 1) {
            $found[] = str_replace('\\', '/', substr($file->getPathname(), strlen(app_path()) + 1));
        }
    }

    sort($found);

    return $found;
}

// --- Numéro de client deviné ---------------------------------------------------------

it('refuse une réservation pour un client que l\'agence n\'a pas retrouvé (numéro deviné), et journalise le refus', function () {
    expect(fn () => app(SaveReservation::class)->handle(null, leakReservationData($this->stranger), $this->agent))
        ->toThrow(ReservationException::class, 'retrouvez-le d\'abord par la recherche exacte');

    expect(Reservation::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(Activity::query()->where('event', 'access_denied')->where('properties->customer_id', $this->stranger->id)->count())->toBe(1);

    // Une fois le client retrouvé, le contrôle d'accès laisse passer (la suite de la réservation,
    // tarifs compris, est couverte par ReservationTest).
    customerFoundBy($this->stranger, $this->agent);

    try {
        app(SaveReservation::class)->handle(null, leakReservationData($this->stranger), $this->agent);
        $refusal = null;
    } catch (Throwable $exception) {
        $refusal = $exception->getMessage();
    }

    expect($refusal ?? '')->not->toContain('recherche exacte');
});

it('refuse un contrat au comptoir pour un client que l\'agence n\'a pas retrouvé', function () {
    $vehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $this->category->id]);

    expect(fn () => app(OpenContract::class)->atCounter([
        'customer_id' => $this->stranger->id, 'agency_id' => $this->sfax->id, 'vehicle_id' => $vehicle->id,
        'starts_at' => '2027-03-10 09:00:00', 'ends_at' => '2027-03-12 09:00:00',
    ], $this->agent))->toThrow(ContractException::class, 'retrouvez-le d\'abord par la recherche exacte');
});

it('interdit au navigateur d\'ajouter un client aux résultats de recherche de la réservation', function () {
    $this->actingAs($this->agent);

    Livewire::test(CreateReservation::class)
        ->set('customerResults', [app(CustomerCard::class)->for($this->stranger)]);
})->throws(CannotUpdateLockedPropertyException::class);

// --- Recherche globale, sélecteurs, exports ------------------------------------------

it('ne rend aucune ressource cherchable par la recherche globale de Filament', function () {
    $searchable = collect(Filament::getPanel('admin')->getResources())
        ->filter(fn (string $resource): bool => is_subclass_of($resource, Resource::class) && $resource::canGloballySearch())
        ->values()->all();

    expect($searchable)->toBe([]);
});

it('n\'a aucun sélecteur de client alimenté par la base (relation ou liste de tous les clients)', function () {
    // Les sélecteurs sont dans l'interface (app/Filament) ; le domaine lit des identifiants, pas des listes à choisir.
    expect(appFilesMatching('/relationship\(\s*(name:\s*)?[\'"](customer|referrer|customers)[\'"]/', 'Filament'))->toBe([])
        ->and(appFilesMatching('/Customer::(query\(\)|all\(\))[^;]*->(pluck|lists)\(/', 'Filament'))->toBe([]);
});

it('n\'utilise aucun export générique de Filament : seul le carnet exporte des clients, par AddressBook', function () {
    // Le rapport d'import (L7) ne contient que le nom des clients et le résultat de chaque ligne :
    // super admin seul, téléchargement journalisé (CustomerImporter::downloadReport).
    // Le rapport de coûts (phase 8, L7) ne contient aucun client : véhicules, fournisseurs,
    // montants (CostReportExport), siège seulement.
    // Les journaux comptables (phase 8, L10) ne portent du client que son code, son nom, son
    // matricule fiscal et son type, jamais ses coordonnées (D71, D13) : lien signé, admin et
    // super admin (policy download), chaque téléchargement journalisé (ExportFileController).
    // Les statistiques (phase 9, L7) : export par onglet en agrégats, sans client (StatisticsExport,
    // statistics.export) ; classement nominatif des meilleurs clients, nom seul, super admin seul
    // et journalisé (CustomersReport::exportTopCustomers, D83).
    // Le journal d'audit (phase 9, L16) : date, auteur, type, opération, objet (« Customer #12 »),
    // adresse IP et appareil, sans les propriétés, donc sans donnée de fiche client ; super admin
    // seul (audit.view) et journalisé (AuditTrail::export, audit_exported).
    expect(appFilesMatching('/Filament\\\\Actions\\\\Export|ExportBulkAction|Exports\\\\Exporter/'))->toBe([])
        ->and(appFilesMatching('/->download\(|streamDownload\(/'))->toBe([
            'Filament/Pages/FiscalConfigurationReportPage.php',
            'Filament/Pages/StatisticsPage.php',
            'Filament/Pages/ToolsPage.php',
            'Filament/Resources/ActivityLogs/Pages/ListActivityLogs.php',
            'Filament/Resources/Customers/Pages/ListCustomers.php',
            'Filament/Resources/Expenses/Pages/ListExpenses.php',
            'Http/Controllers/ExportFileController.php',
        ]);
});

it('ne charge les coordonnées d\'un client dans aucune carte ni aucun résultat de recherche', function () {
    $card = app(CustomerCard::class)->for($this->stranger);

    expect(json_encode($card))->not->toContain('21 333 444')
        ->and(array_keys($card))->not->toContain('phone')
        ->and(array_keys($card))->not->toContain('email');
});

it('ne reprend pas un client deviné dans l\'adresse de la réservation (?client=)', function () {
    $this->actingAs($this->agent)
        ->get(ReservationResource::getUrl('create', ['client' => $this->stranger->id]))
        ->assertOk()
        ->assertDontSee('Inès Mabrouk');
});

it('n\'ouvre aucune donnée client à un utilisateur sans profil', function () {
    $nobody = User::factory()->create();

    expect($nobody->can('viewAny', Customer::class))->toBeFalse()
        ->and($nobody->can('view', $this->stranger))->toBeFalse()
        ->and($nobody->can('export', Customer::class))->toBeFalse();
});
