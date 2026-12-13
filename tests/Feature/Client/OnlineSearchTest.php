<?php

use App\Domain\Availability\Period;
use App\Domain\CustomerPortal\Booking\Exceptions\CategoryUnavailable;
use App\Domain\CustomerPortal\Booking\OnlineBooking;
use App\Domain\Pricing\QuoteCalculator;
use App\Enums\ReservationStatus;
use App\Enums\VehicleStatus;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\Option;
use App\Models\Reservation;
use App\Models\Season;
use App\Models\TaxCode;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Settings\OnlineSettings;
use App\Settings\ReservationSettings;
use App\Support\Authorization\Role;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\FiscalReferenceSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

/*
 * Phase 11, lot L7 : recherche et devis de l'espace client (L-07, L-08, RG-18). Seules les
 * catégories disponibles ; prix égal au devis du comptoir ; retour au devis après connexion.
 * Aides partagées avec le lot L6 : tests/Feature/Client/PublicCatalogueTest.php.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    CarbonImmutable::setTestNow('2027-03-01 08:00');

    $settings = app(OnlineSettings::class);
    $settings->enabled = true;
    $settings->save();

    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse']);
    $this->djerba = Agency::factory()->create(['code' => 'DJE', 'name' => 'Djerba', 'city' => 'Djerba']);
    $year = catalogueSeason($this->admin, 'Année 2027', '2027-01-01', '2027-12-31');

    $this->citadine = catalogueCategory('CIT', 'Citadine', ['deposit_amount' => Money::of('800.000')]);
    catalogueGrid($this->admin, $this->citadine, $year, null, [[1, 6, '95,000'], [7, null, '85,000']]);
    $this->citadineCar = catalogueVehicle($this->citadine, $this->sousse);

    $this->berline = catalogueCategory('BER', 'Berline');
    catalogueGrid($this->admin, $this->berline, $year, null, [[1, null, '110,000']]);
    catalogueVehicle($this->berline, $this->sousse);
    catalogueVehicle($this->berline, $this->djerba);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * @param  array<string, string|list<string>>  $extra
 */
function searchUrl(string $path, array $extra = [], string $agency = 'SOU'): string
{
    return 'http://'.config('aviator.client.domain').$path.'?'.http_build_query(
        $extra + ['agence' => $agency, 'depart' => '2027-03-12T10:00', 'retour' => '2027-03-15T10:00'],
    );
}

function holdWithoutVehicle(VehicleCategory $category, Agency $agency, string $from, string $to, ReservationStatus $status = ReservationStatus::Confirmed): Reservation
{
    static $n = 0;
    $n++;

    return Reservation::query()->withoutGlobalScopes()->forceCreate([
        'number' => 'RES-TEST-'.$n, 'agency_id' => $agency->id, 'return_agency_id' => $agency->id,
        'customer_id' => Customer::factory()->create(['origin_agency_id' => $agency->id])->id,
        'vehicle_category_id' => $category->id, 'starts_at' => $from, 'ends_at' => $to,
        'status' => $status->value, 'quote' => '{}', 'estimated_total_amount' => '0',
    ]);
}

function onlineOption(string $code, string $name, string $unit, string $amount, bool $active = true): Option
{
    test()->seed(FiscalReferenceSeeder::class);

    return Option::query()->create([
        'code' => $code, 'name' => $name, 'pricing_unit' => $unit, 'amount' => Money::of($amount),
        'tax_code_id' => TaxCode::query()->where('code', $code === 'SEAT' ? 'CHILD_SEAT' : 'GPS')->value('id'),
        'is_active' => $active,
    ]);
}

// --- Recherche (C-Resultats) -------------------------------------------------------

it('affiche les catégories disponibles avec le total HT de la période, du moins cher au plus cher', function () {
    $response = $this->get(searchUrl('/vehicules'))->assertOk()
        ->assertSee('2 catégories disponibles')
        ->assertSee('Sousse → Sousse')
        ->assertSee('3 jours')
        ->assertSee('95,000 DT / jour')
        ->assertSee('285,000 DT')
        ->assertSee('caution 800,000 DT')
        ->assertSee('330,000 DT');

    expect(strpos($response->getContent(), 'Citadine'))->toBeLessThan(strpos($response->getContent(), 'Berline'));
});

