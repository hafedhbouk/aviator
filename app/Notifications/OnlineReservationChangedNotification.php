<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Filament\Resources\Reservations\ReservationResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;

/**
 * Réservation modifiée ou annulée par le client dans le délai en ligne (L-11, D116) : aux
 * utilisateurs de l'agence de départ, pour information (rien à décider). Ni nom, ni dates,
 * ni montant (RG-20).
 */
final class OnlineReservationChangedNotification extends AviatorNotification
{
    public const TITLE = 'Réservation modifiée ou annulée en ligne';

    public const PUSH_TITLE = 'Réservation modifiée en ligne';

    public const PUSH_BODY = 'Un client a modifié ou annulé une réservation depuis son espace.';

    public function __construct(public readonly int $reservationId) {}

    public function type(): NotificationType
    {
        return NotificationType::OnlineReservation;
    }

    public function url(): string
    {
        return ReservationResource::getUrl('view', ['record' => $this->reservationId]);
    }

    protected function inApp(): FilamentNotification
    {
        return FilamentNotification::make()
            ->title(self::TITLE)
            ->body('Pour information : la réservation montre les nouvelles dates ou l\'annulation.')
            ->info()
            ->actions([Action::make('open')->label('Ouvrir la réservation')->url($this->url())]);
    }
}
