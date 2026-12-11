<?php

declare(strict_types=1);

namespace App\Domain\Administration;

use App\Models\SentAlert;
use App\Models\User;
use App\Notifications\StorageSpaceNotification;
use App\Settings\StorageSettings;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

/**
 * Alerte d'espace de stockage (Q68, D94), chaque jour à 03:20 : espace utilisé par
 * l'application (StorageUsage) comparé au quota de l'hébergement saisi par le super admin.
 *
 * - Quota vide (valeur par défaut, Q108) : aucune alerte.
 * - Au-delà du seuil (`storage.alert_percent`, 80 % par défaut), push « Espace de stockage »
 *   aux super admins actifs, puis plus rien pendant RESEND_DAYS jours même si le seuil
 *   reste dépassé (sent_alerts).
 */
final class StorageSpaceAlert
{
    public const EVENT = 'storage_space';

    public const RESEND_DAYS = 7;

    public function __construct(
        private readonly StorageSettings $settings,
        private readonly StorageUsage $usage,
    ) {}

    /** Vrai si l'alerte est partie. */
    public function run(?CarbonImmutable $now = null): bool
    {
        $quotaMb = $this->settings->quota_mb;

        if ($quotaMb === null || $quotaMb < 1) {
            return false;
        }

        $now ??= CarbonImmutable::now();
        $percent = $this->usage->percentOf($quotaMb);

        if ($percent < $this->settings->alert_percent) {
            return false;
        }

        $recent = SentAlert::query()
            ->where('event', self::EVENT)
            ->where('sent_at', '>', $now->subDays(self::RESEND_DAYS))
            ->exists();

        if ($recent) {
            return false;
        }

        $recipients = User::query()->role(Role::SuperAdmin->value)->where('is_active', true)->get();

        if ($recipients->isEmpty()) {
            return false;
        }

        SentAlert::query()->create([
            'event' => self::EVENT,
            'subject_type' => 'storage',
            'subject_id' => 0,
            'due_on' => $now->setTimezone((string) config('app.timezone'))->toDateString(),
            'recipients_count' => $recipients->count(),
            'sent_at' => $now,
        ]);

        Notification::send($recipients, new StorageSpaceNotification($percent, $quotaMb));

        return true;
    }
}
