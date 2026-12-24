<?php

declare(strict_types=1);

namespace App\Domain\Fines\Exceptions;

use RuntimeException;

/**
 * Refus métier des amendes (lot E6), avec un message affichable en français.
 */
final class FineException extends RuntimeException
{
    public static function notAllowed(string $what): self
    {
        return new self("Action non autorisée : {$what}.");
    }

    public static function duplicateNotice(string $number): self
    {
        return new self("Cet avis est déjà enregistré : amende {$number}.");
    }

    public static function offenceInFuture(): self
    {
        return new self('La date de l\'infraction ne peut pas être dans le futur.');
    }

    public static function decisionNotAllowed(string $from, string $to): self
    {
        return new self("Une amende « {$from} » ne peut pas passer à « {$to} ».");
    }

    public static function notPayable(string $status): self
    {
        return new self("Une amende « {$status} » ne se paie pas par Aviator : décidez d'abord qu'elle reste à sa charge.");
    }

    public static function contractMismatch(): self
    {
        return new self('Ce contrat ne concerne pas ce véhicule au moment de l\'infraction.');
    }

    public static function contractLocked(string $status): self
    {
        return new self("Le contrat d'une amende « {$status} » ne se change plus.");
    }
}
