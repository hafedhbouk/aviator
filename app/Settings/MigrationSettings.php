<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Traitement des sommes reprises de l'ancien système (phase 10), en attendant le cabinet.
 *
 * - `legacy_payments_mode` (D98, Q109) : sommes déjà reçues sur un contrat en cours.
 *   « legacy_method » (par défaut) : encaissement au mode « Reprise de l'ancien système »,
 *   lisible comme tel dans l'export des encaissements ; « original_method » : au mode
 *   d'origine (espèces, chèque…). Dans les deux cas : date et reçu d'origine, jamais dans
 *   une caisse, imputable sur la facture de retour.
 * - `cash_deposits_in_float` (D99, Q111) : caution en espèces détenue à la bascule comptée
 *   dans la caisse ouverte du jour de la reprise ; faux par défaut (hors fond de caisse).
 */
class MigrationSettings extends Settings
{
    public const LEGACY_PAYMENTS_MODES = ['legacy_method', 'original_method'];

    public string $legacy_payments_mode;

    public bool $cash_deposits_in_float;

    public static function group(): string
    {
        return 'migration';
    }
}
