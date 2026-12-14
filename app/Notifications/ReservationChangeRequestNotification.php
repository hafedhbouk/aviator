<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Filament\Resources\Reservations\ReservationResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;

/**
 * Demande de modification ou d'annulation d'une réservation, envoyée depuis l'espace client
 * après le délai en ligne (L-11, D116) : aux utilisateurs de l'agence de départ. Ni nom, ni
 * dates, ni montant (RG-20) : la réservation ouverte montre la demande à qui y a droit.
 */
final class ReservationChangeRequestNotification extends AviatorNotification
{
    public const TITLE = 'Nouvelle demande de modification en ligne';

    public const PUSH_TITLE = 'Demande de modification en ligne';

    public const PUSH_BODY = 'Une demande de modification ou d\'annulation attend votre réponse.';

    public function __construct(public readonly int $reservationId) {}

    public function type(): NotificationType
    {
        return NotificationType::CustomerRequest;
    }

    public function url(): string
    {
        return ReservationResource::getUrl('view', ['record' => $this->reservationId]);
    }

    protected function inApp(): FilamentNotification
    {
        return FilamentNotification::make()
            ->title(self::TITLE)
            ->body('À accepter ou refuser depuis la réservation.')
            ->info()
            ->actions([Action::make('open')->label('Ouvrir la réservation')->url($this->url())]);
    }
}