it('n\'affiche que les catégories qui ont encore un véhicule libre, comme au comptoir', function () {
    // L'unique citadine de Sousse est prise par une réservation sans véhicule qui chevauche.
    holdWithoutVehicle($this->citadine, $this->sousse, '2027-03-14 09:00', '2027-03-20 09:00');

    $this->get(searchUrl('/vehicules'))->assertOk()
        ->assertSee('1 catégorie disponible')
        ->assertSee('Berline')
        ->assertDontSee('Citadine');

    // Une réservation en attente retient aussi la capacité (RG-21) ; une annulée, non.
    holdWithoutVehicle($this->berline, $this->sousse, '2027-03-12 08:00', '2027-03-13 09:00', ReservationStatus::Pending);
    $this->get(searchUrl('/vehicules'))->assertOk()->assertSee('Aucun véhicule disponible à ces dates à Sousse');

    Reservation::query()->withoutGlobalScopes()->update(['status' => ReservationStatus::Cancelled->value]);
    $this->get(searchUrl('/vehicules'))->assertOk()->assertSee('2 catégories disponibles');
});

it('écarte une catégorie dont le seul véhicule est en maintenance aux dates demandées', function () {
    Vehicle::query()->withoutGlobalScopes()->whereKey($this->citadineCar->id)->update(['status' => VehicleStatus::Maintenance->value]);

    $this->get(searchUrl('/vehicules'))->assertOk()->assertDontSee('Citadine')->assertSee('Berline');
});

it('propose une autre agence quand aucune catégorie n\'est disponible', function () {
    holdWithoutVehicle($this->citadine, $this->sousse, '2027-03-10 09:00', '2027-03-20 09:00');
    holdWithoutVehicle($this->berline, $this->sousse, '2027-03-10 09:00', '2027-03-20 09:00');

    $this->get(searchUrl('/vehicules'))->assertOk()
        ->assertSee('Aucun véhicule disponible à ces dates à Sousse')
        ->assertSee('Disponible aux mêmes dates')
        ->assertSee('agence=DJE', false)
        ->assertSee('Modifier la recherche');
});

it('affiche un prix journalier seulement s\'il est le même chaque jour', function () {
    $low = catalogueSeason($this->admin, 'Basse 2028', '2028-01-01', '2028-01-31');
    $high = catalogueSeason($this->admin, 'Haute 2028', '2028-02-01', '2028-02-28');
    catalogueGrid($this->admin, $this->berline, $low, null, [[1, null, '100,000']]);
    catalogueGrid($this->admin, $this->berline, $high, null, [[1, null, '150,000']]);

    $criteria = app(OnlineBooking::class)->criteria(['agence' => 'SOU', 'depart' => '2028-01-30T10:00', 'retour' => '2028-02-02T10:00']);
    $berline = collect(app(OnlineBooking::class)->available($criteria))->first(fn ($result) => $result->category->code === 'BER');

    // 30 et 31 janvier à 100, 1er février à 150.
    expect($berline->dailyAmount)->toBeNull()
        ->and($berline->totalExcludingTax->toDecimalString())->toBe('350.000');
});

// --- Contrôle de la recherche ------------------------------------------------------

it('renvoie à l\'accueil avec l\'erreur sous le champ et les dates saisies', function (array $query, string $field, string $message) {
    $url = 'http://'.config('aviator.client.domain').'/vehicules?'.http_build_query($query);

    $this->get($url)->assertRedirect()->assertSessionHasErrors([$field => $message]);

    if (isset($query['depart']) && is_string($query['depart']) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $query['depart']) === 1) {
        $this->get('http://'.config('aviator.client.domain').'/?agence=SOU')->assertSee('value="'.$query['depart'].'"', false);
    }
})->with([
    'agence inconnue' => [['agence' => 'XXX', 'depart' => '2027-03-12T10:00', 'retour' => '2027-03-15T10:00'], 'agence', 'Choisissez une agence de départ.'],
    'sans départ' => [['agence' => 'SOU', 'retour' => '2027-03-15T10:00'], 'depart', 'Indiquez la date et l\'heure de départ.'],
    'date mal formée' => [['agence' => 'SOU', 'depart' => '12/03/2027', 'retour' => '2027-03-15T10:00'], 'depart', 'Indiquez la date et l\'heure de départ.'],
    'date impossible' => [['agence' => 'SOU', 'depart' => '2027-02-30T10:00', 'retour' => '2027-03-15T10:00'], 'depart', 'Indiquez la date et l\'heure de départ.'],
    'retour avant départ' => [['agence' => 'SOU', 'depart' => '2027-03-15T10:00', 'retour' => '2027-03-12T10:00'], 'retour', 'Le retour doit être après le départ.'],
    'départ passé' => [['agence' => 'SOU', 'depart' => '2027-02-12T10:00', 'retour' => '2027-02-15T10:00'], 'depart', 'Le départ ne peut pas être dans le passé.'],
]);

