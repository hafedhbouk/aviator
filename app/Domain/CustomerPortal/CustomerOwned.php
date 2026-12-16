<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal;

use App\Models\CustomerAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Portée de propriété de l'espace client (RG-19, D110) : un client ne lit que les documents
 * de la fiche rattachée à son compte.
 *
 * Seule protection sur les routes client : AgencyScope n'y filtre rien (aucun utilisateur du
 * back-office connecté). Elle est donc fermée par défaut : sans compte, compte fermé ou
 * compte non rattaché, aucune ligne (whereIn([]) produit « 0 = 1 »).
 *
 * @template TModel of Model
 *
 * @implements Scope<TModel>
 */
final class CustomerOwned implements Scope
{
    /**
     * @param  string  $column  colonne de la fiche client du document
     */
    public function __construct(
        private readonly ?CustomerAccount $account,
        private readonly string $column = 'customer_id',
    ) {}

    /**
     * @param  Builder<covariant TModel>  $builder
     * @param  TModel  $model
     */
    public function apply(Builder $builder, Model $model): void
    {
        $builder->whereIn($model->qualifyColumn($this->column), $this->ownedCustomerIds());
    }

    /**
     * @return list<int>
     */
    private function ownedCustomerIds(): array
    {
        if ($this->account === null || ! $this->account->isActive() || $this->account->customer_id === null) {
            return [];
        }

        return [$this->account->customer_id];
    }
}
