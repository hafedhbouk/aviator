<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Messages;

use Carbon\CarbonImmutable;

/**
 * Message d'un fil vu par le client : « Vous » ou « Agence de … », jamais le nom de
 * l'utilisateur qui a répondu.
 */
final readonly class MessageEntry
{
    public function __construct(
        public bool $fromCustomer,
        public string $author,
        public CarbonImmutable $at,
        public string $body,
    ) {}
}
