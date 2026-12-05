<?php

declare(strict_types=1);

namespace App\Domain\Crm\Exceptions;

use RuntimeException;

/**
 * Client sur liste noire (RG-15) : ni réservation ni contrat sans dérogation du
 * super admin (D46). Le message ne donne jamais le motif ni l'auteur (K-11, Q38).
 */
final class CustomerBlocked extends RuntimeException
{
    public static function blacklisted(): self
    {
        return new self('Réservation impossible pour ce client sans dérogation du super admin : enregistrez un brouillon avec une demande de dérogation motivée.');
    }

    /**
     * Fiche importée sans pièce ni permis (D63, D40) : ni réservation ni contrat tant
     * que la pièce d'identité ou le permis n'est pas saisi sur la fiche.
     */
    public static function incomplete(): self
    {
        return new self('Fiche client à compléter : saisissez la pièce d\'identité ou le permis sur la fiche avant de réserver ou de louer (D40).');
    }

    public static function overridePending(): self
    {
        return new self('La dérogation demandée pour ce client n\'est pas encore approuvée par le super admin : la réservation reste en brouillon.');
    }
}
