<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Filament\Resources\Reservations\ReservationResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;

/**
 * Un client d'une réservation à venir passe en vigilance ou sur liste noire, ou y est
 * proposé (D88, RG-20) : aux utilisateurs de l'agence de la réservation. Ni nom, ni niveau,
 * ni motif, ici comme dans le centre : la réservation ouverte montre le reste à qui y a droit.
 */
final class RecommendationAlertNotification extends AviatorNotification
{
    public const TITLE = 'Un client d\'une réservation à venir demande votre attention';

    public const PUSH_TITLE = 'Alerte sur une réservation à venir';

    public const PUSH_BODY = 'Un client d\'une réservation à venir demande votre attention.';

    public function __construct(public readonly int $reservationId) {}

    public function type(): NotificationType
    {
        return NotificationType::RecommendationAlert;
    }

    public function url(): string
    {
        return ReservationResource::getUrl('view', ['record' => $this->reservationId]);
    }

    protected function inApp(): FilamentNotification
    {
        return FilamentNotification::make()
            ->title(self::TITLE)
            ->warning()
            ->actions([Action::make('open')->label('Ouvrir la réservation')->url($this->url())]);
    }
}
