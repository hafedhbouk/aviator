<?php

declare(strict_types=1);

namespace App\Domain\Administration;

use App\Models\SentAlert;
use App\Models\User;
use App\Notifications\BackupMissingNotification;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Notification;

/**
 * Alerte « Sauvegarde manquante » (phase 10, lot L6, D101), chaque jour à 08:00 : si la
 * dernière sauvegarde réussie date de plus de 26 h (ou n'existe pas alors que le script a
 * déjà tourné), push aux super admins actifs.
 *
 * Une seule alerte par épisode : la clé de `sent_alerts` est la date de la dernière
 * réussite (1970-01-01 si aucune) ; l'index unique interdit le doublon, même si deux
 * contrôles se chevauchent. Une nouvelle réussite, puis un nouveau manque, ouvre un nouvel
 * épisode. Sans fichier d'état (cron pas encore créé), aucune alerte : c'est le contrôle
 * de l'environnement qui le signale.
 */
final class BackupAlert
{
    public const EVENT = 'backup_missing';

    /** Vrai si l'alerte est partie. */
    public function run(?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();
        $status = BackupStatus::read();

        if ($status->missing() || ! $status->stale($now)) {
            return false;
        }

        $recipients = User::query()->role(Role::SuperAdmin->value)->where('is_active', true)->get();

        if ($recipients->isEmpty()) {
            return false;
        }

        $lastSuccess = $status->lastSuccessAt();

        try {
            SentAlert::query()->create([
                'event' => self::EVENT,
                'subject_type' => 'backup',
                'subject_id' => 0,
                'due_on' => $lastSuccess?->toDateString() ?? '1970-01-01',
                'recipients_count' => $recipients->count(),
                'sent_at' => $now,
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        Notification::send($recipients, new BackupMissingNotification($lastSuccess));

        return true;
    }
}
