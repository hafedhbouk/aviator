<?php

use App\Domain\Crm\CustomerRecordAccess;
use App\Models\Customer;
use App\Models\CustomerSearchGrant;
use App\Models\User;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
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
 * Active la 2FA par application d'un utilisateur (secret de test, base32).
 */
function withTwoFactor(User $user): User
{
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP');

    return $user->refresh();
}
