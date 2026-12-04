<?php

use App\Domain\Crm\Actions\RecordConsent;
use App\Domain\Crm\AddressBook;
use App\Enums\RecommendationLevel;
use App\Enums\RecommendationStatus;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\CustomerRecommendation;
use App\Models\Driver;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Carnet d'adresses (phase 7, lot L5, K-03, RG-14, D13, BO-Carnet) et scénario de recette 13 :
 * l'admin du siège ou un utilisateur d'agence tente d'ouvrir le carnet complet ou d'exporter
 * les clients ; refus, tentative journalisée. Super admin : liste, filtres, export journalisés.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-10 09:00');

    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->djerba = Agency::factory()->create(['code' => 'DJE', 'name' => 'Djerba']);
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);

    $this->nadia = Customer::factory()->create([
        'first_name' => 'Nadia', 'last_name' => 'Chebbi', 'phone' => '29 774 088', 'email' => 'n.chebbi@exemple.tn',
        'origin_agency_id' => $this->sfax->id,
    ]);
    $this->hannibal = Customer::factory()->create([
        'type' => 'company', 'company_name' => 'Hannibal Tours SARL', 'first_name' => null, 'last_name' => null,
        'phone' => '75 650 118', 'email' => 'contact@hannibal.exemple.tn', 'origin_agency_id' => $this->djerba->id,
    ]);
    $this->karim = Customer::factory()->create([
        'first_name' => 'Karim', 'last_name' => 'Trabelsi', 'phone' => '50 902 908', 'email' => null, 'origin_agency_id' => $this->djerba->id,
    ]);

    CustomerRecommendation::query()->create([
        'customer_id' => $this->karim->id, 'agency_id' => $this->djerba->id, 'level' => RecommendationLevel::Blacklist,
        'status' => RecommendationStatus::Effective, 'reason_code' => 'unpaid', 'author_id' => $this->superAdmin->id,
    ]);
    app(RecordConsent::class)->handle($this->hannibal, true, $this->superAdmin);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function addressBookEvents(string $event): int
{
    return Activity::query()->where('log_name', 'customer_access')->where('event', $event)->count();
}

// --- Scénario 13 -----------------------------------------------------------------

it('refuse le carnet à l\'admin du siège et à l\'agence : état « accès refusé », tentative journalisée, aucune coordonnée (scénario 13)', function (string $who, string $profile) {
    $user = $this->{$who};

    $this->actingAs($user)->get(CustomerResource::getUrl())
        ->assertOk()
        ->assertSee('Le carnet d&#039;adresses est réservé au super admin', false)
        ->assertSee('Connecté avec le profil « '.$profile.' »', false)
        ->assertSee('Rechercher un client')
        ->assertDontSee('Nadia Chebbi')
        ->assertDontSee('29 774 088')
        ->assertDontSee('contact@hannibal.exemple.tn')
        ->assertDontSee('Exporter en Excel');

    $refusal = Activity::query()->where('log_name', 'customer_access')->where('event', 'access_denied')->sole();

    expect($refusal->causer?->is($user))->toBeTrue()
        ->and($refusal->properties['ability'])->toBe('address_book')
        ->and(addressBookEvents('address_book_viewed'))->toBe(0);
})->with([
    'admin du siège' => ['admin', 'Admin du siège'],
    'agence' => ['agent', 'Utilisateur d&#039;agence'],
]);

it('refuse l\'export des clients à l\'admin et à l\'agence, même en appelant l\'action ou le domaine (scénario 13)', function (string $who) {
    $user = $this->{$who};
    $this->actingAs($user);

    Livewire::test(ListCustomers::class)
        ->assertActionHidden('export')
        ->assertCountTableRecords(0);

    expect(fn () => app(AddressBook::class)->export($user))->toThrow(AuthorizationException::class)
        ->and(fn () => app(AddressBook::class)->query($user))->toThrow(AuthorizationException::class)
        ->and(addressBookEvents('address_book_exported'))->toBe(0)
        ->and(Activity::query()->where('event', 'access_denied')->where('properties->ability', 'customer_file_export')->count())->toBe(1);
})->with(['admin', 'agent']);

it('n\'affiche le carnet dans le menu qu\'au super admin', function () {
    $this->actingAs($this->agent)->get(CustomerResource::getUrl())->assertDontSee('Carnet d’adresses</span>', false);
    $this->actingAs($this->superAdmin)->get(CustomerResource::getUrl())->assertSee('Carnet d’adresses');
});

// --- Super admin -----------------------------------------------------------------

it('montre au super admin la liste complète avec coordonnées, niveau et consentement, et journalise l\'ouverture', function () {
    $this->actingAs($this->superAdmin)->get(CustomerResource::getUrl())
        ->assertOk()
        ->assertSee('3 clients · réservé au super admin (K-03)')
        ->assertSee('Consultation journalisée.')
        ->assertSee('Hannibal Tours SARL')
        ->assertSee('75 650 118')
        ->assertSee('contact@hannibal.exemple.tn')
        ->assertSee('oui · 03/2027')
        ->assertSee('Liste noire')
        ->assertSee('Standard')
        ->assertSee('Exporter en Excel');

    $viewed = Activity::query()->where('log_name', 'customer_access')->where('event', 'address_book_viewed')->sole();

    expect($viewed->causer?->is($this->superAdmin))->toBeTrue()
        ->and($viewed->properties->all())->toBe([]);
});

