<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Filament\Resources\Reservations\ReservationResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;

/**
 * Nouvelle demande de réservation en ligne à traiter (D114, L-09) : aux utilisateurs de
 * l'agence de départ. Ni nom, ni dates, ni montant (RG-20) : la réservation ouverte montre
 * le reste à qui y a droit.
 */
final class OnlineReservationNotification extends AviatorNotification
{
    public const TITLE = 'Nouvelle demande de réservation en ligne';

    public const PUSH_TITLE = 'Demande de réservation en ligne';

    public const PUSH_BODY = 'Une demande de réservation en ligne attend votre réponse.';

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
            ->body('À confirmer ou refuser avant son échéance.')
            ->info()
            ->actions([Action::make('open')->label('Ouvrir la réservation')->url($this->url())]);
    }
}
