<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Filament\Resources\Incidents\IncidentResource;
use App\Models\Incident;
use App\Support\Ui\Format;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;

/**
 * Relance de l'assureur (avenant « Évolutions du parc », lot E5, Q139) : un sinistre non clos
 * reste sans nouvelle de l'assureur depuis le délai réglé. Le push ne dit rien d'autre ; le
 * numéro du sinistre et le véhicule ne figurent que dans le centre de notifications.
 */
final class IncidentReminderNotification extends AviatorNotification
{
    public const PUSH_TITLE = 'Sinistre à relancer';

    public const PUSH_BODY = 'Un sinistre attend une réponse de l\'assureur : ouvrez l\'application pour le voir.';

    public function __construct(
        public readonly int $incidentId,
        public readonly string $number,
        public readonly string $vehicle,
        public readonly string $since,
    ) {}

    public static function for(Incident $incident, CarbonImmutable $since): self
    {
        return new self($incident->id, $incident->number, $incident->vehicle->label(), Format::date($since));
    }

    public function type(): NotificationType
    {
        return NotificationType::IncidentReminder;
    }

    public function url(): string
    {
        return IncidentResource::getUrl('view', ['record' => $this->incidentId], panel: 'admin');
    }

    protected function inApp(): FilamentNotification
    {
        return FilamentNotification::make()
            ->title('Sinistre '.$this->number.' à relancer')
            ->body('Véhicule '.$this->vehicle.'. Aucune nouvelle de l\'assureur depuis le '.$this->since.' : relancez-le, puis notez la relance au journal du sinistre.')
            ->warning()
            ->actions([Action::make('open')->label('Ouvrir')->url($this->url())]);
    }
}
