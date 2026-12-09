<?php

declare(strict_types=1);

namespace App\Domain\Administration;

use App\Settings\LogRetentionSettings;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;

/**
 * Purge des journaux (Q77, D91), chaque jour à 03:15 par le planificateur.
 *
 * - Une durée par journal (`log_retention.*`, en mois) ; durée vide = ce journal n'est jamais
 *   purgé (valeur par défaut tant que Q77 n'est pas tranchée). Un journal absent de
 *   JOURNALS n'est jamais purgé.
 * - Borne à la date près, heure de Tunis : avec 12 mois, le 15/12/2026, les entrées
 *   antérieures au 15/12/2025 à 00:00 sont supprimées, celles de ce jour restent.
 * - Suppression par lots de BATCH lignes, pour ne pas tenir la table verrouillée.
 * - Une entrée de synthèse dans le journal `security` (nombre d'entrées supprimées par
 *   journal, sans aucun contenu) dès qu'une durée est fixée.
 */
final class LogPurge
{
    /** Journal (log_name) => réglage de sa durée. */
    public const JOURNALS = [
        'audit' => 'audit_months',
        'security' => 'security_months',
        'customer_access' => 'customer_access_months',
    ];

    public const BATCH = 1000;

    public function __construct(private readonly LogRetentionSettings $settings) {}

    /**
     * @return array<string, int> entrées supprimées par journal purgé
     */
    public function run(?CarbonImmutable $now = null): array
    {
        $timezone = 'Africa/Tunis';
        $today = ($now ?? CarbonImmutable::now())->setTimezone($timezone)->startOfDay();
        $deleted = [];
        $cutoffs = [];

        foreach (self::JOURNALS as $journal => $setting) {
            $months = $this->settings->{$setting};

            if ($months === null || $months < 1) {
                continue;
            }

            $cutoff = $today->subMonthsNoOverflow($months);
            $cutoffs[$journal] = $cutoff->toDateString();
            $deleted[$journal] = $this->purge($journal, $cutoff->setTimezone((string) config('app.timezone')));
        }

        if ($deleted !== []) {
            activity('security')
                ->event('logs_purged')
                ->withProperties(['deleted' => $deleted, 'before' => $cutoffs])
                ->log('Purge des journaux : '.implode(', ', array_map(
                    fn (string $journal, int $count): string => "{$journal} {$count}",
                    array_keys($deleted),
                    $deleted,
                )));
        }

        return $deleted;
    }

    private function purge(string $journal, CarbonImmutable $before): int
    {
        $total = 0;

        do {
            $ids = Activity::query()
                ->where('log_name', $journal)
                ->where('created_at', '<', $before)
                ->orderBy('id')
                ->limit(self::BATCH)
                ->pluck('id')
                ->all();

            if ($ids === []) {
                break;
            }

            $total += Activity::query()->whereKey($ids)->delete();
        } while (count($ids) === self::BATCH);

        return $total;
    }
}
