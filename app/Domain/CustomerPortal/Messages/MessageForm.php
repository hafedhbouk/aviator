<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Messages;

/**
 * Formulaire « Nouveau message » : types proposés et locations du client à rattacher
 * (identifiant public => « Réservation RES-… »).
 */
final readonly class MessageForm
{
    /**
     * @param  array<string, string>  $types
     * @param  array<string, string>  $rentals
     */
    public function __construct(
        public array $types,
        public array $rentals,
    ) {}
}
