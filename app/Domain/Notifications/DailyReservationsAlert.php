<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Enums\ContractStatus;
use App\Enums\ReservationStatus;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\Reservation;
use App\Models\SentAlert;
use App\Models\User;
use App\Notifications\DailyReservationsNotification;
use App\Settings\NotificationSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * « Départs et retours du jour à préparer » (D88), chaque jour à 07:00 : à chaque
 * destinataire actif (réglage A-09, par défaut les utilisateurs d'agence), le nombre de départs (réservations confirmées qui partent
 * aujourd'hui) et de retours (contrats en cours à rendre aujourd'hui) de ses agences, comme
 * la page « Aujourd'hui ». Rien sans mouvement. Une fois par jour et par utilisateur
 * (sent_alerts), même si la tâche repasse.
 */
final class DailyReservationsAlert
{
    public const EVENT = 'daily_reservations';

    public function __construct(private readonly NotificationSettings $settings) {}

    /** @return int nombre d'utilisateurs prévenus */
    public function run(?CarbonImmutable $now = null): int
    {
        $setting = $this->settings->alerts[self::EVENT] ?? null;

        if ($setting === null || ! $setting['enabled'] || $setting['recipients'] === []) {
            return 0;
        }

        $timezone = (string) config('app.timezone');
        $today = ($now ?? CarbonImmutable::now($timezone))->setTimezone($timezone);
        [$start, $end] = [$today->startOfDay(), $today->endOfDay()];
        $sent = 0;

        foreach (User::query()->role($setting['recipients'])->where('is_active', true)->orderBy('id')->get() as $user) {
            $agencies = $user->canActOnAllAgencies() ? Agency::query()->pluck('id')->all() : $user->authorizedAgencyIds();

            if ($agencies === []) {
                continue;
            }

            // Lecture hors session (planificateur) : agences de l'utilisateur appliquées ici.
            $departures = Reservation::query()->withoutGlobalScopes()->whereIn('agency_id', $agencies)
                ->where('status', ReservationStatus::Confirmed->value)
                ->whereBetween('starts_at', [$start, $end])->count();
            $returns = Contract::query()->withoutGlobalScopes()->whereIn('agency_id', $agencies)
                ->where('status', ContractStatus::Active->value)
                ->whereBetween('ends_at', [$start, $end])->count();

            if ($departures + $returns === 0) {
                continue;
            }

            try {
                SentAlert::query()->create([
                    'event' => self::EVENT,
                    'subject_type' => $user->getMorphClass(),
                    'subject_id' => $user->id,
                    'due_on' => $today->toDateString(),
                    'recipients_count' => 1,
                    'sent_at' => CarbonImmutable::now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                continue; // déjà prévenu aujourd'hui
            }

            $user->notify(new DailyReservationsNotification($departures, $returns));
            $sent++;
        }

        return $sent;
    }
}
