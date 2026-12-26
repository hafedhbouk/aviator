<?php

declare(strict_types=1);

namespace App\Domain\Expenses\Exceptions;

use RuntimeException;

/**
 * Refus métier des dépenses (G-04, RG-17), avec un message affichable en français.
 */
final class ExpenseException extends RuntimeException
{
    public static function notAllowed(): self
    {
        return new self('Action non autorisée : saisie d\'une dépense.');
    }

    public static function duplicate(string $document): self
    {
        return new self("Dépense déjà enregistrée : même fournisseur, même pièce ({$document}), même taux et même montant.");
    }

    public static function includingTaxMismatch(string $expected): self
    {
        return new self("Le TTC saisi ne correspond pas à HT + TVA ({$expected}) : vérifiez la pièce du fournisseur.");
    }

    public static function documentAlreadyRecorded(): self
    {
        return new self('Une dépense est déjà rattachée à ce document du véhicule : une charge n\'est comptée qu\'une fois.');
    }

    public static function documentWithoutVehicle(): self
    {
        return new self('La dépense d\'un document porte sur le véhicule du document.');
    }

    public static function reasonRequired(int $length): self
    {
        return new self("Motif d'annulation obligatoire ({$length} caractères au moins).");
    }

    public static function alreadyCancelled(): self
    {
        return new self('Cette dépense est déjà annulée.');
    }

    public static function cancellationNotAllowed(): self
    {
        return new self('Action non autorisée : annulation d\'une dépense.');
    }

    /**
     * Mois d'imputation dans une période d'export clôturée (RG-12, D73, Q101).
     */
    public static function closedPeriod(string $month): self
    {
        return new self("La période {$month} est clôturée : aucune dépense ne peut y être imputée ni annulée.");
    }

    /**
     * Frais du trajet (C5e) : seulement pour un transfert parti ou reçu.
     */
    public static function transferNotDeparted(string $number): self
    {
        return new self("Le transfert {$number} n'est pas parti : ses frais se saisissent après la remise au convoyeur.");
    }

    public static function transferNature(string $allowed): self
    {
        return new self("Nature non admise pour un frais de transfert : choisissez {$allowed}.");
    }
}
