<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Notifications\Exceptions\MandatoryNotificationException;
use App\Enums\NotificationType;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Settings\NotificationSettings;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use NotificationChannels\WebPush\PushSubscription;

/**
 * « Mes notifications » (J-13, D87), dans le profil et dans BO-Outils : interrupteurs push
 * par groupe de types, limités à ce que l'utilisateur peut recevoir, et appareils abonnés.
 * Groupes et libellés de la maquette BO-Outils, plus deux groupes pour les types reçus hors
 * maquette (réponse à mes demandes d'approbation, limite de recherches) et un pour les
 * demandes de réservation en ligne (phase 11, D114) : sans eux, ces pushs ne pourraient
 * pas être coupés. Le centre de notifications reçoit toujours tout.
 */
final class MyNotifications
{
    /** Groupe => [libellé, types]. Ordre de la maquette, puis les deux groupes ajoutés. */
    public const GROUPS = [
        'approvals' => ['Demandes d\'approbation', [NotificationType::ApprovalRequest]],
        'late_returns' => ['Retards de restitution', [NotificationType::LateReturn]],
        'due_dates' => ['Échéances (assurance, visite, leasing)', [NotificationType::InsuranceExpiry, NotificationType::TechnicalInspection, NotificationType::MaintenanceDue, NotificationType::LeasingEnd]],
        'daily' => ['Récapitulatif des réservations du jour', [NotificationType::DailyReservations]],
        'recommendations' => ['Alertes de recommandation', [NotificationType::RecommendationAlert]],
        'approval_decisions' => ['Réponses à mes demandes d\'approbation', [NotificationType::ApprovalDecision]],
        'search_limit' => ['Limite de recherches de clients atteinte', [NotificationType::CustomerSearchLimit]],
        'online_reservations' => ['Demandes en ligne (réservations, prolongations, rattachements)', [NotificationType::OnlineReservation, NotificationType::CustomerRequest]],
        'incident_reminders' => ['Relances des assureurs (sinistres)', [NotificationType::IncidentReminder]],
        'fines' => ['Échéances des amendes', [NotificationType::FineDue]],
        'transfer_damages' => ['Dommages à l\'arrivée des transferts', [NotificationType::TransferDamage]],
    ];

    public function __construct(private readonly NotificationSettings $settings) {}

    /**
     * Groupes que l'utilisateur peut recevoir, avec leur état.
     *
     * @return list<array{key: string, label: string, enabled: bool, locked: bool}>
     */
    public function groups(User $user): array
    {
        $disabled = NotificationPreference::query()->where('user_id', $user->id)->where('enabled', false)->pluck('type')->all();
        $groups = [];

        foreach (self::GROUPS as $key => [$label, $types]) {
            $receivable = array_values(array_filter($types, fn (NotificationType $type): bool => $this->receives($user, $type)));

            if ($receivable === []) {
                continue;
            }

            $locked = PushPreferences::mandatory($user, $receivable[0]);
            $groups[] = [
                'key' => $key,
                'label' => $label,
                'enabled' => $locked || collect($receivable)->contains(fn (NotificationType $type): bool => ! in_array($type->value, $disabled, true)),
                'locked' => $locked,
            ];
        }

        return $groups;
    }

    /**
     * Active ou coupe le push d'un groupe pour l'utilisateur (tous ses types).
     *
     * @throws MandatoryNotificationException « Demande d'approbation » pour qui décide
     */
    public function set(User $user, string $group, bool $enabled): void
    {
        $types = self::GROUPS[$group][1] ?? null;

        if ($types === null) {
            throw new InvalidArgumentException("Groupe de notifications inconnu : {$group}");
        }

        foreach ($types as $type) {
            if (! $enabled && PushPreferences::mandatory($user, $type)) {
                throw new MandatoryNotificationException;
            }
        }

        DB::transaction(function () use ($user, $types, $enabled): void {
            foreach ($types as $type) {
                NotificationPreference::query()->updateOrCreate(['user_id' => $user->id, 'type' => $type->value], ['enabled' => $enabled]);
            }
        });
    }

    /**
     * Appareils abonnés de l'utilisateur, le plus récent d'abord.
     *
     * @return list<array{id: int, device: string, subscribed_at: string, last_used_at: string|null}>
     */
    public function devices(User $user): array
    {
        return $user->pushSubscriptions()->orderByDesc('id')->get()
            ->map(fn (PushSubscription $subscription): array => [
                'id' => (int) $subscription->getKey(),
                'device' => DeviceName::fromUserAgent($subscription->getAttribute('user_agent')),
                'subscribed_at' => self::date($subscription->getAttribute('created_at'), 'd/m/Y') ?? '',
                'last_used_at' => self::date($subscription->getAttribute('last_used_at'), 'd/m/Y à H:i'),
            ])->values()->all();
    }

    /** Retire un appareil de l'utilisateur ; sans effet sur ceux des autres. */
    public function removeDevice(User $user, int $subscriptionId): bool
    {
        return $user->pushSubscriptions()->whereKey($subscriptionId)->delete() > 0;
    }

    /** L'utilisateur peut-il recevoir ce type, d'après ses droits et les réglages A-09 ? */
    public function receives(User $user, NotificationType $type): bool
    {
        return match ($type) {
            NotificationType::ApprovalRequest => $user->can(Permission::ApprovalsDecide->value),
            NotificationType::ApprovalDecision => ! $user->can(Permission::ApprovalsDecide->value),
            NotificationType::CustomerSearchLimit => $user->hasRole(Role::SuperAdmin->value),
            // Tout profil traite les réservations de ses agences (ReservationPolicy, D114).
            NotificationType::OnlineReservation, NotificationType::CustomerRequest => true,
            // Sinistres suivis par le siège (IncidentPolicy::settle, lot E5).
            NotificationType::IncidentReminder => $user->can(Permission::MaintenanceManage->value),
            // Amendes suivies par le siège (FinePolicy, lot E6).
            NotificationType::FineDue => $user->can(Permission::FleetManage->value),
            // Dommages du transfert signalés au siège (C5d, Q154).
            NotificationType::TransferDamage => $user->can(Permission::FleetManage->value),
            default => $this->alertReaches($user, $type->value),
        };
    }

    private static function date(mixed $value, string $format): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return CarbonImmutable::parse($value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i:s') : (string) $value)
            ->setTimezone((string) config('app.timezone'))->format($format);
    }

    private function alertReaches(User $user, string $event): bool
    {
        $alert = $this->settings->alerts[$event] ?? null;

        return $alert !== null && $alert['enabled'] && $user->hasAnyRole($alert['recipients']);
    }
}
