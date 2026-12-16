<?php

use App\Domain\Crm\AccountErasure;
use App\Domain\Crm\Exceptions\CrmException;
use App\Enums\ContractStatus;
use App\Enums\CustomerAccountStatus;
use App\Enums\CustomerDocumentStatus;
use App\Enums\CustomerDocumentType;
use App\Enums\ReservationStatus;
use App\Filament\Pages\AccountDeletionsPage;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\CustomerDocument;
use App\Models\CustomerMessage;
use App\Models\Driver;
use App\Models\Review;
use App\Models\VehicleCategory;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
 * Phase 11, lot L17 : données personnelles du client (L-05, D119). Export JSON ou PDF après
 * nouvelle saisie du mot de passe, limité au titulaire ; demande de suppression qui ferme le
 * compte ; effacement par le super admin, sans toucher aux contrats ni aux factures ; journal.
 * Aides rentalContract() et rentalReservation() : tests/Feature/Client/MyRentalsTest.php.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-12 10:00');
    Storage::fake(PrivateFiles::DISK);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $settings = app(OnlineSettings::class);
    $settings->enabled = true;
    $settings->save();

    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));

    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse']);
    $this->category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine']);

    $this->customer = Customer::factory()->create([
        'origin_agency_id' => $this->sousse->id, 'first_name' => 'Amel', 'last_name' => 'Ben Salah',
        'phone' => '+216 98 412 305', 'email' => 'amel@exemple.tn', 'address' => '4 rue de Marseille', 'city' => 'Sousse',
        'id_document_type' => 'cin', 'id_document_number' => '08412456',
    ]);
    $this->account = CustomerAccount::factory()->create([
        'name' => 'Amel Ben Salah', 'email' => 'amel@exemple.tn', 'customer_id' => $this->customer->id, 'email_verified_at' => now(),
    ]);

    $this->other = Customer::factory()->create(['origin_agency_id' => $this->sousse->id, 'first_name' => 'Karim', 'last_name' => 'Trabelsi']);
    CustomerAccount::factory()->create(['customer_id' => $this->other->id, 'email_verified_at' => now()]);
    rentalReservation($this->other, ReservationStatus::Confirmed, '2027-04-01 10:00', '2027-04-03 10:00');
});

afterEach(fn () => CarbonImmutable::setTestNow());

function dataUrl(string $path): string
{
    return rtrim(route('client.home'), '/').$path;
}

it('exporte les données du titulaire en JSON après le mot de passe, sans celles d\'un autre client', function () {
    $contract = rentalContract($this->customer, $this->sousse, ContractStatus::Closed, '2027-02-01 10:00', '2027-02-04 10:00');
    Driver::query()->create(['customer_id' => $this->customer->id, 'first_name' => 'Sami', 'last_name' => 'Ben Salah', 'license_number' => 'TN 111 222']);

    $this->actingAs($this->account, 'customer')->get(dataUrl('/compte/donnees'))->assertOk()->assertSee('Télécharger en PDF');

    $this->post(dataUrl('/compte/donnees'), ['password' => 'mauvais', 'format' => 'json'])->assertSessionHasErrors('password');

    $response = $this->post(dataUrl('/compte/donnees'), ['password' => 'password', 'format' => 'json'])
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json; charset=utf-8')
        ->assertHeader('Cache-Control', 'no-store, private');

    $data = json_decode((string) $response->getContent(), true);

    expect($data['compte']['email'])->toBe('amel@exemple.tn')
        ->and($data['fiche_client']['piece_numero'])->toBe('08412456')
        ->and($data['fiche_client']['telephone'])->toBe('+216 98 412 305')
        ->and($data['conducteurs'])->toHaveCount(1)
        ->and($data['contrats'][0]['numero'])->toBe($contract->number)
        ->and($data['reservations'])->toBe([])
        ->and((string) $response->getContent())->not->toContain('Trabelsi');

    expect(Activity::query()->where('event', 'customer_data_exported')->where('subject_id', $this->account->id)->value('properties')->toArray())
        ->toBe(['format' => 'json']);
});

