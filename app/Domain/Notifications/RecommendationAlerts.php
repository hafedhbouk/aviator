<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Enums\RecommendationLevel;
use App\Enums\RecommendationStatus;
use App\Enums\ReservationStatus;
use App\Models\CustomerRecommendation;
use App\Models\Reservation;
use App\Models\User;
use App\Notifications\RecommendationAlertNotification;
use App\Settings\NotificationSettings;
use Carbon\CarbonImmutable;

/**
 * Alerte de recommandation (D88, RG-20) : un client passe en vigilance ou sur liste noire,
 * ou y est proposé, alors qu'il a une réservation à venir (en attente ou confirmée) ; les
 * destinataires actifs (réglage A-09, par défaut les utilisateurs d'agence) de l'agence de cette réservation sont prévenus, sauf
 * l'auteur. Une notification par utilisateur et par agence, vers la plus proche réservation.
 * Appelée à la création de la recommandation (ajout seul, RG-16) ; envoyée après validation
 * de la transaction (file).
 */
final class RecommendationAlerts
{
    public const EVENT = 'recommendation_alert';

    private const LEVELS = [RecommendationLevel::Watch, RecommendationLevel::Blacklist];

    public function __construct(private readonly NotificationSettings $settings) {}

    /** @return int nombre d'utilisateurs prévenus */
    public function created(CustomerRecommendation $recommendation): int
    {
        $setting = $this->settings->alerts[self::EVENT] ?? null;

        if (! in_array($recommendation->level, self::LEVELS, true)
            || ! in_array($recommendation->status, [RecommendationStatus::Effective, RecommendationStatus::Proposed], true)
            || $setting === null || ! $setting['enabled'] || $setting['recipients'] === []) {
            return 0;
        }

        // Plus proche réservation à venir du client dans chaque agence (lecture hors portée :
        // l'auteur n'a pas forcément accès aux autres agences).
        $reservations = Reservation::query()->withoutGlobalScopes()
            ->where('customer_id', $recommendation->customer_id)
            ->whereIn('status', [ReservationStatus::Pending->value, ReservationStatus::Confirmed->value])
            ->where('starts_at', '>', CarbonImmutable::now())
            ->orderBy('starts_at')
            ->get(['id', 'agency_id'])
            ->unique('agency_id');

        if ($reservations->isEmpty()) {
            return 0;
        }

        $users = User::query()->role($setting['recipients'])->where('is_active', true)
            ->whereKeyNot($recommendation->author_id)->orderBy('id')->get();
        $sent = 0;

        foreach ($users as $user) {
            foreach ($reservations as $reservation) {
                if ($user->canActOnAgency($reservation->agency_id)) {
                    $user->notify(new RecommendationAlertNotification($reservation->id));
                    $sent++;
                }
            }
        }

        return $sent;
    }
}
