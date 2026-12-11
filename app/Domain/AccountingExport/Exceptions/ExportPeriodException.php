<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport\Exceptions;

use App\Domain\AccountingExport\ClosingCheck;
use RuntimeException;

/**
 * Refus métier sur une période d'export (H-06, D73), affiché tel quel à l'utilisateur.
 */
final class ExportPeriodException extends RuntimeException
{
    public static function closeNotAllowed(): self
    {
        return new self('Action non autorisée : clôture d\'une période d\'export.');
    }

    public static function reopenNotAllowed(): self
    {
        return new self('Action non autorisée : seul le super admin rouvre une période clôturée.');
    }

    public static function monthNotEnded(string $month): self
    {
        return new self("Le mois {$month} n'est pas terminé : il se clôture à partir du 1er du mois suivant.");
    }

    public static function nothingExported(string $month): self
    {
        return new self("Aucun journal n'a été généré pour {$month} : exportez la période avant de la clôturer.");
    }

    public static function alreadyClosed(string $month): self
    {
        return new self("La période {$month} est déjà clôturée.");
    }

    public static function notClosed(string $month): self
    {
        return new self("La période {$month} n'est pas clôturée.");
    }

    public static function confirmationRequired(): self
    {
        return new self('Cochez la confirmation : la clôture interdit toute écriture datée du mois.');
    }

    /**
     * @param  list<ClosingCheck>  $failures
     */
    public static function checksFailed(array $failures): self
    {
        $labels = array_map(fn (ClosingCheck $check): string => $check->problem, $failures);

        return new self('Clôture impossible, contrôles en défaut : '.implode(' ; ', $labels).'.');
    }

    /**
     * @param  list<ClosingCheck>  $checks
     */
    public static function reviewsPending(array $checks): self
    {
        $labels = array_map(fn (ClosingCheck $check): string => $check->problem, $checks);

        return new self('Clôture impossible, points à vérifier non cochés : '.implode(' ; ', $labels).'.');
    }

    public static function nothingToVerify(): self
    {
        return new self('Ce contrôle ne demande aucune vérification pour ce mois.');
    }

    /**
     * @param  list<string>  $files
     */
    public static function staleJournals(array $files): self
    {
        return new self('Clôture impossible, journaux à régénérer (les données ou les réglages ont changé depuis leur génération) : '.implode(', ', $files).'.');
    }

    public static function reasonRequired(int $length): self
    {
        return new self("Motif de réouverture obligatoire ({$length} caractères au moins).");
    }
}