it('exporte aussi en PDF', function () {
    $response = $this->actingAs($this->account, 'customer')
        ->post(dataUrl('/compte/donnees'), ['password' => 'password', 'format' => 'pdf'])
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expect((string) $response->getContent())->toStartWith('%PDF');
});

it('refuse la suppression en ligne avec une réservation à venir', function () {
    rentalReservation($this->customer, ReservationStatus::Confirmed, '2027-04-01 10:00', '2027-04-03 10:00');

    $this->actingAs($this->account, 'customer')->get(dataUrl('/compte/suppression'))
        ->assertOk()
        ->assertSee('Suppression impossible pour le moment')
        ->assertDontSee('Je demande la suppression de mon compte.');

    $this->post(dataUrl('/compte/suppression'), ['password' => 'password', 'confirm' => '1'])->assertSessionHasErrors('password');

    expect($this->account->refresh()->status)->toBe(CustomerAccountStatus::Active);
});

it('ferme le compte à la demande, après le mot de passe et la confirmation', function () {
    $this->actingAs($this->account, 'customer')->get(dataUrl('/compte/suppression'))->assertOk()->assertSee('Je demande la suppression de mon compte.');

    $this->post(dataUrl('/compte/suppression'), ['password' => 'password'])->assertSessionHasErrors('confirm');
    $this->post(dataUrl('/compte/suppression'), ['password' => 'mauvais', 'confirm' => '1'])->assertSessionHasErrors('password');
    expect($this->account->refresh()->status)->toBe(CustomerAccountStatus::Active);

    $this->post(dataUrl('/compte/suppression'), ['password' => 'password', 'confirm' => '1'])
        ->assertRedirect(route('client.account-closed'));

    $this->assertGuest('customer');
    $this->get(route('client.account-closed'))->assertOk()->assertSee('Votre compte est fermé')->assertSee('dans les 30 jours');
    $this->get(route('client.account-closed'))->assertRedirect(route('client.home'));

    $account = $this->account->refresh();
    expect($account->status)->toBe(CustomerAccountStatus::Closed)
        ->and($account->deletion_requested_at?->toDateTimeString())->toBe('2027-03-12 10:00:00')
        ->and($account->data_erased_at)->toBeNull();

    $this->post(dataUrl('/connexion'), ['login' => 'amel@exemple.tn', 'password' => 'password'])->assertSessionHasErrors();
    $this->assertGuest('customer');
    expect(Activity::query()->where('event', 'customer_deletion_requested')->where('subject_id', $account->id)->exists())->toBeTrue();
});

