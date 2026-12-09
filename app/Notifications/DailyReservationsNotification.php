<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Filament\Pages\DailyMovements;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;

/**
 * « Départs et retours du jour à préparer » (D88), chaque matin aux utilisateurs de chaque
 * agence, avec le seul nombre de mouvements.
 */
final class DailyReservationsNotification extends AviatorNotification
{
    public const PUSH_TITLE = 'Départs et retours du jour à préparer';

    public const PUSH_BODY = 'Mouvements prévus aujourd\'hui : ';

    public function __construct(public readonly int $departures, public readonly int $returns) {}

    public function type(): NotificationType
    {
        return NotificationType::DailyReservations;
    }

    public function url(): string
    {
        return DailyMovements::getUrl();
    }

    /** Le seul nombre de mouvements (D88). */
    public function pushBody(): string
    {
        return self::PUSH_BODY.($this->departures + $this->returns).'.';
    }

    protected function inApp(): FilamentNotification
    {
        return FilamentNotification::make()
            ->title(self::PUSH_TITLE)
            ->body("Départs : {$this->departures} · retours : {$this->returns}.")
            ->info()
            ->actions([Action::make('open')->label('Ouvrir « Aujourd’hui »')->url($this->url())]);
    }
}
