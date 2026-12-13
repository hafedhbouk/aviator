<?php

use App\Domain\CustomerPortal\CustomerPortal;
use App\Enums\CustomerCodePurpose;
use App\Models\CustomerAccount;
use App\Models\CustomerAccountCode;
use App\Notifications\Client\AccountCodeNotification;
use App\Notifications\Client\ExistingAccountNotification;
use App\Settings\OnlineSettings;
use App\Support\Client\HumanCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

/*
 * Phase 11, lot L2 (L-01) : comptes de l'espace client. Inscription par e-mail ou
 * téléphone, code à 6 chiffres (15 min, une fois, 5 essais), connexion et verrouillage,
 * mot de passe oublié, changement de mot de passe. Aucune réponse ne révèle qu'un compte
 * existe (D112).
 */

uses(RefreshDatabase::class);

const STRONG_PASSWORD = 'Voyage-Djerba-2027';

beforeEach(function () {
    Notification::fake();

    $settings = app(OnlineSettings::class);
    $settings->enabled = true;
    $settings->public_texts_published = true;
    $settings->save();
});

function accountsUrl(string $path): string
{
    return 'http://'.config('aviator.client.domain').$path;
}

/**
 * Champs anti-robots d'un formulaire affiché il y a 10 secondes.
 *
 * @return array<string, string>
 */
function humanFields(): array
{
    test()->travel(-10)->seconds();
    $token = app(HumanCheck::class)->token();
    test()->travel(10)->seconds();

    return [HumanCheck::TIMESTAMP => $token, HumanCheck::HONEYPOT => ''];
}

/**
 * @param  array<string, mixed>  $overrides
 */
function registerByEmail(array $overrides = []): TestResponse
{
    return test()->post(accountsUrl('/inscription'), [
        'name' => 'Amine Ben Salah',
        'email' => 'amine.bs@exemple.tn',
        'password' => STRONG_PASSWORD,
        'terms' => '1',
        ...humanFields(),
        ...$overrides,
    ]);
}

function lastCodeFor(CustomerAccount $account, CustomerCodePurpose $purpose): string
{
    $code = null;
    Notification::assertSentTo($account, AccountCodeNotification::class, function (AccountCodeNotification $notification) use ($purpose, &$code): bool {
        if ($notification->purpose === $purpose) {
            $code = $notification->code;
        }

        return true;
    });

    return (string) $code;
}

function login(string $login, string $password): TestResponse
{
    return test()->post(accountsUrl('/connexion'), ['login' => $login, 'password' => $password, ...humanFields()]);
}

