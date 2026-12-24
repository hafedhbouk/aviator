<?php

declare(strict_types=1);

namespace App\Domain\Fines;

use App\Models\Fine;
use App\Models\SentAlert;
use App\Models\User;
use App\Notifications\FineDueNotification;
use App\Settings\FleetSettings;
use App\Support\Authorization\Permission;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Notification;

/**
 * Alerte avant l'échéance de paiement d'une amende (avenant « Évolutions du parc », lot E6,
 * Q140), chaque jour à 06:15 : amende à traiter, à la charge d'Aviator ou contestée, dont
 * l'échéance tombe dans `fleet.fines_alert_days` jours ou est dépassée. Push aux
 * gestionnaires du parc actifs (le siège, qui suit les amendes), une seule fois par amende
 * et par échéance (`sent_alerts`).
 */
final class FineAlerts
{
    public const EVENT = 'fine_due';

    public function __construct(private readonly FleetSettings $settings) {}

    /**
     * @return int nombre d'amendes signalées
     */
    public function run(?CarbonImmutable $today = null): int
    {
        $today = ($today ?? CarbonImmutable::today((string) config('app.timezone')))->startOfDay();
        $limit = $today->addDays(max(0, $this->settings->fines_alert_days));
        $recipients = null;
        $sent = 0;

        $fines = Fine::query()->withoutGlobalScopes()->with('vehicle')
            ->where('due_on', '<=', $limit->toDateString())
            ->orderBy('due_on')->orderBy('id')
            ->get()
            ->filter(fn (Fine $fine): bool => $fine->status->awaitsPayment());

        foreach ($fines as $fine) {
            $recipients ??= User::query()->permission(Permission::FleetManage->value)->where('is_active', true)->get();

            if ($recipients->isEmpty()) {
                return $sent;
            }

            try {
                SentAlert::query()->create([
                    'event' => self::EVENT,
                    'subject_type' => $fine->getMorphClass(),
                    'subject_id' => $fine->id,
                    'due_on' => $fine->due_on->toDateString(),
                    'recipients_count' => $recipients->count(),
                    'sent_at' => CarbonImmutable::now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                continue; // déjà signalée pour cette échéance
            }

            Notification::send($recipients, FineDueNotification::for($fine));
            $sent++;
        }

        return $sent;
    }
}
