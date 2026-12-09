<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;

/**
 * Échéance d'un véhicule (A-09) : assurance, visite technique, entretien, fin de leasing ou
 * levée d'option. Le détail (véhicule, date) reste dans le centre de notifications.
 */
final class VehicleDueNotification extends AviatorNotification
{
    public const PUSH_TITLE = 'Échéance d\'un véhicule';

    public const PUSH_BODY = 'Une échéance approche : ouvrez l\'application pour la voir.';

    public function __construct(
        public readonly NotificationType $alertType,
        public readonly string $title,
        public readonly string $body,
        public readonly string $documentUrl,
    ) {}

    public function type(): NotificationType
    {
        return $this->alertType;
    }

    public function url(): string
    {
        return $this->documentUrl;
    }

    protected function inApp(): FilamentNotification
    {
        return FilamentNotification::make()
            ->title($this->title)
            ->body($this->body)
            ->warning()
            ->actions([Action::make('open')->label('Ouvrir')->url($this->documentUrl)]);
    }
}