describe('inscription', function () {
    it('reste fermée tant que les conditions ne sont pas publiées (Q23)', function () {
        $settings = app(OnlineSettings::class);
        $settings->public_texts_published = false;
        $settings->save();

        $this->get(accountsUrl('/inscription'))->assertOk()->assertSee('Création de compte bientôt ouverte')->assertDontSee('name="password"', false);
        registerByEmail()->assertNotFound();
        expect(CustomerAccount::query()->count())->toBe(0);
    });

    it('crée un compte non vérifié et envoie un code à 6 chiffres, conservé haché', function () {
        registerByEmail(['email' => ' Amine.BS@Exemple.tn '])->assertRedirect(route('client.verification'));

        $account = CustomerAccount::query()->sole();
        $code = lastCodeFor($account, CustomerCodePurpose::EmailVerification);

        expect($account->email)->toBe('amine.bs@exemple.tn')
            ->and($account->email_verified_at)->toBeNull()
            ->and($account->terms_accepted_at)->not->toBeNull()
            ->and($code)->toMatch('/^\d{6}$/')
            ->and(CustomerAccountCode::query()->sole()->code_hash)->not->toContain($code)
            ->and(Hash::check(STRONG_PASSWORD, $account->password))->toBeTrue();
        $this->assertGuest(CustomerPortal::GUARD);
    });

    it('ne révèle pas qu\'une adresse est déjà inscrite : même suite, courriel au titulaire', function () {
        $existing = CustomerAccount::factory()->create(['email' => 'amine.bs@exemple.tn', 'password' => 'Ancien-mot-2026']);

        $response = registerByEmail();

        $response->assertRedirect(route('client.verification'))->assertSessionHasNoErrors();
        expect(CustomerAccount::query()->count())->toBe(1)
            ->and(Hash::check('Ancien-mot-2026', $existing->fresh()->password))->toBeTrue();
        Notification::assertSentTo($existing, ExistingAccountNotification::class);
        Notification::assertNotSentTo($existing, AccountCodeNotification::class);

        // Le code saisi ensuite échoue comme un code erroné.
        $this->post(accountsUrl('/verification'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest(CustomerPortal::GUARD);
    });

    it('renvoie un code à une adresse inscrite mais pas encore vérifiée, sans changer son mot de passe', function () {
        $pending = CustomerAccount::factory()->create(['email' => 'amine.bs@exemple.tn', 'email_verified_at' => null, 'password' => 'Premier-mot-2026']);

        registerByEmail()->assertRedirect(route('client.verification'));

        expect(lastCodeFor($pending, CustomerCodePurpose::EmailVerification))->toMatch('/^\d{6}$/')
            ->and(Hash::check('Premier-mot-2026', $pending->fresh()->password))->toBeTrue();
    });

    it('exige les conditions, un mot de passe de 10 caractères sans le nom, et refuse les robots', function () {
        registerByEmail(['terms' => null])->assertSessionHasErrors('terms');
        registerByEmail(['password' => 'Court-1'])->assertSessionHasErrors('password');
        registerByEmail(['password' => 'Amine-Salah-2027'])->assertSessionHasErrors('password');
        registerByEmail([HumanCheck::TIMESTAMP => ''])->assertSessionHasErrors('form');
        registerByEmail([HumanCheck::HONEYPOT => 'https://exemple.com'])->assertSessionHasErrors('form');

        expect(CustomerAccount::query()->count())->toBe(0);
    });

    it('inscrit par téléphone sans vérification possible (D113), numéro normalisé, et connecte le client', function () {
        $this->post(accountsUrl('/inscription'), [
            'mode' => 'telephone', 'name' => 'Sarra Ben Salah', 'phone' => '98 412 305',
            'password' => STRONG_PASSWORD, 'terms' => '1', ...humanFields(),
        ])->assertRedirect(route('client.link', ['etape' => 3]));

        $account = CustomerAccount::query()->sole();
        expect($account->phone)->toBe('+21698412305')->and($account->email)->toBeNull();
        $this->assertAuthenticatedAs($account, CustomerPortal::GUARD);
    });

    it('accepte un numéro déjà inscrit sans le dire, chaque compte gardant son mot de passe', function () {
        $first = CustomerAccount::factory()->create(['email' => null, 'email_verified_at' => null, 'phone' => '+21698412305', 'password' => 'Premier-mot-2026']);

        $this->post(accountsUrl('/inscription'), [
            'mode' => 'telephone', 'name' => 'Autre Personne', 'phone' => '+216 98 412 305',
            'password' => STRONG_PASSWORD, 'terms' => '1', ...humanFields(),
        ])->assertRedirect(route('client.link', ['etape' => 3]));
        $second = CustomerAccount::query()->latest('id')->first();
        $this->post(accountsUrl('/deconnexion'))->assertRedirect(route('client.home'));

        login('98412305', 'Premier-mot-2026')->assertRedirect(route('client.account'));
        $this->assertAuthenticatedAs($first, CustomerPortal::GUARD);
        $this->post(accountsUrl('/deconnexion'));

        login('0021698412305', STRONG_PASSWORD)->assertRedirect(route('client.account'));
        $this->assertAuthenticatedAs($second, CustomerPortal::GUARD);
    });

    it('refuse un numéro de téléphone invalide', function () {
        $this->post(accountsUrl('/inscription'), [
            'mode' => 'telephone', 'name' => 'Sarra Ben Salah', 'phone' => '12',
            'password' => STRONG_PASSWORD, 'terms' => '1', ...humanFields(),
        ])->assertSessionHasErrors('phone');
    });
});

describe('code de vérification', function () {
    beforeEach(function () {
        registerByEmail();
        $this->account = CustomerAccount::query()->sole();
        $this->code = lastCodeFor($this->account, CustomerCodePurpose::EmailVerification);
    });

    it('vérifie l\'adresse et connecte le client', function () {
        $this->post(accountsUrl('/verification'), ['code' => $this->code])->assertRedirect(route('client.link', ['etape' => 3]));

        expect($this->account->fresh()->email_verified_at)->not->toBeNull();
        $this->assertAuthenticatedAs($this->account, CustomerPortal::GUARD);
    });

    it('refuse un code erroné et compte l\'essai', function () {
        $wrong = $this->code === '000000' ? '111111' : '000000';

        $this->post(accountsUrl('/verification'), ['code' => $wrong])->assertSessionHasErrors('code');

        expect(CustomerAccountCode::query()->sole()->attempts)->toBe(1);
        $this->assertGuest(CustomerPortal::GUARD);
    });

    it('refuse le bon code après 5 essais erronés', function () {
        $wrong = $this->code === '000000' ? '111111' : '000000';
        foreach (range(1, 5) as $ignored) {
            $this->post(accountsUrl('/verification'), ['code' => $wrong]);
        }

        $this->post(accountsUrl('/verification'), ['code' => $this->code])->assertSessionHasErrors('code');
        expect($this->account->fresh()->email_verified_at)->toBeNull();
    });

    it('refuse un code expiré après 15 minutes', function () {
        $this->travel(16)->minutes();

        $this->post(accountsUrl('/verification'), ['code' => $this->code])->assertSessionHasErrors('code');
        expect($this->account->fresh()->email_verified_at)->toBeNull();
    });

    it('refuse un code déjà utilisé', function () {
        $this->post(accountsUrl('/verification'), ['code' => $this->code]);
        $this->post(accountsUrl('/deconnexion'));
        $this->account->forceFill(['email_verified_at' => null])->save();
        $this->withSession(['client.pending_email' => 'amine.bs@exemple.tn']);

        $this->post(accountsUrl('/verification'), ['code' => $this->code])->assertSessionHasErrors('code');
    });

    it('annule l\'ancien code quand un nouveau est envoyé', function () {
        $this->post(accountsUrl('/verification/renvoyer'))->assertRedirect(route('client.verification'));

        $codes = [];
        Notification::assertSentTo($this->account, AccountCodeNotification::class, function (AccountCodeNotification $n) use (&$codes): bool {
            $codes[] = $n->code;

            return true;
        });
        expect($codes)->toHaveCount(2)->and(CustomerAccountCode::query()->count())->toBe(1);

        if ($codes[0] !== $codes[1]) {
            $this->post(accountsUrl('/verification'), ['code' => $codes[0]])->assertSessionHasErrors('code');
        }
        $this->post(accountsUrl('/verification'), ['code' => $codes[1]])->assertRedirect(route('client.link', ['etape' => 3]));
    });
});

describe('connexion', function () {
    it('connecte un client vérifié, par e-mail sans tenir compte de la casse', function () {
        $account = CustomerAccount::factory()->create(['email' => 'amine.bs@exemple.tn', 'password' => STRONG_PASSWORD]);

        login('Amine.BS@exemple.tn', STRONG_PASSWORD)->assertRedirect(route('client.account'));

        $this->assertAuthenticatedAs($account, CustomerPortal::GUARD);
        expect($account->fresh()->last_login_at)->not->toBeNull();
    });

    it('donne le même message pour un mot de passe faux et pour une adresse inconnue', function () {
        CustomerAccount::factory()->create(['email' => 'amine.bs@exemple.tn', 'password' => STRONG_PASSWORD]);

        $wrongPassword = login('amine.bs@exemple.tn', 'Mauvais-mot-2026')->assertSessionHasErrors('form');
        $unknown = login('inconnu@exemple.tn', 'Mauvais-mot-2026')->assertSessionHasErrors('form');

        expect(session('errors')->first('form'))->toBe('Identifiant ou mot de passe incorrect.');
        $this->assertGuest(CustomerPortal::GUARD);
        expect($wrongPassword->headers->get('Location'))->toBe($unknown->headers->get('Location'));
    });

    it('verrouille un identifiant 15 minutes après 5 échecs, même avec le bon mot de passe', function () {
        $account = CustomerAccount::factory()->create(['email' => 'amine.bs@exemple.tn', 'password' => STRONG_PASSWORD]);

        foreach (range(1, 5) as $ignored) {
            login('amine.bs@exemple.tn', 'Mauvais-mot-2026');
        }

        login('amine.bs@exemple.tn', STRONG_PASSWORD)->assertSessionHasErrors(['form' => 'Trop de tentatives. Réessayez dans 15 minutes.']);
        $this->assertGuest(CustomerPortal::GUARD);
        expect(Activity::query()->where('log_name', 'security')->where('event', 'login_lockout')->exists())->toBeTrue()
            ->and(Activity::query()->where('log_name', 'security')->where('event', 'login_failed')->count())->toBe(5);

        $this->travel(16)->minutes();
        login('amine.bs@exemple.tn', STRONG_PASSWORD)->assertRedirect(route('client.account'));
        $this->assertAuthenticatedAs($account, CustomerPortal::GUARD);
    });

    it('refuse un compte fermé avec le message ordinaire', function () {
        CustomerAccount::factory()->closed()->create(['email' => 'amine.bs@exemple.tn', 'password' => STRONG_PASSWORD]);

        login('amine.bs@exemple.tn', STRONG_PASSWORD)->assertSessionHasErrors(['form' => 'Identifiant ou mot de passe incorrect.']);
        $this->assertGuest(CustomerPortal::GUARD);
    });

    it('envoie un nouveau code à une adresse pas encore vérifiée au lieu de connecter', function () {
        $account = CustomerAccount::factory()->create(['email' => 'amine.bs@exemple.tn', 'email_verified_at' => null, 'password' => STRONG_PASSWORD]);

        login('amine.bs@exemple.tn', STRONG_PASSWORD)->assertRedirect(route('client.verification'));

        $this->assertGuest(CustomerPortal::GUARD);
        $this->post(accountsUrl('/verification'), ['code' => lastCodeFor($account, CustomerCodePurpose::EmailVerification)])
            ->assertRedirect(route('client.link', ['etape' => 3]));
    });

    it('renvoie le client vers la page demandée avant la connexion', function () {
        CustomerAccount::factory()->create(['email' => 'amine.bs@exemple.tn', 'password' => STRONG_PASSWORD]);

        $this->get(accountsUrl('/compte/mot-de-passe'))->assertRedirect(route('client.login'));
        login('amine.bs@exemple.tn', STRONG_PASSWORD)->assertRedirect(route('client.account.password'));
    });

    it('déconnecte le client', function () {
        $account = CustomerAccount::factory()->create();

        $this->actingAs($account, CustomerPortal::GUARD)->post(accountsUrl('/deconnexion'))->assertRedirect(route('client.home'));
        $this->assertGuest(CustomerPortal::GUARD);
    });
});

describe('mot de passe oublié', function () {
    it('donne le même message que l\'adresse soit inscrite ou non', function () {
        $account = CustomerAccount::factory()->create(['email' => 'amine.bs@exemple.tn']);

        $known = $this->post(accountsUrl('/mot-de-passe-oublie'), ['email' => 'amine.bs@exemple.tn', ...humanFields()]);
        $knownStatus = session('status');
        $unknown = $this->post(accountsUrl('/mot-de-passe-oublie'), ['email' => 'inconnu@exemple.tn', ...humanFields()]);

        expect($known->headers->get('Location'))->toBe($unknown->headers->get('Location'))
            ->and(session('status'))->toBe($knownStatus);
        Notification::assertSentToTimes($account, AccountCodeNotification::class, 1);
    });

    it('change le mot de passe avec le code reçu et annule le jeton « rester connecté »', function () {
        $account = CustomerAccount::factory()->create(['email' => 'amine.bs@exemple.tn', 'password' => 'Ancien-mot-2026']);
        $token = $account->remember_token;
        $this->post(accountsUrl('/mot-de-passe-oublie'), ['email' => 'amine.bs@exemple.tn', ...humanFields()]);
        $code = lastCodeFor($account, CustomerCodePurpose::PasswordReset);

        $this->post(accountsUrl('/mot-de-passe-oublie/code'), [
            'code' => $code, 'password' => STRONG_PASSWORD, 'password_confirmation' => STRONG_PASSWORD,
        ])->assertRedirect(route('client.login'));

        $account->refresh();
        expect(Hash::check(STRONG_PASSWORD, $account->password))->toBeTrue()
            ->and($account->remember_token)->not->toBe($token);
        login('amine.bs@exemple.tn', 'Ancien-mot-2026')->assertSessionHasErrors('form');
    });

    it('refuse un code de vérification d\'adresse pour changer le mot de passe', function () {
        registerByEmail();
        $account = CustomerAccount::query()->sole();
        $code = lastCodeFor($account, CustomerCodePurpose::EmailVerification);
        $account->forceFill(['email_verified_at' => now()])->save();

        $this->withSession(['client.reset_email' => 'amine.bs@exemple.tn'])
            ->post(accountsUrl('/mot-de-passe-oublie/code'), [
                'code' => $code, 'password' => 'Nouveau-mot-2027', 'password_confirmation' => 'Nouveau-mot-2027',
            ])->assertSessionHasErrors('code');
        expect(Hash::check(STRONG_PASSWORD, $account->fresh()->password))->toBeTrue();
    });
});

describe('changement de mot de passe', function () {
    it('exige le mot de passe actuel', function () {
        $account = CustomerAccount::factory()->create(['password' => 'Ancien-mot-2026']);

        $this->actingAs($account, CustomerPortal::GUARD)
            ->put(accountsUrl('/compte/mot-de-passe'), [
                'current_password' => 'Mauvais-mot-2026', 'password' => STRONG_PASSWORD, 'password_confirmation' => STRONG_PASSWORD,
            ])->assertSessionHasErrors('current_password');
        expect(Hash::check('Ancien-mot-2026', $account->fresh()->password))->toBeTrue();
    });

    it('change le mot de passe du client connecté', function () {
        $account = CustomerAccount::factory()->create(['password' => 'Ancien-mot-2026']);

        $this->actingAs($account, CustomerPortal::GUARD)
            ->put(accountsUrl('/compte/mot-de-passe'), [
                'current_password' => 'Ancien-mot-2026', 'password' => STRONG_PASSWORD, 'password_confirmation' => STRONG_PASSWORD,
            ])->assertRedirect(route('client.account'));
        expect(Hash::check(STRONG_PASSWORD, $account->fresh()->password))->toBeTrue();
    });
});

it('garde le client connecté d\'une page à l\'autre juste après son inscription', function () {
    $this->post(accountsUrl('/inscription'), [
        'mode' => 'telephone', 'name' => 'Sarra Ben Salah', 'phone' => '98 412 305',
        'password' => STRONG_PASSWORD, 'terms' => '1', ...humanFields(),
    ]);

    $this->get(accountsUrl('/compte'))->assertOk()->assertSee('Sarra Ben Salah');
});
