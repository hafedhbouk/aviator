<?php

use App\Domain\CustomerPortal\Referral\Referrals;
use App\Enums\CustomerAccountStatus;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Settings\OnlineSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

/*
 * Phase 11, lot L18 : parrainage (L-22, K-13). Lien personnel sans donnée personnelle lisible ;
 * le compte créé par ce lien est inscrit comme parrainé (report sur la fiche à la première
 * réservation : tests/Feature/Client/OnlineBookingTest.php). Rien de visible côté client.
 * Aides accountsUrl(), registerByEmail() : tests/Feature/Client/CustomerAccountsTest.php.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();

    $settings = app(OnlineSettings::class);
    $settings->enabled = true;
    $settings->public_texts_published = true;
    $settings->save();

    $agency = Agency::factory()->create();
    $this->customer = Customer::factory()->create(['origin_agency_id' => $agency->id, 'first_name' => 'Amel', 'last_name' => 'Ben Salah']);
    $this->referrer = CustomerAccount::factory()->create([
        'name' => 'Amel Ben Salah', 'email' => 'amel@exemple.tn', 'customer_id' => $this->customer->id, 'email_verified_at' => now(),
    ]);
});

it('montre un lien personnel, stable et sans donnée personnelle, au client qui a une fiche', function () {
    $page = $this->actingAs($this->referrer, 'customer')->get(accountsUrl('/compte'))->assertOk()->assertSee('Recommander Aviator');

    $code = $this->referrer->refresh()->referral_code;
    expect($code)->toMatch('/^[a-z0-9]{12}$/');
    $page->assertSee(route('client.referral', ['code' => $code]), false);

    $this->get(accountsUrl('/compte'))->assertSee(route('client.referral', ['code' => $code]), false);
    expect($this->referrer->refresh()->referral_code)->toBe($code)
        ->and(route('client.referral', ['code' => $code]))->not->toContain('amel')->not->toContain((string) $this->referrer->id);
});

it('ne donne pas de lien à un compte sans fiche', function () {
    $account = CustomerAccount::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($account, 'customer')->get(accountsUrl('/compte'))->assertOk()->assertDontSee('Recommander Aviator');
    expect($account->refresh()->referral_code)->toBeNull();
});

it('inscrit comme parrainé le compte créé après le lien, et lui seul', function () {
    $code = app(Referrals::class)->codeFor($this->referrer);

    $this->get(accountsUrl('/parrainage/'.$code))->assertRedirect(route('client.register'));
    registerByEmail(['email' => 'nour@exemple.tn'])->assertRedirect(route('client.verification'));

    registerByEmail(['email' => 'sami@exemple.tn']);

    expect(CustomerAccount::query()->where('email', 'nour@exemple.tn')->value('referred_by_account_id'))->toBe($this->referrer->id)
        ->and(CustomerAccount::query()->where('email', 'sami@exemple.tn')->value('referred_by_account_id'))->toBeNull();
});

it('ignore un code inconnu ou le lien d\'un compte fermé, sans rien révéler', function () {
    $code = app(Referrals::class)->codeFor($this->referrer);
    $this->referrer->forceFill(['status' => CustomerAccountStatus::Closed])->save();

    $this->get(accountsUrl('/parrainage/'.$code))->assertRedirect(route('client.register'));
    $this->get(accountsUrl('/parrainage/inconnu123'))->assertRedirect(route('client.register'));
    registerByEmail(['email' => 'nour@exemple.tn']);

    expect(CustomerAccount::query()->where('email', 'nour@exemple.tn')->value('referred_by_account_id'))->toBeNull();
});
