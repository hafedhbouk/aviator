<?php

namespace App\Filament\Resources\Customers;

use App\Filament\Concerns\FrenchTitles;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Customers\Tables\CustomersTable;
use App\Models\Customer;
use App\Support\Authorization\Permission;
use Filament\Resources\Resource;
use Filament\Tables\Table;

/**
 * Clients : carnet d'adresses (liste, BO-Carnet, super admin seul : ListCustomers, refus
 * journalisé pour les autres profils) et fiche client (BO-Client-Fiche, K-01 : ViewCustomer,
 * contrôle d'accès CustomerPolicy::view, D60).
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
     * chaque page contrôle ensuite son propre droit (`view` par fiche, D60 ; carnet
     * d'adresses pour la liste, qui montre l'état « accès refusé » aux autres profils).
     */
    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::CustomersViewNames->value) ?? false;
    }

    public static function table(Table $table): Table
    {
        return CustomersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'view' => ViewCustomer::route('/{record}'),
        ];
    }
}
