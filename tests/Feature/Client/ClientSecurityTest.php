<?php

use App\Domain\CustomerPortal\CustomerPortal;
use App\Enums\ContractStatus;
use App\Enums\CustomerCodePurpose;
use App\Enums\CustomerDocumentStatus;
use App\Enums\CustomerDocumentType;
use App\Enums\CustomerMessageStatus;
use App\Enums\CustomerMessageType;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Http\Middleware\Client\AuthenticateCustomer;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\CustomerDocument;
use App\Models\CustomerInteraction;
use App\Models\CustomerMessage;
use App\Models\CustomerRequest;
use App\Models\Driver;
use App\Models\PaymentMethod;
use App\Models\Reservation;
use App\Models\Review;
use App\Models\VehicleCategory;
use App\Notifications\Client\AccountCodeNotification;
use App\Notifications\Client\ExistingAccountNotification;
use App\Settings\OnlineSettings;
use App\Support\Files\PrivateFiles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/*
 * Phase 11, lot L19 : revue de sécurité de l'espace client exposé sur Internet
 * (docs/securite/revue_phase_11.md). Chaque défaut corrigé ici a d'abord été reproduit.
 * Fonctions d'aide partagées : CustomerAccountsTest, MyRentalsTest, MyBillingTest.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    Storage::fake(PrivateFiles::DISK);

    $settings = app(OnlineSettings::class);
    $settings->enabled = true;
    $settings->public_texts_published = true;
    $settings->save();
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** Nouveau navigateur : ni session, ni client connecté gardé en mémoire. */
function otherBrowser(): void
{
    test()->flushSession();
    Auth::forgetGuards();
}

/** Routes de l'espace client. @return list<RoutingRoute> */
function clientRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => str_starts_with((string) $route->getName(), 'client.'))
        ->values()->all();
}