it('applique la durée minimale et le préavis du comptoir', function () {
    $settings = app(ReservationSettings::class);
    $settings->min_rental_days = 4;
    $settings->min_notice_hours = 48;
    $settings->save();

    $this->get(searchUrl('/vehicules'))->assertRedirect()->assertSessionHasErrors(['retour' => 'Durée minimale de location : 4 jour(s).']);

    $this->get(searchUrl('/vehicules', ['depart' => '2027-03-02T09:00', 'retour' => '2027-03-08T09:00']))
        ->assertRedirect()->assertSessionHasErrors(['depart' => 'Préavis minimal : départ au moins 48 h après la réservation.']);
});

// --- Devis (C-Devis, RG-18) --------------------------------------------------------

it('donne le même prix que le devis du comptoir, options comprises', function () {
    $gps = onlineOption('GPS', 'GPS', 'per_day', '4.000');
    $seat = onlineOption('SEAT', 'Siège enfant', 'per_rental', '20.000');

    $online = app(OnlineBooking::class)->quote(
        app(OnlineBooking::class)->criteria(['agence' => 'SOU', 'depart' => '2027-03-12T10:00', 'retour' => '2027-03-15T10:00']),
        'cit',
        ['gps', 'SEAT', 'INCONNUE'],
    );
    $counter = app(QuoteCalculator::class)->quote(
        $this->citadine->id, $this->sousse->id,
        new Period(CarbonImmutable::parse('2027-03-12 10:00'), CarbonImmutable::parse('2027-03-15 10:00')),
        [$gps->id => 1, $seat->id => 1],
    );

    expect($online->totalExcludingTax->toDecimalString())->toBe($counter->totalExcludingTax->toDecimalString())
        ->and($online->totalExcludingTax->toDecimalString())->toBe('317.000')
        ->and($online->priceQuote->toArray())->toEqual(array_merge($counter->toArray(), ['computed_at' => $online->priceQuote->toArray()['computed_at']]))
        ->and($online->taxes?->netToPay->toDecimalString())->toBe($counter->taxes?->netToPay->toDecimalString())
        ->and($online->selectedOptionCodes())->toBe(['GPS', 'SEAT'])
        ->and($online->deposit?->toDecimalString())->toBe('800.000');
});

it('affiche le devis et le recalcule avec les options choisies', function () {
    onlineOption('GPS', 'GPS', 'per_day', '4.000');
    onlineOption('SEAT', 'Siège enfant', 'per_rental', '20.000');
    onlineOption('WIFI', 'Wi-Fi', 'per_day', '3.000', active: false);

    $this->get(searchUrl('/devis', ['categorie' => 'CIT']))->assertOk()
        ->assertSee('Citadine · 3 jours × 95,000 DT')
        ->assertSee('GPS')
        ->assertSee('4,000 DT HT / jour')
        ->assertSee('20,000 DT HT · forfait')
        ->assertDontSee('Wi-Fi')
        ->assertSee('Total location HT')
        ->assertSee('285,000 DT')
        ->assertSee('800,000 DT')
        ->assertSee('en ligne jusqu\'à 48 h avant le départ', false)
        ->assertSee('Rien à payer maintenant.')
        ->assertDontSee('Démonstration');

    $this->get(searchUrl('/devis', ['categorie' => 'CIT', 'options' => ['GPS']]))->assertOk()
        ->assertSee('297,000 DT');

    expect($this->get(searchUrl('/devis', ['categorie' => 'CIT', 'options' => ['GPS']]))->getContent())
        ->toMatch('/value="GPS" data-autosubmit\s+checked/')
        ->not->toMatch('/value="SEAT" data-autosubmit\s+checked/');
});

