<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Enums\NotificationType;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Support\Authorization\Permission;

/**
 * Un push part-il vers cet utilisateur pour ce type (J-13, D87) ? Jamais si le push est
 * coupé globalement (`aviator.push.enabled`, Q106), si le compte est désactivé ou sans
 * appareil abonné ; sinon selon sa préférence (activée sans ligne). « Demande
 * d'approbation » ne se coupe pas pour qui décide les approbations. Le centre de
 * notifications, lui, reçoit toujours tout.
 */
final class PushPreferences
{
    public function allows(User $user, NotificationType $type): bool
    {
        if (! config('aviator.push.enabled') || ! $user->is_active || $user->pushSubscriptions()->doesntExist()) {
            return false;
        }

        if (self::mandatory($user, $type)) {
            return true;
        }

        return NotificationPreference::query()
            ->where('user_id', $user->id)
            ->where('type', $type->value)
            ->value('enabled') !== false;
    }

    /** Type que l'utilisateur ne peut pas couper (D87). */
    public static function mandatory(User $user, NotificationType $type): bool
    {
        return $type === NotificationType::ApprovalRequest && $user->can(Permission::ApprovalsDecide->value);
    }
}
