<?php

declare(strict_types=1);

namespace App\Support\Release;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Version installée (D107), lue dans le fichier RELEASE que scripts/build-release.sh
 * écrit à la racine de l'archive : « version=… », « commit=… », « built_at=… » (UTC).
 * Une copie de développement n'a pas ce fichier : elle s'annonce comme telle.
 */
final class ReleaseInfo
{
    private const string VERSION_PATTERN = '/^[A-Za-z0-9._-]{1,100}$/';

    /**
     * @param  array<string, string>  $values
     */
    private function __construct(private readonly array $values) {}

    public static function current(): self
    {
        $path = (string) config('aviator.release_file', base_path('RELEASE'));
        $values = [];

        if (is_file($path) && is_readable($path)) {
            foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                $parts = explode('=', $line, 2);

                if (count($parts) === 2) {
                    $values[trim($parts[0])] = trim($parts[1]);
                }
            }
        }

        return new self($values);
    }

    /**
     * Numéro de version (vX.Y.Z, vX.Y.Z-rc.N ou <branche>-<commit>), ou null sans
     * fichier RELEASE lisible ou avec une valeur inattendue.
     */
    public function version(): ?string
    {
        $version = $this->values['version'] ?? '';

        return preg_match(self::VERSION_PATTERN, $version) === 1 ? $version : null;
    }

    public function isProduction(): bool
    {
        return preg_match('/^v\d+\.\d+\.\d+$/', (string) $this->version()) === 1;
    }

    public function isCandidate(): bool
    {
        return preg_match('/^v\d+\.\d+\.\d+-rc\.\d+$/', (string) $this->version()) === 1;
    }

    public function builtAt(): ?CarbonImmutable
    {
        $builtAt = $this->values['built_at'] ?? '';

        if ($builtAt === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($builtAt)->setTimezone((string) config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Libellé affiché (profil, contrôle de l'environnement), par exemple
     * « v1.0.0-rc.1 · version candidate · construite le 12/12/2026 à 10:15 ».
     */
    public function label(): string
    {
        $version = $this->version();

        if ($version === null) {
            return 'Copie de développement (aucun fichier RELEASE)';
        }

        $parts = [$version];

        if ($this->isCandidate()) {
            $parts[] = 'version candidate';
        } elseif (! $this->isProduction()) {
            $parts[] = 'version de recette';
        }

        $builtAt = $this->builtAt();

        if ($builtAt !== null) {
            $parts[] = 'construite le '.$builtAt->format('d/m/Y \à H:i');
        }

        return implode(' · ', $parts);
    }
}
