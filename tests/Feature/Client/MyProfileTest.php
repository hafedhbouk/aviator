<?php

use App\Domain\CustomerPortal\Profile\MyDrivers;
use App\Enums\ContractStatus;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\CustomerConsent;
use App\Models\Driver;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Settings\OnlineSettings;
use App\Settings\ReservationSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
 * Phase 11, lot L4 : profil et préférences de l'espace client (L-03, K-07). Le 12/03/2027 ;
 * âge minimal 21 ans, permis de 2 ans au moins (réglages généraux du comptoir).
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-12 10:00');

    $online = app(OnlineSettings::class);
    $online->enabled = true;
    $online->save();
    $rules = app(ReservationSettings::class);
    $rules->min_driver_age = 21;
    $rules->min_license_years = 2;
    $rules->save();

    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse']);
    $this->customer = Customer::factory()->create([
        'origin_agency_id' => $this->sousse->id, 'first_name' => 'Amine', 'last_name' => 'Ben Salah',
        'phone' => '+21698412305', 'address' => '12 rue de Carthage', 'city' => 'Sousse', 'created_at' => '2024-05-02 10:00',
    ]);
    $this->account = CustomerAccount::factory()->create(['name' => 'Amine Ben Salah', 'customer_id' => $this->customer->id, 'email' => 'amine.bs@exemple.tn', 'email_verified_at' => now()]);
    // Le titulaire figure lui-même parmi les conducteurs de sa fiche (Q47).
    Driver::query()->create(['customer_id' => $this->customer->id, 'first_name' => 'Amine', 'last_name' => 'Ben Salah', 'license_number' => 'TN 111 222']);

    $this->other = Customer::factory()->create(['origin_agency_id' => $this->sousse->id]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function profileUrl(string $path = '/compte'): string
{
    return 'http://client.aviator.test'.$path;
}

/**
 * @return array<string, string>
 */
function profileDriver(array $overrides = []): array
{
    return $overrides + [
        'first_name' => 'Sarra', 'last_name' => 'Ben Salah', 'license_number' => '12/345678',
        'birth_date' => '1995-06-01', 'license_issued_on' => '2015-09-01', 'license_expires_on' => '2030-06-30', 'license_country' => 'tn',
    ];
}

function profileContract(Customer $customer, Driver $driver): Contract
{
    $vehicle = Vehicle::factory()->create(['agency_id' => test()->sousse->id, 'vehicle_category_id' => VehicleCategory::factory()->create()->id]);
    $contract = Contract::query()->withoutGlobalScopes()->create([
        'number' => 'CTR-2027-'.str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT), 'agency_id' => test()->sousse->id,
        'return_agency_id' => test()->sousse->id, 'vehicle_id' => $vehicle->id, 'vehicle_category_id' => $vehicle->vehicle_category_id,
        'customer_id' => $customer->id, 'starts_at' => '2027-01-10 09:00', 'ends_at' => '2027-01-13 09:00', 'departed_at' => '2027-01-10 09:00',
        'status' => ContractStatus::Closed, 'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL,
        'daily_rate_amount' => '100.000', 'rental_amount' => '300.000', 'options_amount' => '0.000', 'total_amount' => '300.000',
        'quote' => [], 'deposit_expected_amount' => '800.000',
    ]);
    $contract->drivers()->attach($driver->id, ['is_primary' => false, 'checks' => '{}']);

    return $contract;
}

it('montre le profil de la fiche : depuis, locations, coordonnées, sans le titulaire parmi les conducteurs', function () {
    $sarra = Driver::query()->create(['customer_id' => $this->customer->id] + profileDriver(['license_country' => 'TN']));
    profileContract($this->customer, $sarra);

    $this->actingAs($this->account, 'customer')->get(profileUrl())
        ->assertOk()
        ->assertSeeInOrder(['Amine Ben Salah', 'Client depuis 2024 · 1 location'])
        ->assertSee('amine.bs@exemple.tn · ✓ vérifié')
        ->assertSee('+21698412305')
        ->assertSee('12 rue de Carthage, Sousse')
        ->assertSee('Sarra Ben Salah')
        ->assertSee('Permis valable jusqu&#039;au 30/06/2030', false)
        ->assertSee('Offres et messages commerciaux')
        ->assertSee('aria-checked="false"', false);

    expect(app(MyDrivers::class)->cards($this->customer))->toHaveCount(1);
});

