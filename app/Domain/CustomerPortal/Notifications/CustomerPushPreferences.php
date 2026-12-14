<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Notifications;

use App\Enums\CustomerAccountStatus;
use App\Enums\CustomerNotificationType;
use App\Models\CustomerAccount;

/**
 * Un push part-il vers ce compte client (L-20, D120) ? Jamais si le push est coupé
 * globalement (`aviator.push.enabled`, Q106), si le compte n'est pas actif ou n'a aucun
 * appareil abonné ; pour l'un des cinq événements réglables, selon le choix du client
 * (activé par défaut). Le centre de notifications de l'espace client reçoit toujours tout.
 */
final class CustomerPushPreferences
{
    public function allows(CustomerAccount $account, ?CustomerNotificationType $type): bool
    {
        if (! config('aviator.push.enabled') || $account->status !== CustomerAccountStatus::Active || $account->pushSubscriptions()->doesntExist()) {
            return false;
        }

        return $type === null || $this->enabled($account, $type);
    }

    /** Choix du client pour un événement réglable (activé sans choix enregistré). */
    public function enabled(CustomerAccount $account, CustomerNotificationType $type): bool
    {
        return ! in_array($type->value, $account->notification_preferences ?? [], true);
    }

    /**
     * État des cinq interrupteurs de C-Compte, dans l'ordre de la maquette.
     *
     * @return array<string, bool> type => activé
     */
    public function all(CustomerAccount $account): array
    {
        $states = [];

        foreach (CustomerNotificationType::cases() as $type) {
            $states[$type->value] = $this->enabled($account, $type);
        }

        return $states;
    }

    public function set(CustomerAccount $account, CustomerNotificationType $type, bool $enabled): void
    {
        $disabled = array_values(array_filter($account->notification_preferences ?? [], fn (string $value): bool => $value !== $type->value));

        if (! $enabled) {
            $disabled[] = $type->value;
        }

        $account->forceFill(['notification_preferences' => $disabled === [] ? null : $disabled])->save();
    }
}
