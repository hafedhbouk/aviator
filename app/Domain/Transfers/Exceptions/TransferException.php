<?php

declare(strict_types=1);

namespace App\Domain\Transfers\Exceptions;

use RuntimeException;

/**
 * Refus métier des transferts entre agences (lot E7), avec un message affichable en français.
 */
final class TransferException extends RuntimeException
{
    public static function notAllowed(string $what): self
    {
        return new self("Action non autorisée : {$what}.");
    }

    public static function sameAgency(): self
    {
        return new self('Le véhicule est déjà dans cette agence.');
    }

    public static function vehicleRetired(string $label): self
    {
        return new self("Le véhicule {$label} est sorti du parc.");
    }

    public static function alreadyOpen(string $number): self
    {
        return new self("Un transfert est déjà en cours pour ce véhicule : {$number}.");
    }

    public static function invalidStatus(string $status, string $operation): self
    {
        return new self("Un transfert « {$status} » ne peut pas être {$operation}.");
    }

    public static function vehicleNotReady(string $label, string $status): self
    {
        return new self("Le véhicule {$label} est « {$status} » : il ne peut pas partir en transfert.");
    }

    public static function insuranceInvalid(string $label): self
    {
        return new self("Le véhicule {$label} n'a pas d'assurance valide aujourd'hui : il ne peut pas rouler jusqu'à l'autre agence.");
    }

    public static function vehicleMoved(): self
    {
        return new self('Le véhicule n\'est plus dans l\'agence de départ du transfert.');
    }

    public static function invalidArrival(): self
    {
        return new self('L\'arrivée prévue doit être postérieure au départ.');
    }

    public static function mileageBelowDeparture(int $departure): self
    {
        return new self("Le kilométrage d'arrivée ne peut pas être inférieur à celui du départ ({$departure} km).");
    }

    /**
     * Signatures du transfert (C5c, Q152).
     */
    public static function signaturesMissing(string $missing): self
    {
        return new self("Signatures à compléter avant la réception : {$missing}. Faites signer, ou notez le motif de l'absence.");
    }

    public static function signatureUnreadable(): self
    {
        return new self('Signature illisible : faites signer de nouveau.');
    }

    public static function signerNameRequired(): self
    {
        return new self('Nom du convoyeur obligatoire pour sa signature.');
    }

    /**
     * Dommages du transfert (C5d, Q153).
     */
    public static function carriedDamage(): self
    {
        return new self('Un dommage repris du dernier état des lieux ne se retire pas : il existe toujours.');
    }
}