it('sans fiche rattachée : coordonnées du compte seulement, rien ne s\'enregistre', function () {
    $alone = CustomerAccount::factory()->create(['name' => 'Nouvelle Cliente', 'email_verified_at' => now()]);
    $this->actingAs($alone, 'customer');

    $this->get(profileUrl())->assertOk()
        ->assertSee('elle est créée à votre première réservation', false)
        ->assertDontSee('Conducteurs supplémentaires')
        ->assertDontSee('Offres et messages commerciaux');
    $this->get(profileUrl('/compte/coordonnees'))->assertNotFound();
    $this->get(profileUrl('/compte/conducteurs/nouveau'))->assertNotFound();
    $this->post(profileUrl('/compte/conducteurs'), profileDriver())->assertNotFound();
    $this->put(profileUrl('/compte/preferences'), ['marketing' => '1'])->assertRedirect(route('client.account'));

    expect(CustomerConsent::query()->count())->toBe(0)
        ->and(Driver::query()->where('first_name', 'Sarra')->exists())->toBeFalse();
});

it('enregistre téléphone, adresse et ville sur la fiche, numéro normalisé', function () {
    $this->actingAs($this->account, 'customer');

    $this->put(profileUrl('/compte/coordonnees'), ['phone' => '22 333 444', 'address' => '5 avenue Habib Bourguiba', 'city' => 'Monastir'])
        ->assertRedirect(route('client.account'));

    $customer = $this->customer->fresh();
    expect($customer->phone)->toBe('+21622333444')
        ->and($customer->phone_search)->toBe('+21622333444')
        ->and($customer->address)->toBe('5 avenue Habib Bourguiba')
        ->and($customer->city)->toBe('Monastir')
        ->and($this->other->fresh()->phone)->toBe($this->other->phone);

    $this->put(profileUrl('/compte/coordonnees'), ['phone' => 'abc', 'address' => '', 'city' => ''])->assertSessionHasErrors('phone');
    expect($this->customer->fresh()->phone)->toBe('+21622333444');
});

it('date le consentement commercial, retirable, en ajout seul (K-07)', function () {
    $this->actingAs($this->account, 'customer');

    $this->put(profileUrl('/compte/preferences'), ['marketing' => '0'])->assertRedirect(route('client.account'));
    expect(CustomerConsent::query()->count())->toBe(0);

    $this->put(profileUrl('/compte/preferences'), ['marketing' => '1']);
    CarbonImmutable::setTestNow('2027-03-20 08:00');
    $this->put(profileUrl('/compte/preferences'), ['marketing' => '0']);
    $this->put(profileUrl('/compte/preferences'), ['marketing' => '0']);

    $entries = CustomerConsent::query()->where('customer_id', $this->customer->id)->orderBy('id')->get();
    expect($entries)->toHaveCount(2)
        ->and($entries[0]->granted)->toBeTrue()
        ->and($entries[0]->source)->toBe('customer_portal')
        ->and($entries[0]->recorded_by)->toBeNull()
        ->and($entries[0]->recorded_at->toDateTimeString())->toBe('2027-03-12 10:00:00')
        ->and($entries[1]->granted)->toBeFalse()
        ->and($entries[1]->recorded_at->toDateTimeString())->toBe('2027-03-20 08:00:00');

    $this->get(profileUrl())->assertSee('retiré le', false)->assertSee('aria-checked="false"', false);
});

