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

    /**
     * Amendes (E6, Q136) : une infraction à moins de ce nombre d'heures d'un départ ou d'un
     * retour demande une vérification du contrat retrouvé.
     */
    public int $fines_margin_hours;

    /** Amendes (E6, Q140) : alerte au siège ce nombre de jours avant l'échéance de paiement. */
    public int $fines_alert_days;

    /**
     * Transferts (E7, Q138) : écart toléré, en km, entre le trajet relevé (arrivée − départ) et
     * la distance prévue ; au-delà, l'écart est signalé.
     */
    public int $transfer_mileage_tolerance_km;

    /**
     * Manque de véhicules au planning (complément, lot C5a, Q145) : réservations confirmées sans
     * véhicule libre qui partent dans ce nombre de jours, par catégorie, affichage seul ; 0 : pas
     * de détection.
     */
    public int $shortage_horizon_days;

    public static function group(): string
    {
        return 'fleet';
    }
}
