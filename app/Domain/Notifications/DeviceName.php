<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

/**
 * Nom lisible d'un appareil abonné (J-13) d'après le navigateur qui s'est abonné :
 * « iPhone · Safari », « Windows · Edge ». Indicatif : l'agent utilisateur est déclaratif.
 */
final class DeviceName
{
    private const SYSTEMS = [
        'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android',
        'Windows' => 'Windows', 'Macintosh' => 'Mac', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux',
    ];

    /** Ordre utile : Edge et Samsung Internet se déclarent aussi « Chrome », Chrome aussi « Safari ». */
    private const BROWSERS = [
        'Edg' => 'Edge', 'SamsungBrowser' => 'Samsung Internet', 'OPR' => 'Opera', 'Firefox' => 'Firefox',
        'FxiOS' => 'Firefox', 'CriOS' => 'Chrome', 'Chrome' => 'Chrome', 'Safari' => 'Safari',
    ];

    public static function fromUserAgent(mixed $userAgent): string
    {
        $userAgent = is_string($userAgent) ? $userAgent : '';
        $system = self::first(self::SYSTEMS, $userAgent);
        $browser = self::first(self::BROWSERS, $userAgent);

        return match (true) {
            $system !== null && $browser !== null => "{$system} · {$browser}",
            default => $system ?? $browser ?? 'Appareil non identifié',
        };
    }

    /**
     * @param  array<string, string>  $names
     */
    private static function first(array $names, string $userAgent): ?string
    {
        foreach ($names as $needle => $name) {
            if (str_contains($userAgent, $needle)) {
                return $name;
            }
        }

        return null;
    }
}
