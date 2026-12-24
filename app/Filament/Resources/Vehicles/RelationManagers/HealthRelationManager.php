<?php

declare(strict_types=1);

namespace App\Filament\Resources\Vehicles\RelationManagers;

use App\Domain\Fleet\Health\VehicleHealth;
use App\Models\User;
use App\Models\Vehicle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Onglet « Santé » de la fiche du véhicule (BO-Vehicule-Fiche, avenant « Évolutions du parc »,
 * lot E3) : échéances, départ en location, entretien, kilométrage, immobilisations et alertes,
 * lus dans VehicleHealth. Lecture seule ; visible de qui voit le véhicule (portée d'agence) ;
 * le financement n'y figure que pour le siège.
 */
class HealthRelationManager extends RelationManager
{
    protected static string $relationship = 'maintenancePlans';

    protected static ?string $title = 'Santé';

    protected static ?string $modelLabel = 'plan d\'entretien';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->can('view', $ownerRecord) ?? false;
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function content(Schema $schema): Schema
    {
        /** @var Vehicle $vehicle */
        $vehicle = $this->getOwnerRecord();
        $user = auth()->user();

        return $schema->components([
            View::make('filament.vehicles.health')
                ->viewData(['report' => app(VehicleHealth::class)->for($vehicle, $user instanceof User ? $user : null)]),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->columns([]);
    }
}
