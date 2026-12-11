<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Domain\Notifications\DeviceName;
use Spatie\Activitylog\Models\Activity;

/**
 * Adresse IP et appareil de chaque entrée du journal écrite pendant une requête de
 * l'application (BO-Audit, D92). Rien pour la console ni pour la file (aucune route).
 */
final class RecordActivityOrigin
{
    public function __invoke(Activity $activity): void
    {
        $request = request();

        if ($request->route() === null) {
            return;
        }

        $activity->setAttribute('ip_address', $request->ip());
        $activity->setAttribute('device', mb_substr(DeviceName::fromUserAgent($request->userAgent()), 0, 120));
    }
}
