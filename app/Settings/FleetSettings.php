<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Réglages du parc de l'avenant « Évolutions du parc » (D146), modifiables par le super admin ;
 * valeurs par défaut des vidéos de présentation, acceptées le 22/12/2026 (D147).
 */
class FleetSettings extends Settings
{
    /** Santé du véhicule (E3) : une échéance de document à moins de ce nombre de jours est « à prévoir ». */
    public int $health_watch_days;

    /** Santé du véhicule (E3) : fin de leasing ou de crédit à moins de ce nombre de jours, « à décider ». */
    public int $health_financing_watch_days;

    /**
     * Check-list mécanique au retour (E3b, Q133) : points contrôlés, un par ligne ; vide :
     * pas de check-list. Liste par défaut à confirmer avec les agences.
     *
     * @var list<string>
     */
    public array $mechanical_checklist;

    /**
     * Angles des photos d'état des lieux (E4, D141, Q132) : un par photo, facultatif ; la
     * comparaison départ / retour les suit dans cet ordre.
     *
     * @var list<string>
     */
    public array $photo_angles;

    /**
     * Sinistre (E5, Q139) : sans nouvelle de l'assureur depuis ce nombre de jours, relance
     * proposée par notification push ; 0 : pas de relance.
     */
    public int $incident_reminder_days;

    public static function group(): string
    {
        return 'fleet';
    }
}
