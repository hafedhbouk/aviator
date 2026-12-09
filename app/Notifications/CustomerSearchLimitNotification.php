<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Filament\Resources\Users\UserResource;
use Filament\Notifications\Notification as FilamentNotification;

/**
 * Limite horaire de recherches de clients atteinte (RG-14), au super admin. Le nom de
 * l'utilisateur concerné ne figure que dans le centre de notifications.
 */
final class CustomerSearchLimitNotification extends AviatorNotification
{
    public const TITLE = 'Recherches de clients : limite atteinte';

    public const PUSH_TITLE = self::TITLE;

    public const PUSH_BODY = 'Un utilisateur a atteint la limite horaire de recherches.';

    public function __construct(public readonly string $actorName, public readonly int $limit) {}

    public function type(): NotificationType
    {
        return NotificationType::CustomerSearchLimit;
    }

    public function url(): string
    {
        return UserResource::getUrl();
    }

    protected function inApp(): FilamentNotification
    {
        return FilamentNotification::make()
            ->title(self::TITLE)
            ->body("{$this->actorName} a dépassé {$this->limit} recherches de clients en une heure. Les suivantes sont refusées pendant une heure.")
            ->warning();
    }
}
