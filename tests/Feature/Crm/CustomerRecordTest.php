<?php

use App\Domain\Crm\Actions\RecordConsent;
use App\Domain\Crm\Actions\UpdateCustomer;
use App\Domain\Crm\CustomerSearch;
use App\Domain\Crm\Exceptions\CrmException;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\CustomerConsent;
use App\Models\Driver;
use App\Models\User;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Fiche client (phase 7, lot L3, BO-Client-Fiche, K-01, K-05, K-07, K-13, D40, D60, D63,
 * D66, RG-14) : contenu selon le profil, modification journalisée, doublons,
 * consentement en ajout seul, client « à compléter ».
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-10 09:00');

    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->agentSfax = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);

    $this->customer = Customer::factory()->create([
        'first_name' => 'Nadia', 'last_name' => 'Chebbi', 'phone' => '98 765 432', 'email' => 'nadia@example.tn',
        'address' => '5 avenue Habib Bourguiba', 'city' => 'Sfax', 'birth_date' => '1990-04-12',
        'id_document_type' => 'cin', 'id_document_number' => '07123088', 'origin_agency_id' => $this->sfax->id,
        'acquisition_source' => 'bouche-à-oreille',
    ]);
    Driver::query()->create([
        'customer_id' => $this->customer->id, 'first_name' => 'Nadia', 'last_name' => 'Chebbi',
        'license_number' => 'B-11/2018-4421', 'license_expires_on' => '2028-11-30',
    ]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function openRecord(User $user): void
{
    app(CustomerSearch::class)->search($user, 'id_document', '07123088');
}

function recordPage(?Customer $customer = null): string
{
    return CustomerResource::getUrl('view', ['record' => $customer ?? test()->customer]);
}

// --- Affichage selon le profil ------------------------------------------------------

it('montre à l\'agence les informations du contrat, sans coordonnées ni numéros complets (K-04, RG-14)', function () {
    openRecord($this->agentSousse);

    $this->actingAs($this->agentSousse)->get(recordPage())
        ->assertOk()
        // L'état Livewire (wire:snapshot) fait partie de la page contrôlée : aucune coordonnée n'y figure.
        ->assertSee('wire:snapshot', false)
        ->assertSee('Nadia Chebbi')
        ->assertSee('NC')
        ->assertSee('client depuis le 10/03/2027')
        ->assertSee('agence d&#039;origine Sfax', false)
        ->assertSee('source : bouche-à-oreille')
        ->assertSee('vue agence · K-04')
        ->assertSee('CIN · se terminant par 088')
        ->assertSee('se terminant par 421 · valide jusqu&#039;au 30/11/2028', false)
        ->assertSee('visible pendant une location (Q4)')
        ->assertSee('réservés au super admin')
        ->assertSee('non consentis')
        ->assertDontSee('98 765 432')
        ->assertDontSee('nadia@example.tn')
        ->assertDontSee('Habib Bourguiba')
        ->assertDontSee('12/04/1990')
        ->assertDontSee('07123088')
        ->assertDontSee('B-11/2018-4421');
});

it('montre au super admin la fiche complète, numéros de pièce et de permis toujours masqués', function () {
    $this->actingAs($this->superAdmin)->get(recordPage())
        ->assertOk()
        ->assertSee('fiche complète · super admin')
        ->assertSee('98 765 432')
        ->assertSee('nadia@example.tn')
        ->assertSee('5 avenue Habib Bourguiba, Sfax')
        ->assertSee('12/04/1990')
        ->assertDontSee('07123088')
        ->assertDontSee('B-11/2018-4421');
});

it('journalise chaque ouverture de fiche avec son motif d\'accès, sans donnée du client', function () {
    openRecord($this->agentSousse);
    $this->actingAs($this->agentSousse)->get(recordPage())->assertOk();

    $viewed = Activity::query()->where('log_name', 'customer_access')->where('event', 'customer_record_viewed')->sole();

    expect($viewed->causer?->is($this->agentSousse))->toBeTrue()
        ->and($viewed->properties->all())->toBe(['customer_id' => $this->customer->id, 'via' => 'search_grant']);
});

it('refuse la fiche hors portée en 404, même pour la modification', function () {
    $this->actingAs($this->agentSousse)->get(recordPage())->assertNotFound();

    expect(fn () => app(UpdateCustomer::class)->handle($this->customer, ['first_name' => 'Autre'], $this->agentSousse))
        ->toThrow(CrmException::class);
    expect($this->customer->refresh()->first_name)->toBe('Nadia');
});

// --- Modification -----------------------------------------------------------------

it('modifie l\'identité depuis la fiche et l\'inscrit au journal d\'audit (avant, après)', function () {
    openRecord($this->agentSfax);
    $this->actingAs($this->agentSfax);

    Livewire::test(ViewCustomer::class, ['record' => $this->customer->getRouteKey()])
        ->callAction('edit', ['first_name' => 'Nadia', 'last_name' => 'Chebbi-Trabelsi', 'nationality' => 'tn', 'acquisition_source' => 'site'])
        ->assertHasNoFormErrors()
        ->assertNotified('Fiche modifiée et inscrite au journal.');

    $customer = $this->customer->refresh();
    $audit = Activity::query()->where('log_name', 'audit')->where('subject_type', $customer->getMorphClass())->where('event', 'updated')->latest('id')->first();

    expect($customer->last_name)->toBe('Chebbi-Trabelsi')
        ->and($customer->nationality)->toBe('TN')
        ->and($customer->acquisition_source)->toBe('site')
        ->and($customer->name_key)->toContain('trabelsi')
        ->and($audit?->causer?->is($this->agentSfax))->toBeTrue();
});

it('réserve la modification des coordonnées au super admin', function () {
    openRecord($this->agentSfax);

    expect(fn () => app(UpdateCustomer::class)->handle($this->customer, ['phone' => '22 000 111'], $this->agentSfax))
        ->toThrow(CrmException::class, 'coordonnées du client (réservées au super admin)');

    app(UpdateCustomer::class)->handle($this->customer, ['phone' => '22 000 111', 'email' => 'n.chebbi@example.tn'], $this->superAdmin);

    expect($this->customer->refresh()->phone_search)->toBe('+21622000111')
        ->and($this->customer->email)->toBe('n.chebbi@example.tn');
});

it('conserve le numéro de pièce quand le champ est laissé vide, et recalcule l\'empreinte quand il change', function () {
    $before = $this->customer->id_document_hash;

    app(UpdateCustomer::class)->handle($this->customer, ['id_document_number' => ''], $this->superAdmin);
    expect($this->customer->refresh()->id_document_hash)->toBe($before);

    app(UpdateCustomer::class)->handle($this->customer, ['id_document_number' => '0999 1234'], $this->superAdmin);

    expect($this->customer->refresh()->id_document_hash)->not->toBe($before)
        ->and(app(CustomerSearch::class)->search($this->agentSfax, 'id_document', '09991234'))->toHaveCount(1);
});

it('refuse à la modification une pièce ou un permis déjà connus sur une autre fiche (K-05)', function () {
    $other = Customer::factory()->create(['id_document_type' => 'cin', 'id_document_number' => '05550555', 'origin_agency_id' => $this->sfax->id]);
    Driver::query()->create(['customer_id' => $other->id, 'first_name' => 'Ali', 'last_name' => 'Ben Ali', 'license_number' => 'TN 777 888']);

    expect(fn () => app(UpdateCustomer::class)->handle($this->customer, ['id_document_number' => '0555-0555'], $this->superAdmin))
        ->toThrow(ValidationException::class);
    expect(fn () => app(UpdateCustomer::class)->handle($this->customer, ['license_number' => 'tn777888'], $this->superAdmin))
        ->toThrow(ValidationException::class);

    expect($this->customer->refresh()->drivers()->count())->toBe(1);
});

it('lève la mention « à compléter » quand la pièce ou le permis est saisi (D40, D63)', function () {
    $imported = Customer::factory()->create(['first_name' => 'Sami', 'last_name' => 'Gharbi', 'origin_agency_id' => $this->sfax->id]);
    $imported->forceFill(['needs_completion' => true])->save();

    $this->actingAs($this->superAdmin)->get(recordPage($imported))->assertSee('Fiche à compléter');

    app(UpdateCustomer::class)->handle($imported, ['license_number' => 'TN 1234 5678', 'license_expires_on' => '2030-01-31'], $this->superAdmin);

    $imported->refresh();
    expect($imported->needs_completion)->toBeFalse()
        ->and($imported->drivers()->sole()->license_expires_on?->format('Y-m-d'))->toBe('2030-01-31');
});

// --- Consentement (K-07, D66) -----------------------------------------------------

it('enregistre le consentement en ajout seul : la dernière entrée fait foi', function () {
    openRecord($this->agentSfax);
    $this->actingAs($this->agentSfax);

    Livewire::test(ViewCustomer::class, ['record' => $this->customer->getRouteKey()])
        ->callAction('consent')
        ->assertNotified('Consentement enregistré.');

    expect(RecordConsent::current($this->customer)?->granted)->toBeTrue();

    $this->get(recordPage())->assertSee('consentis le 10/03/2027 (au comptoir)');

    CarbonImmutable::setTestNow('2027-03-10 15:00');
    app(RecordConsent::class)->handle($this->customer, false, $this->agentSfax);

    expect(CustomerConsent::query()->count())->toBe(2)
        ->and(RecordConsent::current($this->customer)?->granted)->toBeFalse();

    $first = CustomerConsent::query()->orderBy('id')->first();
    expect(fn () => $first->update(['granted' => false]))->toThrow(LogicException::class)
        ->and(fn () => $first->delete())->toThrow(LogicException::class);
});

it('refuse un consentement identique à celui en vigueur', function () {
    app(RecordConsent::class)->handle($this->customer, true, $this->superAdmin);

    expect(fn () => app(RecordConsent::class)->handle($this->customer, true, $this->superAdmin))
        ->toThrow(CrmException::class, 'déjà consenti');
});

// --- Parrain (K-13) ------------------------------------------------------------------

it('laisse le super admin choisir le parrain dans le carnet, et le refuse aux autres profils', function () {
    $referrer = Customer::factory()->create(['first_name' => 'Amine', 'last_name' => 'Ben Salah', 'origin_agency_id' => $this->sfax->id]);
    $this->actingAs($this->superAdmin);

    Livewire::test(ViewCustomer::class, ['record' => $this->customer->getRouteKey()])
        ->callAction('edit', ['first_name' => 'Nadia', 'last_name' => 'Chebbi', 'referrer_customer_id' => $referrer->id])
        ->assertHasNoFormErrors();

    expect($this->customer->refresh()->referrer_customer_id)->toBe($referrer->id);
    $this->get(recordPage())->assertSee('Amine Ben Salah');

    openRecord($this->agentSfax);

    expect(fn () => app(UpdateCustomer::class)->handle($this->customer, ['referrer_customer_id' => null], $this->agentSfax))
        ->toThrow(CrmException::class, 'réservées au super admin');
    expect($this->customer->refresh()->referrer_customer_id)->toBe($referrer->id);
});
