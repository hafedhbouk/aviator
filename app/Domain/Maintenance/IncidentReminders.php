<?php

declare(strict_types=1);

namespace App\Domain\Maintenance;

use App\Enums\IncidentStatus;
use App\Models\Incident;
use App\Models\SentAlert;
use App\Models\User;
use App\Notifications\IncidentReminderNotification;
use App\Settings\FleetSettings;
use App\Support\Authorization\Permission;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Notification;

/**
 * Relance de l'assureur (avenant « Évolutions du parc », lot E5, Q139), chaque jour à 06:10 :
 * un sinistre ouvert ou expertisé (l'indemnité n'est pas encore reçue) dont la dernière
 * nouvelle de l'assureur date de `fleet.incident_reminder_days` jours ou plus. Dernière
 * nouvelle : la plus récente des étapes du journal qui concernent l'assureur (déclaration,
 * expert, relance, indemnité), sinon la déclaration du sinistre dans l'application.
 *
 * Push aux gestionnaires de la maintenance actifs (ceux qui suivent les sinistres) ; une
 * seule relance par sinistre et par échéance (`sent_alerts`) : noter la relance au journal
 * fait partir le délai suivant. Délai à 0 : aucune relance.
 */
final class IncidentReminders
{
    public const EVENT = 'incident_reminder';

    public function __construct(private readonly FleetSettings $settings) {}

    /**
     * @return int nombre de sinistres relancés
     */
    public function run(?CarbonImmutable $today = null): int
    {
        $days = $this->settings->incident_reminder_days;

        if ($days <= 0) {
            return 0;
        }

        $timezone = (string) config('app.timezone');
        $today = ($today ?? CarbonImmutable::today($timezone))->startOfDay();
        $recipients = null;
        $sent = 0;

        $incidents = Incident::query()->withoutGlobalScopes()
            ->with(['vehicle', 'steps'])
            ->whereIn('status', [IncidentStatus::Open->value, IncidentStatus::Assessed->value])
            ->orderBy('id')
            ->get();

        foreach ($incidents as $incident) {
            $since = self::lastInsurerNews($incident, $timezone);
            $due = $since->addDays($days);

            if ($due->greaterThan($today)) {
                continue;
            }

            $recipients ??= User::query()->permission(Permission::MaintenanceManage->value)->where('is_active', true)->get();

            if ($recipients->isEmpty()) {
                return $sent;
            }

            try {
                SentAlert::query()->create([
                    'event' => self::EVENT,
                    'subject_type' => $incident->getMorphClass(),
                    'subject_id' => $incident->id,
                    'due_on' => $due->toDateString(),
                    'recipients_count' => $recipients->count(),
                    'sent_at' => CarbonImmutable::now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                continue; // déjà relancé pour cette échéance
            }

            Notification::send($recipients, IncidentReminderNotification::for($incident, $since));
            $sent++;
        }

        return $sent;
    }

    /** Jour de la dernière nouvelle de l'assureur (voir la description de la classe). */
    public static function lastInsurerNews(Incident $incident, string $timezone): CarbonImmutable
    {
        $last = $incident->created_at->timezone($timezone)->startOfDay();

        foreach ($incident->steps as $step) {
            if ($step->kind->movesInsurer() && $step->occurred_on->greaterThan($last)) {
                $last = $step->occurred_on->startOfDay();
            }
        }

        return $last;
    }
}
