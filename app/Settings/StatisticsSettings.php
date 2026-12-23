<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Réglages des statistiques (module I, D81, D82), modifiables par le super admin.
 * Valeurs par défaut des questions Q19, Q58 et Q62 (plan de la phase 9, validé le 06/12/2026).
 */
class StatisticsSettings extends Settings
{
    /** Assurance et vignette réparties sur leur période de couverture (Q58). */
    public bool $spread_annual_costs;

    /** Durée de détention prévue d'un véhicule acheté comptant, à défaut de celle de sa fiche (Q19). */
    public int $default_holding_months;

    /** Seuil des réparations sur 12 mois, en DT HT (I-10, Q62) ; vide : critère désactivé. */
    public ?string $repair_alert_threshold;

    /** Âge de renouvellement, en mois (I-16, Q62 ; 60 par défaut depuis Q137, lot E8) ; vide : alerte désactivée. */
    public ?int $renewal_age_months;

    /** Kilométrage de renouvellement (I-16, Q62 ; 100 000 par défaut depuis Q137, lot E8) ; vide : alerte désactivée. */
    public ?int $renewal_mileage;

    /**
     * Renouvellement du parc (lot E8, Q137) : marge sur 12 mois, en DT, sous laquelle le seuil
     * est atteint ; vide : seuil non évalué.
     */
    public ?string $renewal_margin_12_months;

    /** Renouvellement du parc (lot E8, Q142) : à moins de ce pourcentage du seuil d'âge ou de kilométrage, le véhicule en est « proche ». */
    public int $renewal_near_percent;

    public static function group(): string
    {
        return 'stats';
    }
}