describe('comptes', function () {
    it('ne laisse pas un tiers choisir d\'avance le mot de passe d\'une adresse qui n\'est pas la sienne', function () {
        // Un tiers inscrit l'adresse du client, avec son propre mot de passe.
        registerByEmail(['name' => 'Tiers Malveillant', 'password' => 'Mot-choisi-ailleurs-27'])->assertSessionHasNoErrors();
        expect(CustomerAccount::query()->sole()->name)->toBe('Tiers Malveillant');
        otherBrowser();

        // Le titulaire s'inscrit ensuite et confirme avec le code reçu.
        registerByEmail()->assertRedirect(route('client.verification'));
        $account = CustomerAccount::query()->sole();
        $this->post(accountsUrl('/verification'), ['code' => lastCodeFor($account, CustomerCodePurpose::EmailVerification)])
            ->assertRedirect(route('client.link', ['etape' => 3]));

        $account->refresh();
        expect(Hash::check('Mot-choisi-ailleurs-27', $account->password))->toBeFalse()
            ->and(Hash::check(STRONG_PASSWORD, $account->password))->toBeTrue()
            ->and($account->name)->toBe('Amine Ben Salah');

        otherBrowser();
        login('amine.bs@exemple.tn', 'Mot-choisi-ailleurs-27')->assertSessionHasErrors('form');
    });

    it('ferme les sessions ouvertes ailleurs quand le mot de passe est réinitialisé', function () {
        $account = CustomerAccount::factory()->create(['email' => 'amine.bs@exemple.tn', 'password' => 'Ancien-mot-2026']);
        login('amine.bs@exemple.tn', 'Ancien-mot-2026');
        $this->get(accountsUrl('/compte'))->assertOk();
        $elsewhere = session()->all();

        otherBrowser();
        $this->post(accountsUrl('/mot-de-passe-oublie'), ['email' => 'amine.bs@exemple.tn', ...humanFields()]);
        $this->post(accountsUrl('/mot-de-passe-oublie/code'), [
            'code' => lastCodeFor($account, CustomerCodePurpose::PasswordReset),
            'password' => STRONG_PASSWORD, 'password_confirmation' => STRONG_PASSWORD,
        ])->assertRedirect(route('client.login'));

        otherBrowser();
        $this->withSession($elsewhere)->get(accountsUrl('/compte'))->assertRedirect(route('client.login'));
    });

    it('garde ouverte la session qui change son mot de passe, et ferme les autres', function () {
        CustomerAccount::factory()->create(['email' => 'amine.bs@exemple.tn', 'password' => 'Ancien-mot-2026']);
        login('amine.bs@exemple.tn', 'Ancien-mot-2026');
        $this->get(accountsUrl('/compte'))->assertOk();
        $elsewhere = session()->all();

        otherBrowser();
        login('amine.bs@exemple.tn', 'Ancien-mot-2026');
        $this->put(accountsUrl('/compte/mot-de-passe'), [
            'current_password' => 'Ancien-mot-2026', 'password' => STRONG_PASSWORD, 'password_confirmation' => STRONG_PASSWORD,
        ])->assertRedirect(route('client.account'));
        Auth::forgetGuards();
        $this->get(accountsUrl('/compte'))->assertOk();

        otherBrowser();
        $this->withSession($elsewhere)->get(accountsUrl('/compte'))->assertRedirect(route('client.login'));
    });

    it('limite par heure les codes envoyés à une même adresse, quelle que soit l\'adresse IP', function () {
        $account = CustomerAccount::factory()->create(['email' => 'amine.bs@exemple.tn']);

        foreach (range(1, 8) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
                ->post(accountsUrl('/mot-de-passe-oublie'), ['email' => 'amine.bs@exemple.tn', ...humanFields()])
                ->assertRedirect(route('client.password.reset'));
        }
        Notification::assertSentToTimes($account, AccountCodeNotification::class, 5);

        $this->travel(61)->minutes();
        $this->post(accountsUrl('/mot-de-passe-oublie'), ['email' => 'amine.bs@exemple.tn', ...humanFields()]);
        Notification::assertSentToTimes($account, AccountCodeNotification::class, 6);
    });

    it('envoie le courriel après la réponse : sa durée ne dit pas si l\'adresse est inscrite', function () {
        $account = CustomerAccount::factory()->create(['email' => 'amine.bs@exemple.tn']);
        $sentBeforeResponse = null;
        Event::listen(RequestHandled::class, function () use ($account, &$sentBeforeResponse): void {
            $sentBeforeResponse = Notification::sent($account, AccountCodeNotification::class)->count();
        });

        $this->post(accountsUrl('/mot-de-passe-oublie'), ['email' => 'amine.bs@exemple.tn', ...humanFields()]);

        expect($sentBeforeResponse)->toBe(0);
        Notification::assertSentToTimes($account, AccountCodeNotification::class, 1);
    });

    it('limite par heure les courriels « vous avez déjà un compte »', function () {
        $account = CustomerAccount::factory()->create(['email' => 'amine.bs@exemple.tn']);

        foreach (range(1, 8) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.1.{$i}"]);
            registerByEmail()->assertRedirect(route('client.verification'));
        }

        Notification::assertSentToTimes($account, ExistingAccountNotification::class, 5);
    });
});

