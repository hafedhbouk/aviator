<?php

namespace App\Filament\Resources\Customers;

use App\Filament\Concerns\FrenchTitles;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Models\Customer;
use App\Support\Authorization\Permission;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;

/**
 * Fiche client (BO-Client-Fiche, K-01). Lot L1 de la phase 7 : la route de la fiche et
 * son contrôle d'accès (CustomerPolicy::view, D60) ; contenu complet au lot L3, carnet
 * d'adresses (liste, super admin) au lot L5.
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

    /**
     * Provisoire (lot L1) : identité minimale, sans coordonnée.
     */
    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('display_name')->label('Client')
                ->state(fn (Customer $record): string => $record->displayName()),
            TextEntry::make('type')->label('Type')
                ->formatStateUsing(fn (Customer $record): string => $record->type->label()),
            TextEntry::make('originAgency.name')->label('Agence d\'origine'),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'view' => ViewCustomer::route('/{record}'),
        ];
    }
}