it('efface les données du compte et les coordonnées, en gardant l\'identité imprimée sur les contrats', function () {
    $contract = rentalContract($this->customer, $this->sousse, ContractStatus::Closed, '2027-02-01 10:00', '2027-02-04 10:00');
    $kept = Driver::query()->create(['customer_id' => $this->customer->id, 'first_name' => 'Sami', 'last_name' => 'Cité', 'license_number' => 'TN 111 222']);
    $contract->drivers()->attach($kept->id, ['is_primary' => false]);
    $dropped = Driver::query()->create(['customer_id' => $this->customer->id, 'first_name' => 'Nour', 'last_name' => 'Absente', 'license_number' => 'TN 333 444']);

    Storage::disk(PrivateFiles::DISK)->put('customer-documents/permis.jpg', 'image');
    CustomerDocument::query()->create([
        'customer_id' => $this->customer->id, 'customer_account_id' => $this->account->id, 'type' => CustomerDocumentType::License,
        'file_path' => 'customer-documents/permis.jpg', 'status' => CustomerDocumentStatus::Verified,
    ]);
    $this->actingAs($this->account, 'customer')->post(dataUrl('/compte/messages'), ['type' => 'question', 'location' => '', 'objet' => 'Siège bébé', 'message' => 'Texte privé du client']);
    $review = Review::query()->create([
        'contract_id' => $contract->id, 'customer_id' => $this->customer->id, 'customer_account_id' => $this->account->id,
        'agency_id' => $this->sousse->id, 'rating' => 4, 'comment' => 'Commentaire personnel',
    ]);
    $this->post(dataUrl('/compte/suppression'), ['password' => 'password', 'confirm' => '1']);

    expect(fn () => app(AccountErasure::class)->erase($this->account->refresh(), $this->admin))->toThrow(CrmException::class);

    $lastLog = (int) Activity::query()->max('id');
    app(AccountErasure::class)->erase($this->account->refresh(), $this->superAdmin);

    $account = $this->account->refresh();
    expect($account->name)->toBe('Compte supprimé')
        ->and($account->email)->toBeNull()
        ->and($account->status)->toBe(CustomerAccountStatus::Closed)
        ->and($account->data_erased_at)->not->toBeNull();

    $customer = $this->customer->refresh();
    expect($customer->getAttribute('phone'))->toBeNull()
        ->and($customer->getAttribute('email'))->toBeNull()
        ->and($customer->address)->toBeNull()
        ->and($customer->displayName())->toBe('Amel Ben Salah')
        ->and($customer->id_document_number)->toBe('08412456')
        ->and($customer->anonymized_at)->toBeNull();

    expect(Driver::query()->whereKey($kept->id)->exists())->toBeTrue()
        ->and(Driver::query()->whereKey($dropped->id)->exists())->toBeFalse()
        ->and(CustomerDocument::query()->withoutGlobalScopes()->where('customer_id', $this->customer->id)->exists())->toBeFalse()
        ->and(Storage::disk(PrivateFiles::DISK)->exists('customer-documents/permis.jpg'))->toBeFalse()
        ->and(CustomerMessage::query()->withoutGlobalScopes()->where('customer_id', $this->customer->id)->exists())->toBeFalse()
        ->and($review->refresh()->comment)->toBeNull()
        ->and($review->rating)->toBe(4)
        ->and($contract->refresh()->customer_id)->toBe($this->customer->id);

    $log = Activity::query()->where('event', 'customer_data_erased')->where('subject_id', $account->id)->firstOrFail();
    expect($log->causer_id)->toBe($this->superAdmin->id)
        ->and($log->properties['identity_kept'])->toBeTrue()
        ->and(json_encode(Activity::query()->where('id', '>', $lastLog)->get()->pluck('properties')))
        ->not->toContain('98 412 305')->not->toContain('4 rue de Marseille');

    expect(fn () => app(AccountErasure::class)->erase($account, $this->superAdmin))->toThrow(CrmException::class);
});

it('anonymise entièrement une fiche sans contrat ni facture', function () {
    $this->actingAs($this->account, 'customer')->post(dataUrl('/compte/suppression'), ['password' => 'password', 'confirm' => '1']);

    app(AccountErasure::class)->erase($this->account->refresh(), $this->superAdmin);

    $customer = $this->customer->refresh();
    expect($customer->anonymized_at)->not->toBeNull()
        ->and($customer->displayName())->toBe('Client anonymisé')
        ->and($customer->id_document_number)->toBeNull()
        ->and($customer->getAttribute('phone'))->toBeNull();
});

it('liste les demandes au super admin seulement, avec leur échéance', function () {
    $this->actingAs($this->account, 'customer')->post(dataUrl('/compte/suppression'), ['password' => 'password', 'confirm' => '1']);

    $this->actingAs($this->superAdmin, 'web');
    Livewire::test(AccountDeletionsPage::class)
        ->assertSee('Amel Ben Salah')
        ->assertSee('à traiter avant le 11/04/2027')
        ->assertSee('fiche anonymisée entièrement')
        ->callAction('erase', arguments: ['account' => $this->account->ulid])
        ->assertHasNoActionErrors()
        ->assertSee('Aucune demande');

    expect($this->account->refresh()->data_erased_at)->not->toBeNull();

    $this->actingAs($this->admin, 'web')->get(config('app.url').AccountDeletionsPage::getUrl(isAbsolute: false))->assertForbidden();
});
