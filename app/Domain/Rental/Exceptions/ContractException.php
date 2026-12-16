<?php

declare(strict_types=1);

namespace App\Domain\Rental\Exceptions;

use RuntimeException;

/**
 * Refus métier sur un contrat, message affichable à l'agent, sans donnée client.
 */
final class ContractException extends RuntimeException
{
    public static function notAllowed(string $what): self
    {
        return new self("Action non autorisée sur {$what}.");
    }

    public static function reservationNotConfirmed(string $status): self
    {
        return new self("Seule une réservation confirmée devient un contrat (réservation « {$status} »).");
    }

    public static function vehicleRequired(): self
    {
        return new self('Choisissez le véhicule du contrat.');
    }

    public static function invalidStatus(string $status, string $action): self
    {
        return new self("Contrat « {$status} » : {$action} impossible.");
    }

    public static function reasonRequired(int $min): self
    {
        return new self("Motif obligatoire ({$min} caractères au moins).");
    }

    /**
     * @param  list<string>  $reasons
     */
    public static function driverRefused(string $driver, array $reasons): self
    {
        return new self("Conducteur {$driver} refusé : ".implode(' ; ', $reasons).'.');
    }

    public static function driverBlocked(): self
    {
        return new self('Conducteur refusé pour ce contrat. Contactez le super admin.');
    }

    public static function driverNotOfCustomer(): self
    {
        return new self('Ce conducteur n\'appartient pas au client du contrat.');
    }

    public static function primaryDriverRequired(): self
    {
        return new self('Un conducteur principal est obligatoire avant le départ.');
    }

    public static function mileageBelow(int $minimum, string $reference): self
    {
        return new self('Kilométrage refusé : il ne peut pas être inférieur au '.$reference.' ('.number_format($minimum, 0, ',', ' ').' km).');
    }

    public static function inspectionIncomplete(string $missing): self
    {
        return new self("État des lieux incomplet : {$missing}.");
    }

    public static function depositMissing(string $amount): self
    {
        return new self("Départ impossible : la caution prévue ({$amount}) n'est pas enregistrée (D58).");
    }

    public static function documentsPending(): self
    {
        return new self('Départ impossible : le client a envoyé une pièce depuis son espace en ligne. Vérifiez-la ou refusez-la d\'abord, depuis « Aujourd\'hui » ou la fiche du client.');
    }

    public static function overrideNotApproved(): self
    {
        return new self('Départ impossible : la dérogation du super admin pour ce client n\'est pas approuvée.');
    }

    public static function extensionNotLater(string $current): self
    {
        return new self("La nouvelle date de retour doit être postérieure au retour prévu ({$current}).");
    }

    public static function extensionDiscountTooHigh(): self
    {
        return new self('Remise refusée : elle dépasse le montant de la prolongation.');
    }

    public static function invalidReturnTime(): self
    {
        return new self('Heure de retour impossible : ni avant le départ, ni dans le futur.');
    }

    public static function damageNotOfContract(): self
    {
        return new self('Dossier impossible : ce dommage n\'est pas un dommage nouveau du retour validé de ce contrat.');
    }

    /**
     * @param  list<string>  $missing
     */
    public static function damageFileIncomplete(array $missing): self
    {
        return new self('Dossier incomplet : '.implode(', ', $missing).' à joindre.');
    }

    public static function invalidFile(string $message): self
    {
        return new self($message);
    }

    /**
     * @param  list<string>  $failures
     */
    public static function cannotClose(array $failures): self
    {
        return new self('Clôture impossible : '.implode(' ; ', $failures).'.');
    }

    public static function amendmentTypeRefused(): self
    {
        return new self('Avenant limité aux mentions et aux conducteurs additionnels : un écart financier passe par une facture complémentaire ou un avoir.');
    }

    public static function startInPast(): self
    {
        return new self('Le départ d\'un contrat ne peut pas être dans le passé.');
    }
}
