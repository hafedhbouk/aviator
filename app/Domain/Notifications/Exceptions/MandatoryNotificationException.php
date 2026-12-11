<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Exceptions;

use RuntimeException;

/**
 * Refus de couper le push « Demande d'approbation » pour un utilisateur qui décide les
 * approbations (D87) : sans lui, une remise resterait bloquée sans que personne le sache.
 */
final class MandatoryNotificationException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Vous décidez les approbations : les demandes d\'approbation restent notifiées sur vos appareils.');
    }
}
