<?php

declare(strict_types=1);

namespace App\Domain\Maintenance;

use App\Domain\Fleet\DocumentStatusSync;
use App\Enums\UnavailabilityReason;
use App\Enums\VehicleStatus;
use App\Models\Incident;
use App\Models\VehicleStatusLog;
use App\Models\VehicleUnavailability;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Immobilisations des véhicules (G-07, I-15) : périodes passées « En maintenance » ou
 * « Indisponible », lues dans l'historique des statuts (une seule source, quelle que soit
 * la cause : intervention, sinistre, mise à l'écart, retour à réparer, documents), avec
 * leur motif et leurs jours sur une fenêtre.
 *
 * Jours (Q102, réglage `aviator.immobilisation.count_started_days`) : par défaut, tout
 * jour calendaire entamé compte pour un jour ; sinon, durée exacte en jours (1 décimale).
 */
final class Immobilisations
{
    /**
     * @param  list<int>|null  $vehicleIds  null : tous les véhicules
     * @return list<ImmobilisationPeriod>
     */
    public function between(CarbonImmutable $from, CarbonImmutable $to, ?array $vehicleIds = null): array
    {
        $logs = VehicleStatusLog::query()
            ->when($vehicleIds !== null, fn ($query) => $query->whereIn('vehicle_id', $vehicleIds))
            ->where('occurred_at', '<', $to)
            ->orderBy('vehicle_id')->orderBy('occurred_at')->orderBy('id')
            ->get()
            ->groupBy('vehicle_id');

        $periods = [];

        foreach ($logs as $vehicleLogs) {
            $vehicleLogs = $vehicleLogs->values();

            foreach ($vehicleLogs as $index => $log) {
                if (! in_array($log->to_status, [VehicleStatus::Maintenance, VehicleStatus::Unavailable], true)) {
                    continue;
                }

                $next = $vehicleLogs->get($index + 1);
                $endsAt = $next?->occurred_at;

                if ($endsAt !== null && $endsAt->lessThanOrEqualTo($from)) {
                    continue;
                }

                $periods[] = new ImmobilisationPeriod(
                    vehicleId: $log->vehicle_id,
                    status: $log->to_status,
                    reason: self::reasonOf($log),
                    detail: $log->reason,
                    startsAt: $log->occurred_at,
                    endsAt: $endsAt,
                    days: self::days($log->occurred_at->max($from), ($endsAt ?? CarbonImmutable::now())->min($to)),
                );
            }
        }

        return $periods;
    }

    /**
     * Périodes en cours (véhicules immobilisés aujourd'hui, BO-Maintenance).
     *
     * @return list<ImmobilisationPeriod>
     */
    public function current(): array
    {
        $now = CarbonImmutable::now();

        return array_values(array_filter($this->between($now->subYears(10), $now), fn (ImmobilisationPeriod $period): bool => $period->endsAt === null));
    }

    public static function reasonOf(VehicleStatusLog $log): UnavailabilityReason
    {
        if ($log->to_status === VehicleStatus::Maintenance) {
            return UnavailabilityReason::Maintenance;
        }

        if ($log->cause_type === (new Incident)->getMorphClass()) {
            return UnavailabilityReason::Incident;
        }

        if ($log->cause_type === (new VehicleUnavailability)->getMorphClass()) {
            $aside = VehicleUnavailability::query()->withoutGlobalScopes()->find($log->cause_id);

            return $aside !== null ? $aside->reason : UnavailabilityReason::Other;
        }

        if (str_starts_with((string) $log->reason, DocumentStatusSync::REASON_PREFIX)) {
            return UnavailabilityReason::Administrative;
        }

        return UnavailabilityReason::Other;
    }

    /**
     * Jours d'immobilisation, en chaîne décimale : entiers (jours entamés) ou à une
     * décimale (durée exacte).
     */
    public static function days(CarbonImmutable $from, CarbonImmutable $to): string
    {
        if (! $to->greaterThan($from)) {
            return '0';
        }

        if ((bool) config('aviator.immobilisation.count_started_days', true)) {
            $timezone = (string) config('app.timezone');

            return (string) ((int) $from->timezone($timezone)->startOfDay()->diffInDays($to->timezone($timezone)->subSecond()->startOfDay()) + 1);
        }

        return (string) BigDecimal::of((int) $from->diffInSeconds($to))->dividedBy(86_400, 1, RoundingMode::HalfUp);
    }
}
