<?php

declare(strict_types=1);

namespace App\Domain\Maintenance\Exceptions;

use RuntimeException;

/**
 * Refus métier de la maintenance (module G), avec un message affichable en français.
 */
final class MaintenanceException extends RuntimeException
{
    public static function notAllowed(string $what): self
    {
        return new self("Action non autorisée : {$what}.");
    }

    public static function vehicleRetired(string $label): self
    {
        return new self("Le véhicule {$label} est sorti du parc.");
    }

    public static function vehicleRented(string $label): self
    {
        return new self("Le véhicule {$label} est loué : l'intervention démarrera à son retour.");
    }

    public static function invalidPeriod(): self
    {
        return new self('La fin prévue doit suivre le début de l\'intervention.');
    }

    public static function reasonRequired(int $min): self
    {
        return new self("Motif obligatoire ({$min} caractères au moins).");
    }

    public static function invalidStatus(string $status, string $operation): self
    {
        return new self("Intervention « {$status} » : {$operation} impossible.");
    }

    public static function inactiveSupplier(): self
    {
        return new self('Fournisseur inactif : choisissez un fournisseur actif.');
    }

    public static function notFromReturn(): self
    {
        return new self('Le contrat n\'a pas été restitué avec un véhicule envoyé en réparation.');
    }

    public static function alreadyInProgress(string $number): self
    {
        return new self("Une intervention est déjà en cours sur ce véhicule ({$number}) : terminez-la ou annulez-la.");
    }

    public static function invoiceFileRequired(): self
    {
        return new self('Ajoutez la facture du fournisseur (justificatif obligatoire pour terminer).');
    }

    public static function costRequired(): self
    {
        return new self('Saisissez la facture du fournisseur, ou cochez « Intervention sans coût ».');
    }

    public static function planMismatch(): self
    {
        return new self('Ce plan d\'entretien n\'est pas celui de ce véhicule, ou il est désactivé.');
    }

    public static function planNeedsPreventive(): self
    {
        return new self('Une intervention liée à un plan d\'entretien est de type « Entretien ».');
    }

    public static function invalidIncidentStatus(string $status, string $operation): self
    {
        return new self("Sinistre « {$status} » : {$operation} impossible.");
    }

    public static function contractMismatch(): self
    {
        return new self('Ce contrat ne porte pas sur ce véhicule.');
    }

    /** Sinistre déclaré depuis un transfert (C5d, Q154). */
    public static function transferMismatch(): self
    {
        return new self('Ce transfert ne porte pas sur ce véhicule, ou il n\'est pas encore reçu.');
    }

    public static function damageFileMismatch(): self
    {
        return new self('Ce dossier de dommage n\'appartient pas au contrat du sinistre.');
    }

    public static function occurredInFuture(): self
    {
        return new self('La date du sinistre ne peut pas être dans le futur.');
    }

    public static function asideNotPossible(string $label, string $status): self
    {
        return new self("Le véhicule {$label} est « {$status} » : il ne peut pas être mis à l'écart maintenant.");
    }

    public static function asideAlreadyEnded(): self
    {
        return new self('Cette mise à l\'écart est déjà levée.');
    }

    public static function planAlreadyScheduled(string $number): self
    {
        return new self("Une intervention est déjà ouverte pour cet entretien ({$number}).");
    }
}
