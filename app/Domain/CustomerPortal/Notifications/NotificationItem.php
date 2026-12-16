<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Notifications;

use Carbon\CarbonImmutable;

/**
 * Ligne du centre de notifications de l'espace client : titre et texte génériques, date,
 * page concernée, non lue ou lue.
 */
final readonly class NotificationItem
{
    public function __construct(
        public string $title,
        public string $body,
        public CarbonImmutable $at,
        public ?string $url,
        public bool $unread,
    ) {}
}
