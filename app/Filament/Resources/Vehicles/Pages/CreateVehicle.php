<?php

namespace App\Filament\Resources\Vehicles\Pages;

use App\Domain\Fleet\Actions\SaveVehicle;
use App\Domain\Fleet\Exceptions\FleetException;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

class CreateVehicle extends CreateRecord
{
    protected static string $resource = VehicleResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string|Htmlable
    {
        return 'Ajouter un véhicule';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Les champs marqués * sont obligatoires. Le statut n\'est pas saisi : le véhicule entre dans le parc « Disponible », puis son statut suit les opérations.';
    }

    public function getBreadcrumb(): string
    {
        return 'Nouveau véhicule';
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Enregistrer le véhicule');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Véhicule enregistré';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();

        try {
            return app(SaveVehicle::class)->handle(null, $data, $actor);
        } catch (FleetException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            throw (new Halt)->rollBackDatabaseTransaction();
        }
    }
}