describe('réponses', function () {
    it('interdit à tout cache de garder une page du client connecté', function () {
        $account = CustomerAccount::factory()->create();

        $response = $this->actingAs($account, CustomerPortal::GUARD)->get(accountsUrl('/compte'))->assertOk();

        expect((string) $response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
    });

    it('n\'autorise aucun script en ligne dans l\'espace client', function () {
        $csp = (string) $this->get(accountsUrl('/'))->assertOk()->headers->get('Content-Security-Policy');
        preg_match('/script-src ([^;]*)/', $csp, $scripts);

        expect(trim($scripts[1]))->toBe("'self'");
    });

    it('ne sert pas le back-office sur le domaine de l\'espace client', function () {
        $this->get(accountsUrl('/admin/login'))->assertNotFound();
        $this->get(accountsUrl('/admin'))->assertNotFound();
        $livewire = collect(Route::getRoutes()->getRoutes())->first(fn (RoutingRoute $route): bool => str_ends_with($route->uri(), '/update') && str_starts_with($route->uri(), 'livewire'));
        $this->post(accountsUrl('/'.$livewire->uri()))->assertNotFound();
        $this->get('http://localhost/admin/login')->assertOk();
    });

    it('garde le back-office joignable si le domaine client est par erreur le sien', function () {
        // Sans cette garde, personne ne pourrait plus ouvrir le back-office (revue de branche, L20).
        config(['aviator.client.domain' => 'localhost', 'app.url' => 'http://localhost']);

        $this->get('http://localhost/admin/login')->assertOk();
    });

    it('supporte un tableau à la place de chaque paramètre attendu, sans erreur 500', function () {
        $names = ['agence', 'depart', 'retour', 'categorie', 'options', 'mode', 'etape', 'onglet', 'fil', 'type', 'location',
            'name', 'email', 'phone', 'password', 'password_confirmation', 'current_password', 'terms', 'login', 'code', 'website', '_form_started',
            'active', 'endpoint', 'marketing', 'format', 'confirm', 'address', 'city', 'license_number', 'subject', 'body', 'rating', 'comment'];
        $arrays = array_fill_keys($names, [['x']]);
        config(['aviator.client.rate_limits' => array_fill_keys(['pages', 'login_per_ip', 'register_per_hour', 'forms', 'contact_per_hour'], 10000)]);
        $account = CustomerAccount::factory()->linked(Customer::factory()->create())->create();
        $failures = [];

        foreach ([false, true] as $connected) {
            foreach (clientRoutes() as $route) {
                if ($route->getName() === 'client.logout') {
                    continue;
                }
                $method = $route->methods()[0];
                $uri = accountsUrl('/'.ltrim((string) preg_replace('/\{[^}]+\}/', '1', preg_replace('/\{slot\}/', 'permis', $route->uri())), '/'));

                foreach ([$arrays, [...$arrays, ...humanFields()]] as $payload) {
                    otherBrowser();
                    if ($connected) {
                        $this->actingAs($account, CustomerPortal::GUARD);
                    }
                    $this->withSession(['client.pending_email' => 'a@exemple.tn', 'client.reset_email' => 'a@exemple.tn']);
                    $status = ($method === 'GET' ? $this->get($uri.'?'.http_build_query($payload)) : $this->call($method, $uri, $payload))
                        ->baseResponse->getStatusCode();

                    if ($status >= 500) {
                        $failures[] = "{$method} {$route->uri()} : {$status}";
                    }
                }
            }
        }

        expect(array_values(array_unique($failures)))->toBe([]);
    });
});

/*
 * Parcours des routes en client d'un autre : chaque route dont l'adresse désigne un
 * enregistrement. Une route ajoutée sans être nommée ici fait échouer le test.
 */
describe('client d\'un autre (RG-19)', function () {
    beforeEach(function () {
        CarbonImmutable::setTestNow('2027-03-12 10:00');
        $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse']);
        $this->category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine']);
        $this->cheque = PaymentMethod::query()->firstOrCreate(['code' => 'cheque'], ['name' => 'Chèque', 'requires_reference' => false, 'is_active' => true]);

        $this->owner = Customer::factory()->create(['origin_agency_id' => $this->sousse->id]);
        $this->ownerAccount = CustomerAccount::factory()->linked($this->owner)->create();
        $this->intruder = CustomerAccount::factory()->linked(Customer::factory()->create(['origin_agency_id' => $this->sousse->id]))->create();
        $this->unlinked = CustomerAccount::factory()->create();

        $active = rentalContract($this->owner, $this->sousse, ContractStatus::Active, '2027-03-10 09:00', '2027-03-15 18:00');
        $closed = rentalContract($this->owner, $this->sousse, ContractStatus::Closed, '2027-03-01 09:00', '2027-03-05 09:00');
        signedDeparture($active);
        $deposit = billingDeposit($active);
        $movement = billingRetention($deposit, '50.000', 'Rayure', 'justificatif.pdf');
        $reservation = rentalReservation($this->owner, ReservationStatus::Pending, '2027-04-01 10:00', '2027-04-04 10:00');
        $invoice = billingInvoice($this->owner, $closed, 'AVI-000124', InvoiceStatus::Issued, PaymentStatus::Unpaid);
        $driver = Driver::query()->create(['customer_id' => $this->owner->id, 'first_name' => 'Sarra', 'last_name' => 'Ben Salah', 'license_number' => 'TN 111 222']);

        Storage::disk(PrivateFiles::DISK)->put('customer-documents/x.pdf', "%PDF-1.4\n% permis\n");
        $document = CustomerDocument::query()->create([
            'customer_id' => $this->owner->id, 'customer_account_id' => $this->ownerAccount->id, 'type' => CustomerDocumentType::License,
            'file_path' => 'customer-documents/x.pdf', 'status' => CustomerDocumentStatus::Verified,
        ]);
        $interaction = CustomerInteraction::query()->create([
            'customer_id' => $this->owner->id, 'agency_id' => $this->sousse->id, 'type' => CustomerMessageType::Question->interactionType(),
            'subject' => 'Question', 'body' => 'Bonjour', 'occurred_at' => now(),
        ]);
        $thread = CustomerMessage::query()->create([
            'customer_id' => $this->owner->id, 'customer_account_id' => $this->ownerAccount->id, 'agency_id' => $this->sousse->id,
            'type' => CustomerMessageType::Question, 'subject' => 'Question', 'status' => CustomerMessageStatus::Sent, 'interaction_id' => $interaction->id,
        ]);
        $this->thread = $thread;

        $this->records = [
            'client.account.drivers.edit' => ['driver' => $driver->ulid],
            'client.account.drivers.update' => ['driver' => $driver->ulid],
            'client.account.drivers.destroy' => ['driver' => $driver->ulid],
            'client.account.documents.file' => ['document' => $document->ulid],
            'client.rentals.contract' => ['rental' => $active->ulid],
            'client.rentals.inspection' => ['rental' => $active->ulid],
            'client.reservations.change' => ['reservation' => $reservation->ulid],
            'client.reservations.change.store' => ['reservation' => $reservation->ulid],
            'client.reservations.cancel' => ['reservation' => $reservation->ulid],
            'client.reservations.cancel.store' => ['reservation' => $reservation->ulid],
            'client.rentals.extension' => ['rental' => $active->ulid],
            'client.rentals.extension.store' => ['rental' => $active->ulid],
            'client.messages.reply' => ['thread' => $thread->ulid],
            'client.rentals.review' => ['rental' => $closed->ulid],
            'client.rentals.review.store' => ['rental' => $closed->ulid],
            'client.invoices.pdf' => ['invoice' => $invoice->ulid],
            'client.invoices.deposit-receipt' => ['rental' => $active->ulid],
            'client.invoices.retention-file' => ['rental' => $active->ulid, 'movement' => $movement->id],
        ];
    });

    it('nomme chaque route de l\'espace client qui désigne un enregistrement', function () {
        $routes = collect(clientRoutes())
            ->filter(fn (RoutingRoute $route): bool => str_contains($route->uri(), '{') && in_array(AuthenticateCustomer::class, $route->gatherMiddleware(), true))
            ->map(fn (RoutingRoute $route): string => (string) $route->getName())
            // Emplacement de pièce (permis, identite) : aucun enregistrement désigné.
            ->reject(fn (string $name): bool => str_starts_with($name, 'client.account.documents.') && $name !== 'client.account.documents.file')
            ->sort()->values()->all();

        expect($routes)->toBe(collect(array_keys($this->records))->sort()->values()->all());
    });

    it('répond 404 à un autre client et à un compte non rattaché, jamais au titulaire', function () {
        config(['aviator.client.rate_limits.forms' => 1000]);
        $payload = ['first_name' => 'X', 'last_name' => 'Y', 'license_number' => 'TN 999', 'depart' => '2027-04-02T10:00', 'retour' => '2027-03-16',
            'body' => 'Message d\'un tiers', 'rating' => 1, 'note' => 1];
        $failures = [];

        foreach ($this->records as $name => $parameters) {
            $method = Route::getRoutes()->getByName($name)->methods()[0];

            foreach (['intrus' => $this->intruder, 'non rattaché' => $this->unlinked] as $who => $account) {
                $status = $this->actingAs($account, CustomerPortal::GUARD)
                    ->call($method, route($name, $parameters), $payload)->baseResponse->getStatusCode();
                if ($status !== 404) {
                    $failures[] = "{$name}, {$who} : {$status}";
                }
            }

            // Témoin : la même adresse répond au titulaire.
            if ($method === 'GET') {
                $status = $this->actingAs($this->ownerAccount, CustomerPortal::GUARD)->get(route($name, $parameters))->baseResponse->getStatusCode();
                if ($status !== 200) {
                    $failures[] = "{$name}, titulaire : {$status}";
                }
            }
        }

        expect($failures)->toBe([])
            // Aucune écriture de l'intrus n'a eu d'effet.
            ->and(Driver::query()->where('customer_id', $this->owner->id)->sole()->first_name)->toBe('Sarra')
            ->and(Reservation::query()->withoutGlobalScopes()->sole()->status)->toBe(ReservationStatus::Pending)
            ->and(CustomerRequest::query()->withoutGlobalScopes()->count())->toBe(0)
            ->and(Review::query()->withoutGlobalScopes()->count())->toBe(0)
            ->and($this->thread->replies()->count())->toBe(0);
    });
});
