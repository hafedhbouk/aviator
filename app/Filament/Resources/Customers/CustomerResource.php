<?php

namespace App\Filament\Resources\Customers;

use App\Filament\Concerns\FrenchTitles;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Models\Customer;
use App\Support\Authorization\Permission;
use Filament\Resources\Resource;

/**
 * Fiche client (BO-Client-Fiche, K-01) : route de la fiche et contrôle d'accès
 * (CustomerPolicy::view, D60), vue ViewCustomer ; carnet d'adresses (liste, super admin)
 * au lot L5.
 *
 * Hors du menu et de la recherche globale de Filament (RG-14) : on arrive sur une fiche
 * par la recherche exacte ou depuis un document.
 */
class CustomerResource extends Resource
{
    use FrenchTitles;

    protected static ?string $model = Customer::class;

    protected static ?string $modelLabel = 'client';

    protected static ?string $pluralModelLabel = 'clients';

    protected static ?string $slug = 'clients';

    protected static bool $shouldRegisterNavigation = false;

    protected static bool $isGloballySearchable = false;

    /**
     * Entrée dans la ressource : par défaut Filament exige `viewAny`, c'est-à-dire le
     * carnet d'adresses (super admin). Ici, tout profil qui voit des noms de clients ;
     * chaque page contrôle ensuite son propre droit (`view` par fiche, D60 ; `viewAny`
     * pour la future liste, lot L5).
     */
    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::CustomersViewNames->value) ?? false;
    }

    public static function getPages(): array
    {
        return [
            'view' => ViewCustomer::route('/{record}'),
        ];
    }
}
