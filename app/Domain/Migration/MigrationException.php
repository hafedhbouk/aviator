<?php

declare(strict_types=1);

namespace App\Domain\Migration;

use RuntimeException;

/**
 * Refus de la reprise des données (D95), avec un message affichable en français qui ne
 * recopie aucune valeur du fichier.
 */
final class MigrationException extends RuntimeException
{
    public static function notAllowed(): self
    {
        return new self('Action non autorisée : la reprise des données est réservée au super admin.');
    }

    public static function fileRefused(string $reason): self
    {
        return new self("Fichier refusé : {$reason}.");
    }

    public static function importNotAllowed(string $reason): self
    {
        return new self("Import impossible : {$reason}.");
    }

    /** Refus d'une ligne à l'import (règle métier) : la ligne est rejetée, les autres continuent. */
    public static function rowRefused(string $reason): self
    {
        return new self($reason);
    }
}
