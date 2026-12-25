<?php

use App\Domain\AccountingExport\Actions\AcknowledgeClosingCheck;
use App\Domain\AccountingExport\ClosingChecks;
use App\Domain\AccountingExport\ExportMonth;
use App\Domain\Crm\CustomerRecordAccess;
use App\Models\Customer;
use App\Models\CustomerSearchGrant;
use App\Models\ExportPeriod;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Ui\Progress;
use App\Support\Ui\ProgressStep;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Minishlink\WebPush\VAPID;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Suite de tests Aviator
|--------------------------------------------------------------------------
|
| Tous les tests tournent sur MariaDB 10.11 (base aviator_test), jamais sur
| SQLite : les règles anti-chevauchement reposent sur des verrous de ligne.
|
*/

pest()->extend(TestCase::class)->in('Feature', 'Unit', 'Arch');

/**
 * Crée un utilisateur doté d'un profil, après synchronisation des rôles et permissions.
 *
 * @param  array<string, mixed>  $attributes
 */
function userWithProfile(Role $role, array $attributes = []): User
{
    if (! RoleModel::query()->where('name', $role->value)->exists()) {
        Artisan::call('aviator:sync-permissions');
    }

    $user = User::factory()->create($attributes);
    $user->assignRole($role->value);

    return $user;
}

/**
 * Clés d'un navigateur fictif : clé publique P-256 non compressée et secret d'authentification.
 *
 * @return array{p256dh: string, auth: string}
 */
function browserKeys(): array
{
    $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    $details = openssl_pkey_get_details($key);
    $encode = fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');

    return [
        'p256dh' => $encode("\x04".str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT).str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT)),
        'auth' => $encode(random_bytes(16)),
    ];
}

/**
 * Clés VAPID de test, et un appareil abonné pour l'utilisateur (service de push simulé par
 * Http::fake dans le test).
 */
function pushDevice(User $user, string $endpoint): void
{
    if (config('webpush.vapid.private_key') === null || config('webpush.vapid.private_key') === '') {
        $keys = VAPID::createVapidKeys();
        config(['webpush.vapid.public_key' => $keys['publicKey'], 'webpush.vapid.private_key' => $keys['privateKey'], 'webpush.vapid.subject' => 'https://aviator.test']);
    }

    $keys = browserKeys();
    $user->updatePushSubscription($endpoint, $keys['p256dh'], $keys['auth'], 'aes128gcm');
}

/**
 * Le client a été retrouvé par une recherche exacte de chacun de ces utilisateurs (D60) :
 * préalable, comme au comptoir, à toute réservation ou à tout contrat au comptoir pour ce
 * client. Passe par CustomerRecordAccess::grant, comme la recherche ; sans effet pour le
 * super admin. Les règles d'accès elles-mêmes sont testées dans tests/Feature/Crm.
 */
function customerFoundBy(Customer $customer, User ...$users): Customer
{
    foreach ($users as $user) {
        app(CustomerRecordAccess::class)->grant($user, [$customer]);
    }

    return $customer;
}

/**
 * Pour les suites écrites avant la phase 7 (réservations, contrats, approbations, écrans),
 * dont les clients sont créés directement en base : chaque client du test est réputé
 * « retrouvé par la recherche exacte » de chaque utilisateur (D60), pendant tout le test,
 * comme au comptoir où la recherche précède toujours la réservation. À appeler en tête du
 * beforeEach. Enregistre les mêmes autorisations que la recherche (customer_search_grants),
 * à échéance lointaine pour les tests qui avancent l'horloge. Les règles d'accès elles-mêmes
 * sont testées dans tests/Feature/Crm, sans cet assistant.
 */
function customersFoundByAllUsers(): void
{
    $grant = fn (User $user, Customer $customer) => CustomerSearchGrant::query()->updateOrCreate(
        ['user_id' => $user->id, 'customer_id' => $customer->id],
        ['expires_at' => CarbonImmutable::now()->addYears(10)],
    );

    Customer::created(fn (Customer $customer) => User::query()->each(fn (User $user) => $grant($user, $customer)));
    User::created(fn (User $user) => Customer::query()->each(fn (Customer $customer) => $grant($user, $customer)));
}

/**
 * Coche « Vérifié » sur chaque contrôle « à vérifier » en défaut du mois (D89), comme le
 * ferait l'admin avant la clôture : pour les suites qui testent autre chose que ces
 * contrôles. Les contrôles eux-mêmes sont testés dans tests/Feature/AccountingExport/
 * MonthlyClosingChecksTest.php, sans cet assistant.
 */
function verifyClosingReviews(string $month, User $actor): void
{
    $period = ExportPeriod::query()->where('month', ExportMonth::of($month)->from->toDateString())->sole();

    foreach (app(ClosingChecks::class)->pendingReviews(ExportMonth::of($month), $period) as $check) {
        app(AcknowledgeClosingCheck::class)->handle($month, $check->key, true, $actor);
    }
}

/**
 * Active la 2FA par application d'un utilisateur (secret de test, base32).
 */
function withTwoFactor(User $user): User
{
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP');

    return $user->refresh();
}

/**
 * Ancres des titres « ## » telles que les calcule GitHub : minuscules, ponctuation retirée,
 * espaces remplacées par des tirets.
 *
 * @return list<string>
 */
function guideAnchors(string $markdown): array
{
    preg_match_all('/^## (.+)$/m', $markdown, $headings);

    return array_map(
        fn (string $heading): string => (string) preg_replace('/\s/u', '-', (string) preg_replace('/[^\p{L}\p{N}\s-]/u', '', mb_strtolower($heading))),
        $headings[1],
    );
}

/**
 * Frise d'étapes (lot C1) mise à plat pour les assertions : libellé, état, date « JJ/MM HH:MM »
 * et précision ; puis l'état final et sa date, s'il y en a un.
 *
 * @return list<list<string|null>>
 */
function progressRows(Progress $progress): array
{
    $rows = array_map(
        fn (ProgressStep $step): array => [$step->label, $step->state->value, $step->at?->format('d/m H:i'), $step->note],
        $progress->steps,
    );

    if ($progress->ending !== null) {
        $rows[] = [$progress->ending->label(), 'end', $progress->endedAt?->format('d/m H:i'), null];
    }

    return $rows;
}
