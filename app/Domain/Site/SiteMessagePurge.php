<?php

declare(strict_types=1);

namespace App\Domain\Site;

use App\Models\SiteMessage;
use App\Settings\OnlineSettings;
use App\Support\Agency\AgencyScope;
use Carbon\CarbonImmutable;

/**
 * Suppression des messages de visiteurs après leur durée de conservation (D128, Q124),
 * chaque jour à 03:25, traités ou non : online.site_message_months, 12 mois par défaut.
 * Borne à la date près, heure de Tunis, comme LogPurge. Une synthèse sans contenu dans le
 * journal `security` quand des messages sont supprimés.
 */
final readonly class SiteMessagePurge
{
    public function __construct(private OnlineSettings $settings) {}

    /** @return int nombre de messages supprimés */
    public function run(?CarbonImmutable $now = null): int
    {
        $months = $this->settings->site_message_months;
        $cutoff = ($now ?? CarbonImmutable::now())->setTimezone('Africa/Tunis')->startOfDay()->subMonthsNoOverflow($months);

        $deleted = SiteMessage::query()->withoutGlobalScope(AgencyScope::class)
            ->where('created_at', '<', $cutoff->setTimezone((string) config('app.timezone')))
            ->delete();

        if ($deleted > 0) {
            activity('security')->event('site_messages_purged')
                ->withProperties(['deleted' => $deleted, 'before' => $cutoff->toDateString()])
                ->log("Messages de visiteurs supprimés après {$months} mois : {$deleted}");
        }

        return $deleted;
    }
}