it('renvoie aux résultats quand la catégorie du devis n\'est pas ou plus disponible', function (string $code) {
    holdWithoutVehicle($this->citadine, $this->sousse, '2027-03-10 09:00', '2027-03-20 09:00');
    $this->citadine->refresh();
    VehicleCategory::factory()->create(['code' => 'OFF', 'name' => 'Inactive', 'is_active' => false]);

    $this->get(searchUrl('/devis', ['categorie' => $code]))
        ->assertRedirect(searchUrl('/vehicules'))
        ->assertSessionHas('status', 'Cette catégorie n\'est plus disponible à ces dates.');
})->with(['complète' => 'CIT', 'inconnue' => 'XYZ', 'inactive' => 'OFF']);

it('refuse un devis pour une catégorie d\'une autre agence', function () {
    $suv = catalogueCategory('SUV', 'SUV');
    catalogueGrid($this->admin, $suv, Season::query()->firstOrFail(), null, [[1, null, '160,000']]);
    catalogueVehicle($suv, $this->djerba);

    expect(fn () => app(OnlineBooking::class)->quote(
        app(OnlineBooking::class)->criteria(['agence' => 'SOU', 'depart' => '2027-03-12T10:00', 'retour' => '2027-03-15T10:00']), 'SUV', [],
    ))->toThrow(CategoryUnavailable::class);
});

it('ne retient rien : la recherche et le devis ne créent aucune réservation', function () {
    $this->get(searchUrl('/vehicules'))->assertOk();
    $this->get(searchUrl('/devis', ['categorie' => 'CIT']))->assertOk();

    expect(Reservation::query()->withoutGlobalScopes()->count())->toBe(0);
});

// --- Réserver : connexion puis retour au devis -------------------------------------

it('envoie le visiteur à la connexion et le ramène au même devis', function () {
    $quote = searchUrl('/devis/reserver', ['categorie' => 'CIT', 'options' => ['GPS']]);

    $this->get(searchUrl('/devis', ['categorie' => 'CIT']))->assertOk()
        ->assertSee('Connectez-vous ou créez votre compte pour réserver.')
        ->assertSee(e(route('client.quote.reserve', ['agence' => 'SOU', 'depart' => '2027-03-12T10:00', 'retour' => '2027-03-15T10:00', 'categorie' => 'CIT', 'options' => []])), false);

    $this->get($quote)->assertRedirect(route('client.login'));
    parse_str((string) parse_url((string) session('url.intended'), PHP_URL_QUERY), $intended);
    expect(parse_url((string) session('url.intended'), PHP_URL_PATH))->toBe('/devis/reserver')
        ->and($intended)->toEqual(['agence' => 'SOU', 'depart' => '2027-03-12T10:00', 'retour' => '2027-03-15T10:00', 'categorie' => 'CIT', 'options' => ['GPS']]);
    $quote = (string) session('url.intended');

    $account = CustomerAccount::factory()->create(['email' => 'amel@example.tn', 'password' => 'Un-mot-de-passe-solide', 'email_verified_at' => now()]);

    login('amel@example.tn', 'Un-mot-de-passe-solide')->assertRedirect($quote);

    $target = (string) $this->actingAs($account, 'customer')->get($quote)->assertRedirect()->headers->get('Location');
    parse_str((string) parse_url($target, PHP_URL_QUERY), $kept);
    expect(parse_url($target, PHP_URL_PATH))->toBe('/devis')->and($kept)->toEqual($intended);
});

it('montre au client connecté le devis à son nom', function () {
    $account = CustomerAccount::factory()->create(['name' => 'Amel Trabelsi']);

    $this->actingAs($account, 'customer')->get(searchUrl('/devis', ['categorie' => 'CIT']))->assertOk()
        ->assertSee('Réservation au nom de Amel Trabelsi');
});

it('lève une erreur de validation propre au domaine, sans réponse HTTP', function () {
    expect(fn () => app(OnlineBooking::class)->criteria([]))->toThrow(ValidationException::class);
});
