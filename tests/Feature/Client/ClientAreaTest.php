<?php

use App\Domain\CustomerPortal\CustomerPortal;
use App\Http\Middleware\Client\RejectBots;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use App\Support\Client\ClientRateLimits;
use App\Support\Client\HumanCheck;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

/*
 * Phase 11, lot L1 : socle de l'espace client (D109, D110, D111). Domaine propre
 * (client.aviator.test dans phpunit.xml), garde « customer », cookie de session distinct,
 * espace fermé par défaut, portée de propriété, limitations et contrôle anti-robots.
 */

uses(RefreshDatabase::class);

function openOnlineArea(): void
{
    $settings = app(OnlineSettings::class);
    $settings->enabled = true;
    $settings->save();
}

function clientUrl(string $path = '/'): string
{
    return 'http://'.config('aviator.client.domain').$path;
}

it('sert l\'espace client sur son propre domaine', function () {
    expect(parse_url(route('client.home'), PHP_URL_HOST))->toBe('client.aviator.test')
        ->and(parse_url(route('client.account'), PHP_URL_HOST))->toBe('client.aviator.test')
        ->and(parse_url(route('client.account'), PHP_URL_PATH))->toBe('/compte');
});

it('répond 404 sur toutes les pages tant que l\'espace est fermé, sans cookie de session', function () {
    expect(app(OnlineSettings::class)->enabled)->toBeFalse();

    foreach (['/', '/connexion', '/compte'] as $path) {
        $response = $this->get(clientUrl($path));

        $response->assertNotFound();
        expect(collect($response->headers->getCookies())->map->getName()->all())
            ->not->toContain(config('aviator.client.session_cookie'));
    }
});

it('affiche l\'accueil une fois ouvert, avec les en-têtes de sécurité et le cookie de session client', function () {
    openOnlineArea();
    $backOfficeCookie = config('session.cookie');

    $response = $this->get(clientUrl());

    $response->assertOk()
        ->assertSee('Votre voiture de location, réservée en 2 minutes')
        ->assertSee('Se connecter')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect((string) $response->headers->get('Content-Security-Policy'))->toContain("default-src 'self'");

    $cookies = collect($response->headers->getCookies())->map->getName()->all();
    expect($cookies)->toContain('aviator_client_session')
        ->not->toContain($backOfficeCookie)
        ->and($backOfficeCookie)->not->toBe('aviator_client_session');
});

it('garde la redirection vers le back-office sur le domaine du back-office', function () {
    openOnlineArea();

    $this->get('http://localhost/')->assertRedirect('/admin');
});

it('renvoie un visiteur de « Mon compte » vers la connexion client', function () {
    openOnlineArea();

    $this->get(clientUrl('/compte'))->assertRedirect(route('client.login'));
});

it('ne reconnaît pas un utilisateur du back-office dans l\'espace client', function () {
    openOnlineArea();

    $this->actingAs(userWithProfile(Role::SuperAdmin))
        ->get(clientUrl('/compte'))
        ->assertRedirect(route('client.login'));
});

it('ne reconnaît pas un client dans le back-office', function () {
    $account = CustomerAccount::factory()->create();

    $this->actingAs($account, CustomerPortal::GUARD)
        ->get((string) Filament::getPanel('admin')->getUrl())
        ->assertRedirect((string) Filament::getPanel('admin')->getLoginUrl());
});

it('ouvre « Mon compte » au client connecté, avec les onglets livrés', function () {
    openOnlineArea();
    $account = CustomerAccount::factory()->create(['name' => 'Amine Ben Salah']);

    $this->actingAs($account, CustomerPortal::GUARD)
        ->get(clientUrl('/compte'))
        ->assertOk()
        ->assertSee('Amine Ben Salah')
        ->assertSee('aria-label="Mon compte, Amine Ben Salah"', false)
        ->assertSeeInOrder(['Réserver', 'Compte'])
        ->assertDontSee('Se connecter');
});

it('déconnecte un compte fermé', function () {
    openOnlineArea();
    $account = CustomerAccount::factory()->closed()->create();

    $this->actingAs($account, CustomerPortal::GUARD)
        ->get(clientUrl('/compte'))
        ->assertRedirect(route('client.login'));

    $this->assertGuest(CustomerPortal::GUARD);
});