it('filtre par recherche partielle, agence, type, recommandation et consentement', function () {
    $book = app(AddressBook::class);
    $names = fn (array $filters): array => $book->query($this->superAdmin, $filters)->get()->map->displayName()->all();

    expect($names(['search' => 'chebb']))->toBe(['Nadia Chebbi'])
        ->and($names(['search' => '774 08']))->toBe(['Nadia Chebbi'])
        ->and($names(['search' => 'HANNIBAL.exemple']))->toBe(['Hannibal Tours SARL'])
        ->and($names(['search' => '%']))->toBe([])
        ->and($names(['agency_id' => $this->djerba->id]))->toBe(['Hannibal Tours SARL', 'Karim Trabelsi'])
        ->and($names(['type' => 'company']))->toBe(['Hannibal Tours SARL'])
        ->and($names(['level' => 'blacklist']))->toBe(['Karim Trabelsi'])
        ->and($names(['level' => 'standard']))->toBe(['Hannibal Tours SARL', 'Nadia Chebbi'])
        ->and($names(['consent' => AddressBook::CONSENT_GRANTED]))->toBe(['Hannibal Tours SARL'])
        ->and($names(['consent' => AddressBook::CONSENT_NOT_GRANTED]))->toBe(['Karim Trabelsi', 'Nadia Chebbi']);

    $this->actingAs($this->superAdmin);

    Livewire::test(ListCustomers::class)
        ->assertCanSeeTableRecords([$this->nadia, $this->hannibal, $this->karim])
        ->searchTable('chebbi')
        ->assertCanSeeTableRecords([$this->nadia])
        ->assertCanNotSeeTableRecords([$this->hannibal, $this->karim])
        ->searchTable(null)
        ->filterTable('level', 'blacklist')
        ->assertCanSeeTableRecords([$this->karim])
        ->assertCanNotSeeTableRecords([$this->nadia, $this->hannibal]);
});

it('exporte le carnet filtré en Excel et journalise l\'export avec ses filtres, sans la valeur recherchée', function () {
    $this->karim->forceFill(['id_document_type' => 'cin', 'id_document_number' => '09123456', 'id_document_expires_at' => '2030-12-31'])->save();
    Driver::query()->create(['customer_id' => $this->karim->id, 'first_name' => 'Karim', 'last_name' => 'Trabelsi', 'license_number' => 'TN 778 990', 'license_expires_on' => '2029-06-30']);

    $file = app(AddressBook::class)->export($this->superAdmin, ['agency_id' => $this->djerba->id, 'search' => 'trabelsi']);

    $reader = new Reader;
    $reader->open($file['path']);
    $rows = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
    }

    $reader->close();
    unlink($file['path']);

    expect($file['count'])->toBe(1)
        ->and($file['name'])->toBe('carnet-adresses-2027-03-10-090000.xlsx')
        ->and($rows[0])->toBe([
            'Client', 'Type', 'Téléphone', 'E-mail', 'Adresse', 'Ville', 'Pays', 'Agence d\'origine',
            'Pièce d\'identité', 'N° de pièce', 'Pièce valide jusqu\'au', 'N° de permis', 'Permis valide jusqu\'au',
            'Locations', 'CA 12 mois HT (DT)', 'Recommandation', 'Messages commerciaux', 'Client depuis le',
        ])
        ->and(array_slice($rows[1], 0, 4))->toBe(['Karim Trabelsi', 'Particulier', '50 902 908', ''])
        ->and($rows[1][7])->toBe('Djerba')
        // Numéros complets, en clair dans le fichier du super admin (décision du 04/12/2026).
        ->and(array_slice($rows[1], 8, 5))->toBe(['CIN', '09123456', '31/12/2030', 'TN 778 990', '30/06/2029'])
        ->and($rows[1][15])->toBe('Liste noire')
        ->and($rows)->toHaveCount(2);

    $exported = Activity::query()->where('log_name', 'customer_access')->where('event', 'address_book_exported')->sole();

    expect($exported->causer?->is($this->superAdmin))->toBeTrue()
        ->and($exported->properties->all())->toBe(['count' => 1, 'filters' => ['agency_id' => $this->djerba->id, 'search' => true]])
        ->and($exported->properties->toJson())->not->toContain('trabelsi');
});

it('télécharge l\'export depuis le bouton « Exporter en Excel » après confirmation', function () {
    $this->actingAs($this->superAdmin);

    Livewire::test(ListCustomers::class)
        ->filterTable('type', 'company')
        ->assertActionVisible('export')
        ->callAction('export')
        ->assertFileDownloaded();

    expect(Activity::query()->where('event', 'address_book_exported')->sole()->properties['filters'])->toBe(['type' => 'company']);
});
