<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use NotificationChannels\WebPush\PushSubscription as BasePushSubscription;

/**
 * Abonnement d'un appareil aux notifications push (J-12, D86). Ajoute au modèle du
 * paquet le libellé de l'appareil et la date du dernier envoi réussi (J-13).
 *
 * @property string|null $user_agent
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable|null $created_at
 */
class PushSubscription extends BasePushSubscription
{
    public function __construct(array $attributes = [])
    {
        $this->fillable = [...$this->fillable, 'user_agent'];

        parent::__construct($attributes);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_used_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