it('limite le nombre de pages demandées par adresse IP', function () {
    openOnlineArea();
    config(['aviator.client.rate_limits.pages' => 2]);

    $this->get(clientUrl())->assertOk();
    $this->get(clientUrl())->assertOk();
    $this->get(clientUrl())->assertTooManyRequests();
});

it('limite les connexions par adresse IP et par identifiant saisi', function () {
    $limiter = RateLimiter::limiter(ClientRateLimits::LOGIN);
    $first = $limiter(Request::create('/connexion', 'POST', ['login' => 'Client@Exemple.tn'], server: ['REMOTE_ADDR' => '10.0.0.1']));
    $second = $limiter(Request::create('/connexion', 'POST', ['login' => ' client@exemple.tn'], server: ['REMOTE_ADDR' => '10.0.0.2']));

    expect(collect($first)->map->maxAttempts->all())->toBe([10, 5])
        // Même identifiant depuis deux adresses : même compteur d'identifiant.
        ->and($first[1]->key)->toBe($second[1]->key)
        ->and($first[0]->key)->not->toBe($second[0]->key);
});

describe('contrôle anti-robots (D111)', function () {
    beforeEach(function () {
        openOnlineArea();
        Route::middleware(['client', RejectBots::class])
            ->domain((string) config('aviator.client.domain'))
            ->post('/essai-formulaire', fn () => response('reçu'));
    });

    it('accepte un formulaire rempli par une personne', function () {
        $token = app(HumanCheck::class)->token();
        $this->travel(5)->seconds();

        $this->post(clientUrl('/essai-formulaire'), [HumanCheck::TIMESTAMP => $token, HumanCheck::HONEYPOT => ''])
            ->assertOk()->assertSee('reçu');
    });

    it('refuse un formulaire sans heure d\'affichage, falsifié, trop rapide, trop ancien ou avec le champ piège', function (callable $payload) {
        $this->post(clientUrl('/essai-formulaire'), $payload())
            ->assertSessionHasErrors('form');
    })->with([
        'sans heure' => [fn (): array => []],
        'heure falsifiée' => [fn (): array => [HumanCheck::TIMESTAMP => base64_encode((string) now()->subMinute()->getTimestamp())]],
        'trop rapide' => [fn (): array => [HumanCheck::TIMESTAMP => app(HumanCheck::class)->token()]],
        'trop ancien' => [function (): array {
            $token = app(HumanCheck::class)->token();
            test()->travel(121)->minutes();

            return [HumanCheck::TIMESTAMP => $token];
        }],
        'champ piège rempli' => [function (): array {
            $token = app(HumanCheck::class)->token();
            test()->travel(5)->seconds();

            return [HumanCheck::TIMESTAMP => $token, HumanCheck::HONEYPOT => 'https://exemple.com'];
        }],
    ]);

    it('fournit le champ piège et l\'heure chiffrée au formulaire', function () {
        $html = Blade::render('<x-client.human-check />');

        expect($html)->toContain('name="'.HumanCheck::HONEYPOT.'"')
            ->toContain('name="'.HumanCheck::TIMESTAMP.'"')
            ->toContain('aria-hidden="true"');
    });
});

describe('portée de propriété (RG-19, D110)', function () {
    it('ne donne au client que sa propre fiche', function () {
        [$mine, $other] = Customer::factory()->count(2)->create();
        $account = CustomerAccount::factory()->linked($mine)->create();

        $this->actingAs($account, CustomerPortal::GUARD);

        expect(app(CustomerPortal::class)->owned(Customer::class, 'id')->pluck('id')->all())->toBe([$mine->id])
            ->and(app(CustomerPortal::class)->owned(Customer::class, 'id')->find($other->id))->toBeNull();
    });

    it('ne donne rien sans compte, à un compte non rattaché, fermé, ou à un utilisateur du back-office', function () {
        $customer = Customer::factory()->create();
        $portal = fn () => app(CustomerPortal::class)->owned(Customer::class, 'id')->count();

        expect($portal())->toBe(0);

        $this->actingAs(userWithProfile(Role::SuperAdmin));
        expect($portal())->toBe(0);

        $this->actingAs(CustomerAccount::factory()->create(), CustomerPortal::GUARD);
        expect($portal())->toBe(0);

        $this->actingAs(CustomerAccount::factory()->linked($customer)->closed()->create(), CustomerPortal::GUARD);
        expect($portal())->toBe(0);
    });
});