it('ajoute un conducteur contrôlé comme au comptoir', function () {
    $this->actingAs($this->account, 'customer');

    $this->post(profileUrl('/compte/conducteurs'), profileDriver())->assertRedirect(route('client.account'));

    $driver = Driver::query()->where('customer_id', $this->customer->id)->where('first_name', 'Sarra')->sole();
    expect($driver->license_number)->toBe('12/345678')
        ->and($driver->license_country)->toBe('TN')
        ->and($driver->created_by)->toBeNull()
        ->and($driver->ulid)->toHaveLength(26);

    $this->post(profileUrl('/compte/conducteurs'), profileDriver(['license_number' => '12 345 678']))->assertSessionHasErrors('license_number');
});

it('refuse un conducteur trop jeune, un permis trop récent ou expiré', function (array $overrides, string $field) {
    $this->actingAs($this->account, 'customer')
        ->post(profileUrl('/compte/conducteurs'), profileDriver($overrides))
        ->assertSessionHasErrors($field);

    expect(Driver::query()->where('first_name', 'Sarra')->exists())->toBeFalse();
})->with([
    'moins de 21 ans' => [['birth_date' => '2006-03-13'], 'birth_date'],
    'permis de moins de 2 ans' => [['license_issued_on' => '2025-03-13'], 'license_issued_on'],
    'permis expiré' => [['license_expires_on' => '2027-03-11'], 'license_expires_on'],
    'sans date d\'obtention' => [['license_issued_on' => ''], 'license_issued_on'],
]);

it('modifie et retire un conducteur, sans réafficher son permis', function () {
    $this->actingAs($this->account, 'customer');
    $this->post(profileUrl('/compte/conducteurs'), profileDriver());
    $driver = Driver::query()->where('first_name', 'Sarra')->sole();

    $this->get(profileUrl('/compte/conducteurs/'.$driver->ulid))->assertOk()
        ->assertSee('value="Sarra"', false)
        ->assertDontSee('12/345678');

    $this->put(profileUrl('/compte/conducteurs/'.$driver->ulid), profileDriver(['first_name' => 'Sarah', 'license_number' => '']))
        ->assertRedirect(route('client.account'));
    expect($driver->fresh()->first_name)->toBe('Sarah')
        ->and($driver->fresh()->license_number)->toBe('12/345678');

    $this->delete(profileUrl('/compte/conducteurs/'.$driver->ulid))->assertRedirect(route('client.account'));
    expect(Driver::query()->whereKey($driver->id)->exists())->toBeFalse();
});

it('ne touche ni au conducteur d\'un autre client, ni au titulaire, ni à un conducteur cité dans un contrat', function () {
    $foreign = Driver::query()->create(['customer_id' => $this->other->id] + profileDriver(['license_country' => 'TN']));
    $holder = Driver::query()->where('customer_id', $this->customer->id)->where('first_name', 'Amine')->sole();
    $used = Driver::query()->create(['customer_id' => $this->customer->id] + profileDriver(['first_name' => 'Karim', 'license_number' => 'TN 9 9', 'license_country' => 'TN']));
    profileContract($this->customer, $used);
    $this->actingAs($this->account, 'customer');

    foreach ([$foreign, $holder, $used] as $driver) {
        $this->get(profileUrl('/compte/conducteurs/'.$driver->ulid))->assertNotFound();
        $this->put(profileUrl('/compte/conducteurs/'.$driver->ulid), profileDriver(['first_name' => 'Pirate']))->assertNotFound();
        $this->delete(profileUrl('/compte/conducteurs/'.$driver->ulid))->assertNotFound();
        expect($driver->fresh()?->first_name)->not->toBe('Pirate');
    }

    $this->get(profileUrl('/compte/conducteurs/'.$foreign->id))->assertNotFound();
    $this->get(profileUrl())->assertSee('Karim Ben Salah')->assertSee("à modifier à l'agence", false);
});
