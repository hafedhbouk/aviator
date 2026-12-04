<?php

declare(strict_types=1);

namespace App\Filament\Forms;

use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Champs de la création minimale d'un client au comptoir (D40, CreateCounterCustomer) :
 * réservation (étape « 3. Client ») et page « Rechercher un client ».
 */
final class CounterCustomerFields
{
    public const DESCRIPTION = 'Pièce d\'identité ou permis obligatoire (D40). Un document déjà connu renvoie à la fiche existante, sans doublon.';

    /**
     * @return list<Radio|Grid>
     */
    public static function schema(): array
    {
        return [
            Radio::make('type')->label('Type')->options(['individual' => 'Particulier', 'company' => 'Entreprise'])->default('individual')->inline()->live(),
            Grid::make(['default' => 1, 'md' => 2])->schema([
                TextInput::make('first_name')->label('Prénom')->visible(fn (Get $get): bool => $get('type') !== 'company'),
                TextInput::make('last_name')->label('Nom')->visible(fn (Get $get): bool => $get('type') !== 'company'),
                TextInput::make('company_name')->label('Raison sociale')->visible(fn (Get $get): bool => $get('type') === 'company'),
                TextInput::make('phone')->label('Téléphone')->tel(),
                Select::make('id_document_type')->label('Type de pièce')
                    ->options(['cin' => 'CIN', 'passport' => 'Passeport', 'residence_permit' => 'Titre de séjour'])->default('cin'),
                TextInput::make('id_document_number')->label('Numéro de pièce'),
                TextInput::make('license_number')->label('Numéro de permis'),
            ]),
        ];
    }
}
