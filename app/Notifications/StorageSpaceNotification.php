<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Filament\Pages\Settings\StorageSettingsPage;
use Filament\Notifications\Notification as FilamentNotification;

/**
 * Espace de stockage presque plein (Q68, D94), aux super admins. Le pourcentage ne figure
 * que dans le centre de notifications.
 */
final class StorageSpaceNotification extends AviatorNotification
{
    public const TITLE = 'Espace de stockage';

    public const PUSH_TITLE = self::TITLE;

    public const PUSH_BODY = 'L\'espace utilisé approche du quota de l\'hébergement.';

    public function __construct(public readonly int $percent, public readonly int $quotaMb) {}

    public function type(): NotificationType
    {
        return NotificationType::StorageSpace;
    }

    public function url(): string
    {
        return StorageSettingsPage::getUrl();
    }

    protected function inApp(): FilamentNotification
    {
        return FilamentNotification::make()
            ->title(self::TITLE)
            ->body("L'application utilise {$this->percent} % du quota de l'hébergement ({$this->quotaMb} Mo). Faites de la place ou augmentez le quota avant qu'il ne soit atteint.")
            ->warning();
    }
}
