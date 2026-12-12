<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal;

use App\Models\CustomerAccount;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Point d'entrée unique de l'espace client vers les données (D110) : le compte connecté
 * (garde « customer », jamais la garde par défaut) et les requêtes limitées à sa fiche.
 *
 * Les contrôleurs et composants de l'espace client ne lisent aucun modèle directement
 * (test d'architecture tests/Arch/CustomerPortalTest.php) : ils passent par cette classe
 * ou par les services de App\Domain\CustomerPortal qui l'utilisent.
 */
final class CustomerPortal
{
    public const GUARD = 'customer';

    public function __construct(private readonly AuthFactory $auth) {}

    public function account(): ?CustomerAccount
    {
        $account = $this->auth->guard(self::GUARD)->user();

        return $account instanceof CustomerAccount ? $account : null;
    }

    /**
     * Requête sur les documents du client connecté (vide sans compte rattaché).
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $model
     * @param  string  $column  colonne de la fiche client du document
     * @return Builder<TModel>
     */
    public function owned(string $model, string $column = 'customer_id'): Builder
    {
        return $model::query()->withGlobalScope(CustomerOwned::class, new CustomerOwned($this->account(), $column));
    }
}
